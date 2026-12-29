<?php
/**
 * The messages of the store. A number linked with the WhatsApp app sends the
 * text of the settings; a number on the official API sends an approved
 * template, whose values are filled with the same placeholders.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Messages {

	/** Is the store's number on the official WhatsApp API? */
	public static function official() {
		return 'official' === get_option( Communiktor_Settings::PREFIX . 'instance_type', 'linked' );
	}

	/**
	 * Sends the message of a setting.
	 *
	 * @param string   $name     Setting: order_processing, owner, cart...
	 * @param string   $receiver Phone number, digits only.
	 * @param callable $values   Takes the text to fill, gives its placeholders and their values.
	 * @param array    $metadata Kept with the message, sent back in the webhooks.
	 * @return array|null Answer of the API; null when there is nothing to send.
	 */
	public static function send( $name, $receiver, callable $values, array $metadata = array() ) {
		$template = self::official() ? Communiktor_Settings::template( $name ) : null;
		if ( $template ) {
			return Communiktor_Api::send( $receiver, self::fill( $template, $values( implode( ' ', $template['values'] ) ) ), $metadata );
		}
		// Without a template, the official API still takes a text for a customer who wrote in the last 24 hours.
		$text = Communiktor_Settings::get( $name . '_text' );
		$text = Communiktor_Texts::render( $text, $values( $text ) );
		return '' === $text ? null : Communiktor_Api::send( $receiver, array( 'text' => $text ), $metadata );
	}

	/** The template of a setting, as POST /messages/template takes it. */
	public static function fill( array $template, array $values ) {
		$message = array(
			'template'  => $template['template'],
			'language'  => $template['language'],
			'variables' => array(),
		);
		for ( $n = 1; $n <= $template['variables']; $n++ ) {
			$message['variables'][] = self::value( $template, 'body_' . $n, $values );
		}
		if ( ! empty( $template['header'] ) ) {
			$message['header'] = array( $template['header'] => self::value( $template, 'header', $values ) );
		}
		foreach ( $template['buttons'] as $index => $url ) {
			$value = self::value( $template, 'button_' . $index, $values );
			// The template holds the start of the address: a full address is cut to what comes after.
			$start = strstr( (string) $url, '{{', true );
			if ( $start && 0 === strpos( $value, $start ) && strlen( $value ) > strlen( $start ) ) {
				$value = substr( $value, strlen( $start ) );
			}
			$message['buttons'][] = array(
				'index' => (int) $index,
				'value' => $value,
			);
		}
		return $message;
	}

	/** WhatsApp refuses an empty value, and one with line breaks or many spaces. */
	private static function value( array $template, $name, array $values ) {
		$text = isset( $template['values'][ $name ] ) ? Communiktor_Texts::render( $template['values'][ $name ], $values ) : '';
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		return '' === $text ? '-' : $text;
	}
}
