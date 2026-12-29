<?php
/**
 * Mobile money payment links for the orders that wait for payment: the
 * {payment_link} placeholder, the order action, and the order marked as paid
 * once the link is. The money goes to the store's own mobile money account,
 * set in Communiktor.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Links {

	const META = '_communiktor_payment_link';

	/** The links a newer one replaced: they can still be paid until they expire. */
	const REPLACED = '_communiktor_replaced_links';

	/** The links whose payment was dealt with. */
	const PAID = '_communiktor_paid_links';

	/** The links are in CFA francs of Central Africa. */
	const CURRENCY = 'XAF';

	/** When a link is looked at again, in minutes: the webhook is sent once, and may not reach the store. */
	const CHECKS = array( 10, 60, 360, 1440, 10080 );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'route' ) );
		add_action( 'communiktor_wc_check_link', array( __CLASS__, 'check' ), 10, 2 );
	}

	/** Does the order wait for its payment? WooCommerce leaves out "on hold": a bank transfer that may never come. */
	private static function waiting( WC_Order $order ) {
		return $order->needs_payment() || ( $order->has_status( 'on-hold' ) && $order->get_total() > 0 );
	}

	private static function amount( WC_Order $order ) {
		return (int) ceil( (float) $order->get_total() );
	}

	/** Can this order be paid with a link? */
	public static function possible( WC_Order $order ) {
		$amount = self::amount( $order );
		return self::waiting( $order ) && self::CURRENCY === $order->get_currency() && $amount >= 100 && $amount <= 5000000;
	}

	/** The address of the order's link; the payment page of the store when there cannot be one. */
	public static function url( WC_Order $order ) {
		$link = self::possible( $order ) ? self::create( $order ) : null;
		return $link && ! empty( $link['url'] ) ? $link['url'] : $order->get_checkout_payment_url();
	}

	/**
	 * The open link of an order, or a new one when its total changed or it expires soon.
	 *
	 * @return array Its "url", or an "error" when it was refused.
	 */
	public static function create( WC_Order $order ) {
		if ( ! self::possible( $order ) ) {
			return array( 'error' => __( 'the order must be waiting for its payment, in CFA francs (XAF), from 100 to 5,000,000.', 'communiktor-for-woocommerce' ) );
		}
		$amount = self::amount( $order );
		$known  = $order->get_meta( self::META );
		if ( is_array( $known ) && (int) $known['amount'] === $amount && ! in_array( $known['link'], self::ids( $order, self::PAID ), true ) && strtotime( $known['expiresAt'] ) > time() + HOUR_IN_SECONDS ) {
			return $known;
		}
		$phone  = Communiktor_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() );
		$result = Communiktor_Api::call(
			'POST',
			'/payment-links',
			array_filter(
				array(
					'instance'    => Communiktor_Settings::get( 'instance' ),
					'amount'      => $amount,
					/* translators: %s: order number */
					'description' => sprintf( Communiktor_Texts::french() ? 'Commande %s' : 'Order %s', '#' . $order->get_order_number() ),
					'receiver'    => $phone,
					// The store sends it, in its own message.
					'send'        => false,
					'metadata'    => array(
						'source'   => 'woocommerce',
						'order_id' => $order->get_id(),
					),
				),
				function ( $value ) {
					return '' !== $value;
				}
			)
		);
		if ( ! $result['ok'] ) {
			return array( 'error' => $result['message'] );
		}
		$link = $result['data'];
		if ( is_array( $known ) ) {
			$order->update_meta_data( self::REPLACED, array_merge( self::ids( $order, self::REPLACED ), array( $known['link'] ) ) );
		}
		$order->update_meta_data(
			self::META,
			array(
				'link'      => $link['link'],
				'url'       => $link['url'],
				'amount'    => $amount,
				'expiresAt' => $link['expiresAt'],
			)
		);
		$order->save_meta_data();
		self::listen();
		if ( function_exists( 'as_schedule_single_action' ) ) {
			foreach ( self::CHECKS as $minutes ) {
				as_schedule_single_action( time() + $minutes * MINUTE_IN_SECONDS, 'communiktor_wc_check_link', array( $order->get_id(), $link['link'] ), 'communiktor' );
			}
		}
		return $link;
	}

	/** Links kept with an order. */
	private static function ids( WC_Order $order, $meta ) {
		$ids = $order->get_meta( $meta );
		return is_array( $ids ) ? $ids : array();
	}

	/**
	 * Marks the order as paid when its link is. The API is asked: it has the last
	 * word. Money that does not settle the order as expected is told to the store.
	 */
	public static function check( $order_id, $link_id ) {
		$order = wc_get_order( $order_id );
		$known = $order ? $order->get_meta( self::META ) : null;
		if ( ! is_array( $known ) || in_array( $link_id, self::ids( $order, self::PAID ), true ) ) {
			return;
		}
		$replaced = $known['link'] !== $link_id;
		if ( $replaced && ! in_array( $link_id, self::ids( $order, self::REPLACED ), true ) ) {
			return;
		}
		$result = Communiktor_Api::call(
			'GET',
			'/payment-links',
			array(
				'instance' => Communiktor_Settings::get( 'instance' ),
				'link'     => $link_id,
			)
		);
		if ( ! $result['ok'] || 'paid' !== $result['data']['status'] ) {
			return;
		}
		// The event and a planned check may come together: only one deals with the payment.
		if ( $order->get_transaction_id() === $result['data']['code'] || ! Communiktor_Limits::take( 'payment', $link_id, 1, 5 * MINUTE_IN_SECONDS ) ) {
			return;
		}

		$paid    = html_entity_decode( wp_strip_all_tags( wc_price( $result['data']['amount'], array( 'currency' => self::CURRENCY ) ) ), ENT_QUOTES, 'UTF-8' );
		$problem = '';
		if ( ! self::waiting( $order ) ) {
			/* translators: 1: amount, 2: order status */
			$problem = sprintf( __( 'A payment link of %1$s was paid, but the order was not waiting for a payment anymore (%2$s). Send the order or refund the customer.', 'communiktor-for-woocommerce' ), $paid, wc_get_order_status_name( $order->get_status() ) );
		} elseif ( self::CURRENCY !== $order->get_currency() || (int) $result['data']['amount'] < self::amount( $order ) ) {
			/* translators: %s: amount */
			$problem = sprintf( __( 'A payment link of %s was paid, but the total of the order changed since.', 'communiktor-for-woocommerce' ), $paid );
		} else {
			$order->set_payment_method_title( __( 'Mobile money (payment link)', 'communiktor-for-woocommerce' ) );
			$order->payment_complete( $result['data']['code'] );
			if ( $replaced ) {
				/* translators: %s: amount */
				$problem = sprintf( __( 'The order was paid with an older payment link, of %s. Its newer link can still be paid: tell the customer not to pay twice.', 'communiktor-for-woocommerce' ), $paid );
			}
		}
		$order->update_meta_data( self::PAID, array_merge( self::ids( $order, self::PAID ), array( $link_id ) ) );
		$order->save_meta_data();
		if ( '' !== $problem ) {
			Communiktor_Orders::warn_owner( $order, $problem );
		}
	}

	public static function route() {
		register_rest_route(
			'communiktor/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				// Open to all: the signature says whether it comes from Communiktor.
				'permission_callback' => '__return_true',
			)
		);
	}

	/** Asks Communiktor for the payments of this number. Once per number and address. */
	private static function listen() {
		$instance = Communiktor_Settings::get( 'instance' );
		$url      = rest_url( 'communiktor/v1/webhook' );
		$known    = get_option( Communiktor_Settings::PREFIX . 'webhook', array() );
		if ( isset( $known['instance'], $known['url'] ) && $known['instance'] === $instance && $known['url'] === $url ) {
			return;
		}
		$result = Communiktor_Api::call(
			'POST',
			'/webhooks',
			array(
				'instance' => $instance,
				'url'      => $url,
				'events'   => array( 'payment.completed' ),
				'source'   => 'woocommerce',
			)
		);
		// Refused for a store on a private address: the planned checks find the payments.
		if ( $result['ok'] ) {
			self::stop_listening();
			update_option(
				Communiktor_Settings::PREFIX . 'webhook',
				array(
					'instance' => $instance,
					'url'      => $url,
					'webhook'  => $result['data']['webhook'],
					'secret'   => $result['data']['secret'],
				),
				false
			);
		}
	}

	/** Removes the address given to Communiktor. */
	public static function stop_listening() {
		$known = get_option( Communiktor_Settings::PREFIX . 'webhook', array() );
		if ( ! empty( $known['webhook'] ) ) {
			Communiktor_Api::call(
				'DELETE',
				'/webhooks',
				array(
					'instance' => $known['instance'],
					'webhook'  => $known['webhook'],
				),
				8
			);
			delete_option( Communiktor_Settings::PREFIX . 'webhook' );
		}
	}

	public static function receive( WP_REST_Request $request ) {
		$known = get_option( Communiktor_Settings::PREFIX . 'webhook', array() );
		if ( empty( $known['secret'] ) || ! self::signed( $request->get_body(), (string) $request->get_header( 'x_communiktor_signature' ), $known['secret'] ) ) {
			return new WP_REST_Response( array( 'message' => 'Wrong signature' ), 401 );
		}
		$event = $request->get_json_params();
		$data  = isset( $event['data'] ) && is_array( $event['data'] ) ? $event['data'] : array();
		if ( isset( $event['event'], $data['link'], $data['metadata']['order_id'] ) && 'payment.completed' === $event['event'] ) {
			self::check( (int) $data['metadata']['order_id'], (string) $data['link'] );
		}
		return new WP_REST_Response( array( 'received' => true ) );
	}

	/** "t=<seconds>,v1=<hash>": the hash of "<seconds>.<body>" with our secret, less than 5 minutes ago. */
	private static function signed( $body, $header, $secret ) {
		return preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/', $header, $m )
			&& abs( time() - (int) $m[1] ) <= 300
			&& hash_equals( hash_hmac( 'sha256', $m[1] . '.' . $body, $secret ), $m[2] );
	}
}
