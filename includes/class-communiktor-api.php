<?php
/**
 * Calls to the Communiktor API with the store's key.
 *
 * Every call gives array{ok: bool, status: int, message: string, data: mixed}.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Api {

	const DEFAULT_URL = 'https://api.communiktor.com';

	/** How long the account, the numbers and the templates are kept (seconds). */
	const CACHE = 600;

	/** The address of the API. A developer can give another one in wp-config.php, never the settings: the key is sent there. */
	private static function url() {
		return untrailingslashit( defined( 'COMMUNIKTOR_WC_API_URL' ) ? (string) COMMUNIKTOR_WC_API_URL : self::DEFAULT_URL );
	}

	/** The account of the key: its team, its credit, what it can use. */
	public static function account() {
		return self::cached( '/account' );
	}

	/** The WhatsApp numbers of the account: [{instance, name, phone, type, status, active}]. */
	public static function instances() {
		$result = self::cached( '/instances' );
		return $result['ok'] && isset( $result['data']['instances'] ) ? $result['data']['instances'] : array();
	}

	/** The approved templates of an official number. */
	public static function templates( $instance ) {
		if ( '' === (string) $instance ) {
			return array();
		}
		$result = self::cached( '/templates', array( 'instance' => $instance ) );
		return $result['ok'] && isset( $result['data']['templates'] ) ? $result['data']['templates'] : array();
	}

	/** Sends a text or a template from the store's number. */
	public static function send( $receiver, array $message, array $metadata = array() ) {
		$body = array(
			'instance' => Communiktor_Settings::get( 'instance' ),
			'receiver' => $receiver,
			'metadata' => (object) array_merge( array( 'source' => 'woocommerce' ), $metadata ),
		);
		return self::call( 'POST', isset( $message['template'] ) ? '/messages/template' : '/messages/text', array_merge( $body, $message ) );
	}

	/** Sends a verification code (OTP) to a number. */
	public static function send_code( $receiver ) {
		$body = array(
			'receiver' => $receiver,
			'brand'    => mb_substr( wp_strip_all_tags( get_bloginfo( 'name' ) ), 0, 40 ),
			'language' => Communiktor_Texts::french() ? 'fr' : 'en',
		);
		// Without an instance, the code leaves from the number of Communiktor.
		if ( 'instance' === Communiktor_Settings::get( 'otp_sender' ) ) {
			$body['instance'] = Communiktor_Settings::get( 'instance' );
		}
		return self::call( 'POST', '/otp/send', $body );
	}

	/** Checks the code the customer typed. */
	public static function verify_code( $otp, $code ) {
		return self::call(
			'POST',
			'/otp/verify',
			array(
				'otp'  => $otp,
				'code' => $code,
			)
		);
	}

	/** An answer kept for a few minutes: the settings page asks for the same ones each time. */
	private static function cached( $path, array $query = array() ) {
		$name   = 'communiktor_wc_' . md5( self::url() . Communiktor_Settings::get( 'api_key' ) . $path . wp_json_encode( $query ) . get_option( 'communiktor_wc_cache', '' ) );
		$result = get_transient( $name );
		if ( ! is_array( $result ) ) {
			$result = self::call( 'GET', $path, $query, 8 );
			// A failure is kept too, for a short time: the page must not wait for each call again.
			set_transient( $name, $result, $result['ok'] ? self::CACHE : 30 );
		}
		return $result;
	}

	/** Asks again at the next call: the settings were just saved. */
	public static function forget() {
		update_option( 'communiktor_wc_cache', wp_generate_password( 8, false ), false );
	}

	/**
	 * @param string $method  GET, POST or DELETE.
	 * @param string $path    Path of the API.
	 * @param array  $payload Body of a POST, query of the others.
	 * @param int    $timeout Seconds.
	 * @return array{ok: bool, status: int, message: string, data: mixed}
	 */
	public static function call( $method, $path, array $payload = array(), $timeout = 20 ) {
		$key = Communiktor_Settings::get( 'api_key' );
		if ( '' === $key ) {
			return self::answer( false, 0, __( 'Add your Communiktor API key in WooCommerce > Settings > Communiktor.', 'communiktor-for-woocommerce' ) );
		}
		$url  = self::url() . $path;
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array(
				'Accept'     => 'application/json',
				'X-API-KEY'  => $key,
				'User-Agent' => 'Communiktor-WooCommerce/' . COMMUNIKTOR_WC_VERSION,
			),
		);
		if ( 'POST' === $method ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $payload );
		} elseif ( $payload ) {
			$url .= '?' . http_build_query( $payload );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return self::answer( false, 0, $response->get_error_message() );
		}
		$json   = json_decode( wp_remote_retrieve_body( $response ), true );
		$status = (int) wp_remote_retrieve_response_code( $response );

		return self::answer(
			$status >= 200 && $status < 300 && ! empty( $json['success'] ),
			$status,
			is_array( $json ) && isset( $json['message'] ) ? (string) $json['message'] : sprintf( 'HTTP %d', $status ),
			is_array( $json ) && isset( $json['data'] ) ? $json['data'] : null
		);
	}

	private static function answer( $ok, $status, $message, $data = null ) {
		return compact( 'ok', 'status', 'message', 'data' );
	}
}
