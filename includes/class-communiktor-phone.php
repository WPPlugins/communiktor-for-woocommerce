<?php
/**
 * Phone numbers as WhatsApp needs them: country code and digits only.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Phone {

	/** Benin, Congo, Ivory Coast, Italy: their numbers keep their first zero when dialed from abroad. */
	const KEEPS_ZERO = array( '229', '242', '225', '39' );

	/**
	 * "6 90 00 00 00" in Cameroon becomes "237690000000"; "+237 690..." and
	 * "00237 690..." too. Empty when it cannot be a WhatsApp number.
	 *
	 * @param string $phone   As the customer typed it.
	 * @param string $country Two-letter code of the billing country.
	 */
	public static function normalize( $phone, $country = '' ) {
		$phone = trim( (string) $phone );
		if ( '' === $phone ) {
			return '';
		}
		$international = strpos( $phone, '+' ) === 0;
		$digits        = preg_replace( '/\D/', '', $phone );
		if ( strpos( $digits, '00' ) === 0 ) {
			$digits        = substr( $digits, 2 );
			$international = true;
		}
		if ( ! $international ) {
			$calling = self::calling_code( $country );
			if ( '' === $calling ) {
				// Without its country, this could be the number of someone else.
				return '';
			}
			if ( strpos( $digits, $calling ) !== 0 ) {
				// The national prefix (0 in many countries) is not dialed from abroad.
				$digits = $calling . ( in_array( $calling, self::KEEPS_ZERO, true ) ? $digits : ltrim( $digits, '0' ) );
			}
		}
		$length = strlen( $digits );

		return ( $length >= 8 && $length <= 15 ) ? $digits : '';
	}

	/** Digits of the country's calling code ("237" for CM). */
	public static function calling_code( $country ) {
		if ( '' === $country && function_exists( 'WC' ) && WC()->countries ) {
			$country = WC()->countries->get_base_country();
		}
		if ( '' === $country || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return '';
		}
		$code = WC()->countries->get_country_calling_code( $country );
		if ( is_array( $code ) ) {
			$code = reset( $code );
		}
		return preg_replace( '/\D/', '', (string) $code );
	}
}
