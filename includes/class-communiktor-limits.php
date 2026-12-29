<?php
/**
 * How many times a visitor can make the store do something that costs money or
 * writes to someone: a code, a cart reminder. The counts are in the database,
 * so dropping the cookies does not start them again.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Limits {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'communiktor_limits';
	}

	/** Called by Communiktor_Carts::install(), with the table of the carts. */
	public static function install() {
		global $wpdb;
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				name varchar(64) NOT NULL,
				hits int(10) unsigned NOT NULL,
				ends_at bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (name),
				KEY ends_at (ends_at)
			) {$wpdb->get_charset_collate()};"
		);
	}

	/**
	 * Takes one of the times allowed, before the thing is done. In one query, so
	 * calls made together are all counted.
	 *
	 * @param string $what    What is counted: codes_visitor, codes_store...
	 * @param string $who     For whom: the network of a visitor, a phone number. Only a hash of it is kept.
	 * @param int    $max     Times allowed.
	 * @param int    $seconds Time after the first one when they start again.
	 * @return bool False when they were all taken.
	 */
	public static function take( $what, $who, $max, $seconds = HOUR_IN_SECONDS ) {
		global $wpdb;
		$name = hash_hmac( 'sha256', $what . '|' . $who, wp_salt() );
		$now  = time();
		if ( 1 === wp_rand( 1, 50 ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ends_at <= %d', self::table(), $now ) ); // phpcs:ignore WordPress.DB
		}
		$counted = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (name, hits, ends_at) VALUES (%s, 1, %d) ON DUPLICATE KEY UPDATE hits = IF(ends_at <= %d, 1, hits + 1), ends_at = IF(ends_at <= %d, %d, ends_at)', self::table(), $name, $now + $seconds, $now, $now, $now + $seconds ) ); // phpcs:ignore WordPress.DB
		$hits    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT hits FROM %i WHERE name = %s', self::table(), $name ) ); // phpcs:ignore WordPress.DB

		// What cannot be counted is refused.
		return false !== $counted && $hits > 0 && $hits <= $max;
	}

	/** The network the visitor comes from. Headers a visitor can write are not believed. */
	public static function visitor() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = preg_replace( '/^::ffff:(?=\d+\.)/i', '', $ip );
		if ( ! self::is_public( $ip ) ) {
			// A proxy of the host is in front: it adds the address it saw at the end, after what the visitor wrote.
			$seen = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) : array();
			$seen = array_filter( array_map( 'trim', $seen ), array( __CLASS__, 'is_public' ) );
			$ip   = $seen ? end( $seen ) : WC_Geolocation::get_ip_address();
		}
		/** For a store behind a service such as Cloudflare, whose server does not give the address of the visitor in REMOTE_ADDR. */
		$ip = (string) apply_filters( 'communiktor_wc_visitor_ip', $ip );

		$bytes = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : $ip;
		// A home has a whole /64 of IPv6 addresses.
		return 16 === strlen( $bytes ) && 0 !== strpos( $bytes, "\0\0\0\0\0\0\0\0\0\0\xff\xff" ) ? substr( $bytes, 0, 8 ) : $ip;
	}

	private static function is_public( $ip ) {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}
}
