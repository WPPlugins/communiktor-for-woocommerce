<?php
/**
 * Abandoned carts: the number a customer types at checkout is kept with their
 * cart; without an order after the delay, they get one WhatsApp reminder with
 * a link that puts the cart back.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Carts {

	const CRON = 'communiktor_wc_carts';

	/** Carts older than this are not reminded anymore. */
	const MAX_AGE_DAYS = 7;

	/** The numbers and the carts are deleted after this. */
	const KEEP_DAYS = 30;

	/** New carts kept for one visitor in an hour. */
	const MAX_PER_VISITOR = 20;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'communiktor_carts';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				session_key varchar(64) NOT NULL,
				token varchar(40) NOT NULL,
				phone varchar(20) NOT NULL,
				first_name varchar(100) NOT NULL DEFAULT '',
				items text NOT NULL,
				contents longtext NOT NULL,
				total varchar(40) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				reminded_at datetime NULL,
				recovered_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY session_key (session_key),
				KEY token (token),
				KEY phone (phone),
				KEY updated_at (updated_at)
			) $charset;"
		);
		Communiktor_Limits::install();
		update_option( 'communiktor_wc_db_version', COMMUNIKTOR_WC_DB_VERSION );
		// Not a setting anymore since 1.1.1.
		delete_option( Communiktor_Settings::PREFIX . 'api_url' );
		if ( 'yes' === get_option( Communiktor_Settings::PREFIX . 'carts' ) ) {
			self::schedule();
		}
	}

	public static function init() {
		if ( get_option( 'communiktor_wc_db_version' ) !== COMMUNIKTOR_WC_DB_VERSION ) {
			self::install();
		}
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( self::CRON, array( __CLASS__, 'remind' ) );
		add_action( 'wp_ajax_communiktor_wc_capture', array( __CLASS__, 'capture' ) );
		add_action( 'wp_ajax_nopriv_communiktor_wc_capture', array( __CLASS__, 'capture' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'recovered' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'recovered' ), 10, 1 );
		// Before WooCommerce sends an empty cart from the checkout to the cart page.
		add_action( 'template_redirect', array( __CLASS__, 'restore' ), 1 );
		add_filter( 'woocommerce_form_field_args', array( __CLASS__, 'phone_notice' ), 10, 2 );
	}

	public static function cron_schedules( $schedules ) {
		$schedules['communiktor_five_minutes'] = array(
			'interval' => 300,
			'display'  => 'Every 5 minutes (Communiktor)',
		);
		return $schedules;
	}

	public static function schedule() {
		if ( 'communiktor_five_minutes' !== wp_get_schedule( self::CRON ) ) {
			self::unschedule();
			wp_schedule_event( time() + 300, 'communiktor_five_minutes', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** No more reminders: one last run, to delete what was kept. */
	public static function stop() {
		self::unschedule();
		wp_schedule_single_event( time() + ( self::KEEP_DAYS + 1 ) * DAY_IN_SECONDS, self::CRON );
	}

	/** Under the phone field of the checkout: the customer knows why it is kept. */
	public static function phone_notice( $args, $key ) {
		if ( 'billing_phone' === $key && Communiktor_Settings::enabled( 'carts' ) ) {
			$notice              = __( 'We may send you a reminder on WhatsApp if you do not finish your order.', 'communiktor-for-woocommerce' );
			$args['description'] = trim( ( isset( $args['description'] ) ? $args['description'] . ' ' : '' ) . $notice );
		}
		return $args;
	}

	/** The checkout page sends the number as soon as it is typed. */
	public static function capture() {
		check_ajax_referer( 'communiktor_wc_checkout' );
		if ( ! Communiktor_Settings::enabled( 'carts' ) || ! WC()->session || ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_success();
		}
		$phone = Communiktor_Phone::normalize( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['country'] ?? '' ) ) );
		if ( '' === $phone ) {
			wp_send_json_success();
		}

		$items    = array();
		$contents = array();
		foreach ( WC()->cart->get_cart() as $line ) {
			$items[]    = $line['quantity'] . ' x ' . wp_strip_all_tags( $line['data']->get_name() );
			$contents[] = array(
				'product_id'   => (int) $line['product_id'],
				'variation_id' => (int) $line['variation_id'],
				'variation'    => isset( $line['variation'] ) ? $line['variation'] : array(),
				'quantity'     => (int) $line['quantity'],
			);
		}

		global $wpdb;
		$session = (string) WC()->session->get_customer_id();
		$now     = current_time( 'mysql', true );
		$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT id, token, recovered_at FROM %i WHERE session_key = %s', self::table(), $session ) ); // phpcs:ignore WordPress.DB
		$data    = array(
			'phone'      => $phone,
			'first_name' => mb_substr( sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) ), 0, 100 ),
			'items'      => mb_substr( implode( ', ', $items ), 0, 1000 ),
			'contents'   => wp_json_encode( $contents ),
			'total'      => html_entity_decode( wp_strip_all_tags( WC()->cart->get_total() ), ENT_QUOTES, 'UTF-8' ),
			'updated_at' => $now,
		);
		if ( $row && ! $row->recovered_at ) {
			$wpdb->update( self::table(), $data, array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB
		} elseif ( Communiktor_Limits::take( 'carts_visitor', Communiktor_Limits::visitor(), (int) apply_filters( 'communiktor_wc_carts_per_visitor', self::MAX_PER_VISITOR ) ) ) {
			if ( $row ) {
				$wpdb->delete( self::table(), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB
			}
			$wpdb->insert( self::table(), array_merge( $data, array( 'session_key' => $session, 'token' => wp_generate_password( 32, false ), 'created_at' => $now ) ) ); // phpcs:ignore WordPress.DB
		}
		wp_send_json_success();
	}

	/** Ordered: no reminder for this cart, nor for another cart of the same number. */
	public static function recovered( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		global $wpdb;
		$now   = current_time( 'mysql', true );
		$phone = Communiktor_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() );
		if ( WC()->session ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET recovered_at = %s WHERE session_key = %s AND recovered_at IS NULL', self::table(), $now, (string) WC()->session->get_customer_id() ) ); // phpcs:ignore WordPress.DB
		}
		if ( '' !== $phone ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET recovered_at = %s WHERE phone = %s AND recovered_at IS NULL', self::table(), $now, $phone ) ); // phpcs:ignore WordPress.DB
		}
	}

	/** Every 5 minutes: one reminder per abandoned cart, and one per number in a week. */
	public static function remind() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s', self::table(), gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		if ( ! Communiktor_Settings::enabled( 'carts' ) ) {
			return;
		}
		$delay  = max( 15, (int) Communiktor_Settings::get( 'cart_delay' ) );
		$before = gmdate( 'Y-m-d H:i:s', time() - $delay * MINUTE_IN_SECONDS );
		$after  = gmdate( 'Y-m-d H:i:s', time() - self::MAX_AGE_DAYS * DAY_IN_SECONDS );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE reminded_at IS NULL AND recovered_at IS NULL AND updated_at < %s AND updated_at > %s ORDER BY updated_at LIMIT 50', self::table(), $before, $after ) ); // phpcs:ignore WordPress.DB

		foreach ( $rows as $row ) {
			// Taken first, so two runs never send twice.
			$taken = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET reminded_at = %s WHERE id = %d AND reminded_at IS NULL', self::table(), current_time( 'mysql', true ), $row->id ) ); // phpcs:ignore WordPress.DB
			if ( ! $taken ) {
				continue;
			}
			if ( ! Communiktor_Limits::take( 'reminder', $row->phone, 1, WEEK_IN_SECONDS ) ) {
				$wpdb->delete( self::table(), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB
				continue;
			}
			$values = array(
				'{first_name}' => Communiktor_Texts::name( $row->first_name ),
				'{items}'      => $row->items,
				'{cart_total}' => $row->total,
				'{cart_url}'   => add_query_arg( 'communiktor_cart', $row->token, wc_get_checkout_url() ),
				'{site_name}'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			);
			Communiktor_Messages::send(
				'cart',
				$row->phone,
				function () use ( $values ) {
					return $values;
				},
				array( 'event' => 'cart.abandoned' )
			);
		}
	}

	/** The link of the reminder puts the cart back, on any device. */
	public static function restore() {
		if ( empty( $_GET['communiktor_cart'] ) || ! function_exists( 'WC' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! WC()->cart || ! WC()->session ) {
			return;
		}
		global $wpdb;
		$token = sanitize_text_field( wp_unslash( $_GET['communiktor_cart'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT contents FROM %i WHERE token = %s AND recovered_at IS NULL', self::table(), $token ) ); // phpcs:ignore WordPress.DB
		if ( $row ) {
			$contents = json_decode( $row->contents, true );
			if ( is_array( $contents ) && WC()->cart->is_empty() ) {
				foreach ( $contents as $line ) {
					WC()->cart->add_to_cart( (int) $line['product_id'], max( 1, (int) $line['quantity'] ), (int) $line['variation_id'], (array) $line['variation'] );
				}
				// A visitor on another device has no session yet: the cart must survive the redirect.
				WC()->session->set_customer_session_cookie( true );
			}
		}
		wp_safe_redirect( remove_query_arg( 'communiktor_cart' ) );
		exit;
	}
}
