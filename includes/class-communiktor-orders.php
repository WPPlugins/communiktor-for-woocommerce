<?php
/**
 * Order messages to the customer, and the new-order alert to the store owner.
 * They are sent in the background (Action Scheduler), so the checkout never
 * waits for WhatsApp.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Orders {

	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 10, 4 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'order_placed' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_placed' ), 20, 1 );
		add_action( 'communiktor_wc_order_message', array( __CLASS__, 'send_order_message' ), 10, 2 );
		add_action( 'communiktor_wc_owner_alert', array( __CLASS__, 'send_owner_alert' ), 10, 1 );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_communiktor_message', array( __CLASS__, 'action_message' ) );
		add_action( 'woocommerce_order_action_communiktor_link', array( __CLASS__, 'action_link' ) );
	}

	public static function status_changed( $order_id, $from, $to, $order = null ) {
		if ( ! Communiktor_Settings::enabled( 'order_' . $to ) ) {
			return;
		}
		self::later( 'communiktor_wc_order_message', array( (int) $order_id, (string) $to ) );
	}

	/** @param int|WC_Order $order Classic checkout gives the id, the checkout block the order. */
	public static function order_placed( $order ) {
		$order_id = $order instanceof WC_Order ? $order->get_id() : (int) $order;
		if ( $order_id && Communiktor_Settings::enabled( 'owner_alert' ) ) {
			self::later( 'communiktor_wc_owner_alert', array( $order_id ) );
		}
	}

	public static function send_order_message( $order_id, $status ) {
		$order = wc_get_order( $order_id );
		// Once per status: an order saved twice does not send twice.
		if ( $order && $order->get_status() === $status && ! $order->get_meta( '_communiktor_sent_' . $status ) ) {
			self::message_customer( $order );
		}
	}

	/** Sends the message of the order's status, and notes it on the order. */
	private static function message_customer( WC_Order $order ) {
		$status = $order->get_status();
		$phone  = Communiktor_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() );
		if ( '' === $phone ) {
			$order->add_order_note( __( 'WhatsApp message not sent: the order has no valid phone number.', 'communiktor-for-woocommerce' ) );
			return;
		}
		$result = Communiktor_Messages::send(
			'order_' . $status,
			$phone,
			function ( $text ) use ( $order ) {
				return Communiktor_Texts::order_values( $order, $text );
			},
			array(
				'event' => 'order.' . $status,
				'order' => (string) $order->get_order_number(),
			)
		);
		if ( null === $result ) {
			return;
		}
		if ( $result['ok'] ) {
			$order->update_meta_data( '_communiktor_sent_' . $status, gmdate( 'c' ) );
			$order->save_meta_data();
			/* translators: %s: order status */
			$order->add_order_note( sprintf( __( 'WhatsApp message sent to the customer (%s).', 'communiktor-for-woocommerce' ), wc_get_order_status_name( $status ) ) );
		} else {
			/* translators: %s: error from Communiktor */
			$order->add_order_note( sprintf( __( 'WhatsApp message not sent: %s', 'communiktor-for-woocommerce' ), $result['message'] ) );
		}
	}

	public static function send_owner_alert( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_communiktor_owner_alerted' ) ) {
			return;
		}
		$phone = Communiktor_Phone::normalize( Communiktor_Settings::get( 'owner_phone' ) );
		if ( '' === $phone ) {
			return;
		}
		$result = Communiktor_Messages::send(
			'owner',
			$phone,
			function ( $text ) use ( $order ) {
				return Communiktor_Texts::order_values( $order, $text );
			},
			array(
				'event' => 'order.new',
				'order' => (string) $order->get_order_number(),
			)
		);
		if ( $result && $result['ok'] ) {
			$order->update_meta_data( '_communiktor_owner_alerted', gmdate( 'c' ) );
			$order->save_meta_data();
		} elseif ( $result ) {
			/* translators: %s: error from Communiktor */
			$order->add_order_note( sprintf( __( 'New-order alert not sent on WhatsApp: %s', 'communiktor-for-woocommerce' ), $result['message'] ) );
		}
	}

	/** Something to look at with the money of an order: a note on it, and a message to the store owner, by email when WhatsApp cannot take it. */
	public static function warn_owner( WC_Order $order, $text ) {
		$order->add_order_note( $text );
		$number = '#' . $order->get_order_number();
		/* translators: %s: order number */
		$title = sprintf( __( 'Payment to check on order %s', 'communiktor-for-woocommerce' ), $number );
		$text  = $title . "\n" . $text . "\n" . $order->get_edit_order_url();
		$phone = Communiktor_Settings::enabled( 'owner_alert' ) ? Communiktor_Phone::normalize( Communiktor_Settings::get( 'owner_phone' ) ) : '';
		if ( '' !== $phone ) {
			$result = Communiktor_Api::send( $phone, array( 'text' => $text ), array( 'event' => 'order.payment_problem', 'order' => (string) $order->get_order_number() ) );
			if ( $result['ok'] ) {
				return;
			}
		}
		wp_mail( get_option( 'admin_email' ), $title, $text );
	}

	/** In the "Order actions" menu of an order. */
	public static function actions( $actions, $order = null ) {
		if ( ! $order instanceof WC_Order || '' === $order->get_billing_phone() ) {
			return $actions;
		}
		if ( in_array( $order->get_status(), Communiktor_Texts::status_names(), true ) ) {
			$actions['communiktor_message'] = __( 'WhatsApp: send the message of this status', 'communiktor-for-woocommerce' );
		}
		if ( Communiktor_Links::possible( $order ) ) {
			$actions['communiktor_link'] = __( 'WhatsApp: send a mobile money payment link', 'communiktor-for-woocommerce' );
		}
		return $actions;
	}

	public static function action_message( WC_Order $order ) {
		self::message_customer( $order );
	}

	public static function action_link( WC_Order $order ) {
		$link  = Communiktor_Links::create( $order );
		$error = isset( $link['error'] ) ? $link['error'] : '';
		$phone = Communiktor_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() );
		if ( '' === $error ) {
			$text   = Communiktor_Texts::french()
				? 'Bonjour {first_name}, voici le lien pour payer votre commande {order_number} ({order_total}) avec mobile money : {payment_link}'
				: 'Hello {first_name}, here is the link to pay your order {order_number} ({order_total}) with mobile money: {payment_link}';
			$text   = Communiktor_Texts::render( $text, Communiktor_Texts::order_values( $order, $text ) );
			$result = Communiktor_Api::send( $phone, array( 'text' => $text ), array( 'event' => 'order.payment_link', 'order' => (string) $order->get_order_number() ) );
			// On the official API, a customer who has not written for 24 hours: the store can send the link another way.
			$error = $result['ok'] ? '' : $result['message'] . ' ' . $link['url'];
		}
		$order->add_order_note(
			'' === $error
				/* translators: %s: address of the payment link */
				? sprintf( __( 'Payment link sent on WhatsApp: %s', 'communiktor-for-woocommerce' ), $link['url'] )
				/* translators: %s: reason */
				: sprintf( __( 'Payment link not sent: %s', 'communiktor-for-woocommerce' ), $error )
		);
	}

	/** In the background when Action Scheduler is there (it comes with WooCommerce). */
	private static function later( $hook, array $args ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( $hook, $args, 'communiktor' );
			return;
		}
		do_action_ref_array( $hook, $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- one of the communiktor_wc_ hooks above.
	}
}
