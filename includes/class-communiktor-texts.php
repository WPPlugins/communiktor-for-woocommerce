<?php
/**
 * The messages sent to customers, with their placeholders. The defaults are in
 * French on a French site, in English otherwise; the store can edit them all.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Texts {

	/** Order statuses a message can be sent for. */
	public static function status_names() {
		return array( 'pending', 'on-hold', 'processing', 'completed', 'cancelled', 'refunded', 'failed' );
	}

	/** The same, with their name in the settings. */
	public static function statuses() {
		return array(
			'pending'    => __( 'Waiting for payment', 'communiktor-for-woocommerce' ),
			'on-hold'    => __( 'On hold', 'communiktor-for-woocommerce' ),
			'processing' => __( 'Processing (paid)', 'communiktor-for-woocommerce' ),
			'completed'  => __( 'Completed', 'communiktor-for-woocommerce' ),
			'cancelled'  => __( 'Cancelled', 'communiktor-for-woocommerce' ),
			'refunded'   => __( 'Refunded', 'communiktor-for-woocommerce' ),
			'failed'     => __( 'Payment failed', 'communiktor-for-woocommerce' ),
		);
	}

	/** Statuses sent by default. */
	public static function default_statuses() {
		return array( 'processing', 'completed', 'cancelled' );
	}

	public static function french() {
		return strpos( get_locale(), 'fr' ) === 0;
	}

	public static function default_order_text( $status ) {
		$fr = array(
			'pending'    => 'Bonjour {first_name}, votre commande {order_number} attend son paiement ({order_total}). Vous pouvez payer ici : {payment_url}',
			'on-hold'    => 'Bonjour {first_name}, nous avons bien reçu votre commande {order_number}. Elle attend la confirmation de votre paiement. Total : {order_total}.',
			'processing' => 'Bonjour {first_name}, merci pour votre commande {order_number} chez {site_name} ! Total : {order_total}. Nous la préparons et vous tenons au courant ici.',
			'completed'  => 'Bonjour {first_name}, votre commande {order_number} est terminée. Merci pour votre achat chez {site_name} !',
			'cancelled'  => 'Bonjour {first_name}, votre commande {order_number} a été annulée. Répondez à ce message si vous avez une question.',
			'refunded'   => 'Bonjour {first_name}, votre commande {order_number} a été remboursée.',
			'failed'     => 'Bonjour {first_name}, le paiement de votre commande {order_number} n\'est pas passé. Vous pouvez réessayer ici : {payment_url}',
		);
		$en = array(
			'pending'    => 'Hello {first_name}, your order {order_number} is waiting for payment ({order_total}). You can pay here: {payment_url}',
			'on-hold'    => 'Hello {first_name}, we received your order {order_number}. It is waiting for your payment to be confirmed. Total: {order_total}.',
			'processing' => 'Hello {first_name}, thank you for your order {order_number} at {site_name}! Total: {order_total}. We are preparing it and will keep you posted here.',
			'completed'  => 'Hello {first_name}, your order {order_number} is complete. Thank you for shopping at {site_name}!',
			'cancelled'  => 'Hello {first_name}, your order {order_number} was cancelled. Reply to this message if you have a question.',
			'refunded'   => 'Hello {first_name}, your order {order_number} was refunded.',
			'failed'     => 'Hello {first_name}, the payment of your order {order_number} did not go through. You can try again here: {payment_url}',
		);
		$texts = self::french() ? $fr : $en;

		return isset( $texts[ $status ] ) ? $texts[ $status ] : '';
	}

	public static function default_owner_text() {
		return self::french()
			? "Nouvelle commande {order_number} sur {site_name} : {order_total}, de {first_name} {last_name} ({phone}).\n{items}\n{admin_url}"
			: "New order {order_number} on {site_name}: {order_total}, from {first_name} {last_name} ({phone}).\n{items}\n{admin_url}";
	}

	public static function default_cart_text() {
		return self::french()
			? 'Bonjour {first_name}, vous avez laissé {items} dans votre panier chez {site_name}. Il vous attend ici : {cart_url}'
			: 'Hello {first_name}, you left {items} in your cart at {site_name}. It is waiting for you here: {cart_url}';
	}

	/**
	 * The placeholders of an order.
	 *
	 * @param WC_Order $order The order.
	 * @param string   $text  The text to fill: a payment link is only made when it asks for one.
	 */
	public static function order_values( WC_Order $order, $text = '' ) {
		$items = array();
		$image = '';
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_quantity() . ' x ' . $item->get_name();
			$product = $image ? null : $item->get_product();
			$image   = $product ? (string) wp_get_attachment_image_url( $product->get_image_id(), 'large' ) : $image;
		}

		return array(
			'{first_name}'     => self::name( $order->get_billing_first_name() ),
			'{last_name}'      => self::name( $order->get_billing_last_name() ),
			'{order_number}'   => '#' . $order->get_order_number(),
			'{order_total}'    => html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ),
			'{order_status}'   => wc_get_order_status_name( $order->get_status() ),
			'{items}'          => implode( ', ', $items ),
			'{payment_method}' => $order->get_payment_method_title(),
			'{payment_url}'    => $order->get_checkout_payment_url(),
			'{payment_link}'   => false !== strpos( $text, '{payment_link}' ) ? Communiktor_Links::url( $order ) : '',
			'{product_image}'  => $image,
			'{order_url}'      => $order->get_view_order_url(),
			'{admin_url}'      => $order->get_edit_order_url(),
			'{phone}'          => preg_replace( '/[^\d\s+().-]/', '', $order->get_billing_phone() ),
			'{site_name}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/** Made-up values, for the test message of the settings. */
	public static function sample_values() {
		return array(
			'{first_name}'     => 'Awa',
			'{last_name}'      => 'Mbarga',
			'{order_number}'   => '#1024',
			'{order_total}'    => '15 000 FCFA',
			'{order_status}'   => wc_get_order_status_name( 'processing' ),
			'{items}'          => '2 x Test',
			'{payment_method}' => 'Mobile money',
			'{payment_url}'    => wc_get_checkout_url(),
			'{payment_link}'   => wc_get_checkout_url(),
			'{product_image}'  => wc_placeholder_img_src( 'large' ),
			'{order_url}'      => home_url( '/' ),
			'{admin_url}'      => admin_url(),
			'{phone}'          => Communiktor_Settings::get( 'owner_phone' ),
			'{site_name}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * A name as it goes in a message. Anyone can type one at checkout, with the
	 * number of someone else: a name with a link, an address or a number in it is left out.
	 */
	public static function name( $name ) {
		// Marks that cannot be seen, or that turn the text around.
		$name = preg_replace( '/[\p{Cc}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}\s]+/u', ' ', (string) $name );
		// "M.Awa" and "J.P. Diaye" are names: a space says it, and no link is left.
		$name = preg_replace( '/(?<![\p{L}\p{M}])(\p{L}{1,3})\.(?=\p{L})/u', '$1. ', (string) $name );
		if ( ! is_string( $name ) || preg_match( '~[/\\\\:@\p{N}]|[.。．｡]\p{C}*\p{L}~u', $name ) ) {
			return '';
		}
		return trim( mb_substr( trim( $name ), 0, 40 ) );
	}

	public static function render( $text, array $values ) {
		// "Hello, " and not "Hello , " without a name.
		foreach ( array( '{first_name}', '{last_name}' ) as $name ) {
			if ( isset( $values[ $name ] ) && '' === $values[ $name ] ) {
				$text = str_replace( ' ' . $name, '', (string) $text );
			}
		}
		return trim( strtr( (string) $text, $values ) );
	}
}
