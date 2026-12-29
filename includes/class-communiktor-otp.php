<?php
/**
 * WhatsApp number check at checkout: a code is sent with the Communiktor OTP
 * API, the customer types it, and the order is refused until the number
 * matches a verified one. Works with the classic checkout and the block.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Otp {

	/** Codes one visitor, and all of them together, can ask for in an hour. Each one is paid by the store. */
	const MAX_PER_VISITOR = 10;
	const MAX_PER_STORE   = 60;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_communiktor_wc_send_code', array( __CLASS__, 'send' ) );
		add_action( 'wp_ajax_nopriv_communiktor_wc_send_code', array( __CLASS__, 'send' ) );
		add_action( 'wp_ajax_communiktor_wc_verify_code', array( __CLASS__, 'verify' ) );
		add_action( 'wp_ajax_nopriv_communiktor_wc_verify_code', array( __CLASS__, 'verify' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_block' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'forget' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'forget' ) );
	}

	public static function enabled() {
		return Communiktor_Settings::enabled( 'otp' );
	}

	/** The script of the checkout page: cart capture and number check. */
	public static function assets() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		$carts = Communiktor_Settings::enabled( 'carts' );
		if ( ! $carts && ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( 'communiktor-wc-checkout', COMMUNIKTOR_WC_URL . 'assets/checkout.css', array(), COMMUNIKTOR_WC_VERSION );
		wp_enqueue_script( 'communiktor-wc-checkout', COMMUNIKTOR_WC_URL . 'assets/checkout.js', array(), COMMUNIKTOR_WC_VERSION, true );
		wp_localize_script(
			'communiktor-wc-checkout',
			'communiktorCheckout',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'communiktor_wc_checkout' ),
				'carts'    => $carts,
				'otp'      => self::enabled(),
				'verified' => self::verified_phone(),
				'country'  => WC()->countries ? WC()->countries->get_base_country() : '',
				'strings'  => array(
					'title'    => __( 'Check your WhatsApp number', 'communiktor-for-woocommerce' ),
					'send'     => __( 'Get a code on WhatsApp', 'communiktor-for-woocommerce' ),
					'resend'   => __( 'Send a new code', 'communiktor-for-woocommerce' ),
					'code'     => __( 'Code received', 'communiktor-for-woocommerce' ),
					'verify'   => __( 'Check', 'communiktor-for-woocommerce' ),
					'verified' => __( 'Number checked.', 'communiktor-for-woocommerce' ),
					'sending'  => __( 'Sending…', 'communiktor-for-woocommerce' ),
					'sent'     => __( 'Code sent on WhatsApp.', 'communiktor-for-woocommerce' ),
					'phone'    => __( 'Type your phone number first.', 'communiktor-for-woocommerce' ),
					'error'    => __( 'Something went wrong. Try again.', 'communiktor-for-woocommerce' ),
					'notice'   => __( 'We may send you a reminder on WhatsApp if you do not finish your order.', 'communiktor-for-woocommerce' ),
				),
			)
		);
	}

	public static function send() {
		check_ajax_referer( 'communiktor_wc_checkout' );
		if ( ! self::enabled() || ! WC()->session || ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_error( array( 'message' => '' ) );
		}
		$phone = Communiktor_Phone::normalize( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['country'] ?? '' ) ) );
		if ( '' === $phone ) {
			wp_send_json_error( array( 'message' => __( 'Write your number with its country code, such as +237 690 00 00 00.', 'communiktor-for-woocommerce' ) ) );
		}
		// Counted before the send, on top of the API's own limits. A visitor who is stopped does not use the codes of the others.
		if ( ! Communiktor_Limits::take( 'codes_visitor', Communiktor_Limits::visitor(), (int) apply_filters( 'communiktor_wc_codes_per_visitor', self::MAX_PER_VISITOR ) )
			|| ! Communiktor_Limits::take( 'codes_store', '', (int) apply_filters( 'communiktor_wc_codes_per_hour', self::MAX_PER_STORE ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many codes asked for. Try again later.', 'communiktor-for-woocommerce' ) ) );
		}

		$result = Communiktor_Api::send_code( $phone );
		if ( ! $result['ok'] || empty( $result['data']['otp'] ) ) {
			self::log( $result );
			if ( 429 === $result['status'] ) {
				wp_send_json_error( array( 'message' => __( 'Wait a little before you ask for another code.', 'communiktor-for-woocommerce' ) ) );
			}
			wp_send_json_error( array( 'message' => __( 'The code could not be sent. Check that this number is on WhatsApp, or contact the store.', 'communiktor-for-woocommerce' ) ) );
		}
		WC()->session->set( 'communiktor_otp', array( 'id' => $result['data']['otp'], 'phone' => $phone ) );
		wp_send_json_success( array( 'message' => '' ) );
	}

	public static function verify() {
		check_ajax_referer( 'communiktor_wc_checkout' );
		$pending = WC()->session ? WC()->session->get( 'communiktor_otp' ) : null;
		$code    = preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) );
		if ( ! self::enabled() || empty( $pending['id'] ) || '' === $code ) {
			wp_send_json_error( array( 'message' => __( 'Ask for a code first.', 'communiktor-for-woocommerce' ) ) );
		}
		$result = Communiktor_Api::verify_code( $pending['id'], $code );
		if ( $result['ok'] && ! empty( $result['data']['verified'] ) ) {
			WC()->session->set( 'communiktor_verified_phone', $pending['phone'] );
			WC()->session->set( 'communiktor_otp', null );
			wp_send_json_success( array( 'phone' => $pending['phone'] ) );
		}
		$message = __( 'Something went wrong. Try again.', 'communiktor-for-woocommerce' );
		if ( ! $result['ok'] ) {
			self::log( $result );
		} else {
			$left    = isset( $result['data']['attemptsLeft'] ) ? (int) $result['data']['attemptsLeft'] : 0;
			$again   = $left > 0 && 'pending' === $result['data']['status'];
			$message = $again
				/* translators: %d: number of attempts left */
				? sprintf( __( 'This is not the right code. Attempts left: %d.', 'communiktor-for-woocommerce' ), $left )
				: __( 'This code does not work anymore. Ask for a new one.', 'communiktor-for-woocommerce' );
		}
		wp_send_json_error( array( 'message' => $message ) );
	}

	/** What the API answered is for the store (WooCommerce > Status > Logs): it can speak of its account. */
	private static function log( array $result ) {
		wc_get_logger()->warning( 'Number check: ' . $result['status'] . ' ' . $result['message'], array( 'source' => 'communiktor' ) );
	}

	public static function verified_phone() {
		return WC()->session ? (string) WC()->session->get( 'communiktor_verified_phone', '' ) : '';
	}

	/** The classic checkout. */
	public static function validate_classic( $data, $errors ) {
		if ( ! self::enabled() ) {
			return;
		}
		$phone = Communiktor_Phone::normalize( $data['billing_phone'] ?? '', $data['billing_country'] ?? '' );
		if ( '' === $phone || $phone !== self::verified_phone() ) {
			$errors->add( 'communiktor_phone', self::refusal() );
		}
	}

	/** The checkout block (Store API). */
	public static function validate_block( $order, $request ) {
		if ( ! self::enabled() ) {
			return;
		}
		$phone = Communiktor_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() );
		if ( '' === $phone || $phone !== self::verified_phone() ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'communiktor_phone_not_verified', self::refusal(), 400 ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	public static function forget() {
		if ( WC()->session ) {
			WC()->session->set( 'communiktor_verified_phone', null );
		}
	}

	private static function refusal() {
		return __( 'Check your WhatsApp number with the code you receive before placing the order.', 'communiktor-for-woocommerce' );
	}
}
