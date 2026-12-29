<?php
/**
 * WooCommerce > Settings > Communiktor.
 */

defined( 'ABSPATH' ) || exit;

class Communiktor_Settings {

	const PREFIX = 'communiktor_wc_';

	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_communiktor', array( __CLASS__, 'render' ) );
		add_action( 'woocommerce_update_options_communiktor', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_admin_field_communiktor_key', array( __CLASS__, 'key_field' ) );
		add_action( 'woocommerce_admin_field_communiktor_status', array( __CLASS__, 'status_field' ) );
		add_action( 'woocommerce_admin_field_communiktor_template', array( __CLASS__, 'template_field' ) );
		add_action( 'wp_ajax_communiktor_wc_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_communiktor_wc_templates', array( __CLASS__, 'ajax_templates' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** A setting, with its default. */
	public static function get( $key ) {
		$value = get_option( self::PREFIX . $key, null );
		if ( null === $value || ( '' === $value && in_array( $key, array( 'owner_text', 'cart_text' ), true ) ) ) {
			return self::default_value( $key );
		}
		return is_string( $value ) ? trim( $value ) : $value;
	}

	private static function default_value( $key ) {
		$defaults = array(
			'owner_alert' => 'yes',
			'owner_text'  => Communiktor_Texts::default_owner_text(),
			'carts'       => 'no',
			'cart_delay'  => '60',
			'cart_text'   => Communiktor_Texts::default_cart_text(),
			'otp'         => 'no',
			'otp_sender'  => 'shared',
		);
		if ( isset( $defaults[ $key ] ) ) {
			return $defaults[ $key ];
		}
		if ( preg_match( '/^order_(.+?)(_text)?$/', $key, $m ) && in_array( $m[1], Communiktor_Texts::status_names(), true ) ) {
			return isset( $m[2] ) ? Communiktor_Texts::default_order_text( $m[1] ) : ( in_array( $m[1], Communiktor_Texts::default_statuses(), true ) ? 'yes' : 'no' );
		}
		return '';
	}

	public static function enabled( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * The template chosen for a message: array{template, language, variables, header, buttons, values}.
	 * Null when none is chosen, or when it was chosen for another number.
	 */
	public static function template( $name ) {
		$template = get_option( self::PREFIX . $name . '_template', array() );
		return is_array( $template ) && ! empty( $template['template'] ) && $template['instance'] === self::get( 'instance' ) ? $template : null;
	}

	public static function add_tab( $tabs ) {
		$tabs['communiktor'] = __( 'Communiktor', 'communiktor-for-woocommerce' );
		return $tabs;
	}

	/** The numbers of the account, for the menu. */
	private static function numbers() {
		$options = array( '' => __( 'Choose a number', 'communiktor-for-woocommerce' ) );
		foreach ( Communiktor_Api::instances() as $number ) {
			$options[ $number['instance'] ] = sprintf(
				'%1$s (%2$s), %3$s',
				$number['name'],
				$number['phone'] ? '+' . $number['phone'] : $number['instance'],
				'official' === $number['type'] ? __( 'official WhatsApp API', 'communiktor-for-woocommerce' ) : __( 'WhatsApp app', 'communiktor-for-woocommerce' )
			);
		}
		$current = self::get( 'instance' );
		if ( '' !== $current && ! isset( $options[ $current ] ) ) {
			$options[ $current ] = $current;
		}
		return $options;
	}

	public static function fields() {
		$order  = '{first_name} {last_name} {order_number} {order_total} {order_status} {items} {payment_method} {payment_url} {payment_link} {order_url} {product_image} {site_name}';
		$fields = array(
			array(
				'title' => __( 'Communiktor account', 'communiktor-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: link to the Communiktor dashboard */
					__( 'Create an API key in your %s, paste it here and save: your WhatsApp numbers appear below.', 'communiktor-for-woocommerce' ),
					'<a href="https://communiktor.com/api-keys" target="_blank" rel="noopener">' . esc_html__( 'Communiktor dashboard', 'communiktor-for-woocommerce' ) . '</a>'
				),
				'id'    => self::PREFIX . 'account',
			),
			array(
				'title' => __( 'API key', 'communiktor-for-woocommerce' ),
				'id'    => self::PREFIX . 'api_key',
				'type'  => 'communiktor_key',
			),
			array(
				'title' => __( 'Connection', 'communiktor-for-woocommerce' ),
				'id'    => self::PREFIX . 'connection',
				'type'  => 'communiktor_status',
			),
			array(
				'title'   => __( 'Messages leave from', 'communiktor-for-woocommerce' ),
				'id'      => self::PREFIX . 'instance',
				'type'    => 'select',
				'options' => self::numbers(),
				'default' => '',
			),
			array(
				'title'       => __( 'Your WhatsApp number', 'communiktor-for-woocommerce' ),
				'id'          => self::PREFIX . 'owner_phone',
				'type'        => 'text',
				'placeholder' => '+237 690 00 00 00',
				'desc'        => '<button type="button" class="button" id="communiktor-wc-test">' . esc_html__( 'Send a test message', 'communiktor-for-woocommerce' ) . '</button> <span id="communiktor-wc-test-result" aria-live="polite"></span>',
			),
			array(
				'type' => 'sectionend',
				'id'   => self::PREFIX . 'account',
			),
			array(
				'title' => __( 'Order messages to your customers', 'communiktor-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Sent to the billing phone when an order reaches the status.', 'communiktor-for-woocommerce' ) . ' '
					/* translators: %s: list of placeholders */
					. sprintf( __( 'You can use: %s', 'communiktor-for-woocommerce' ), '<code>' . esc_html( $order ) . '</code>' ) . '<br>'
					. __( '{payment_link} is a mobile money link: the order is marked as paid once the customer has paid. It needs your mobile money account in Communiktor and a store in CFA francs (XAF). Otherwise it is the payment page of your store.', 'communiktor-for-woocommerce' ),
				'id'    => self::PREFIX . 'orders',
			),
		);
		foreach ( Communiktor_Texts::statuses() as $status => $label ) {
			$fields[] = array(
				'title'   => $label,
				'id'      => self::PREFIX . 'order_' . $status,
				'type'    => 'checkbox',
				'desc'    => __( 'Send a message', 'communiktor-for-woocommerce' ),
				'default' => self::default_value( 'order_' . $status ),
			);
			array_push( $fields, ...self::message_fields( 'order_' . $status, Communiktor_Texts::default_order_text( $status ) ) );
		}

		return array_merge(
			$fields,
			array(
				array(
					'type' => 'sectionend',
					'id'   => self::PREFIX . 'orders',
				),
				array(
					'title' => __( 'New order alert', 'communiktor-for-woocommerce' ),
					'type'  => 'title',
					'desc'  => __( 'A WhatsApp message to your number for each new order. You can use the same words as above, and {phone} and {admin_url}.', 'communiktor-for-woocommerce' ),
					'id'    => self::PREFIX . 'owner_section',
				),
				array(
					'title'   => __( 'Alert me', 'communiktor-for-woocommerce' ),
					'id'      => self::PREFIX . 'owner_alert',
					'type'    => 'checkbox',
					'desc'    => __( 'Send me a message for each new order', 'communiktor-for-woocommerce' ),
					'default' => 'yes',
				),
			),
			self::message_fields( 'owner', Communiktor_Texts::default_owner_text() ),
			array(
				array(
					'type' => 'sectionend',
					'id'   => self::PREFIX . 'owner_section',
				),
				array(
					'title' => __( 'Abandoned carts', 'communiktor-for-woocommerce' ),
					'type'  => 'title',
					'desc'  => __( 'When a customer types their phone number at checkout but does not order, they get one reminder after the delay. You can use: {first_name} {items} {cart_total} {cart_url} {site_name}.', 'communiktor-for-woocommerce' ),
					'id'    => self::PREFIX . 'carts_section',
				),
				array(
					'title'   => __( 'Remind them', 'communiktor-for-woocommerce' ),
					'id'      => self::PREFIX . 'carts',
					'type'    => 'checkbox',
					'desc'    => __( 'Send one WhatsApp reminder for an abandoned cart', 'communiktor-for-woocommerce' ),
					'default' => 'no',
				),
				array(
					'title'             => __( 'After (minutes)', 'communiktor-for-woocommerce' ),
					'id'                => self::PREFIX . 'cart_delay',
					'type'              => 'number',
					'default'           => '60',
					'custom_attributes' => array(
						'min'  => '15',
						'max'  => '2880',
						'step' => '5',
					),
				),
			),
			self::message_fields( 'cart', Communiktor_Texts::default_cart_text() ),
			array(
				array(
					'type' => 'sectionend',
					'id'   => self::PREFIX . 'carts_section',
				),
				array(
					'title' => __( 'WhatsApp number check', 'communiktor-for-woocommerce' ),
					'type'  => 'title',
					'desc'  => __( 'Before an order is placed, the customer receives a code on WhatsApp and types it at checkout. Codes are paid from your Communiktor message credit.', 'communiktor-for-woocommerce' ),
					'id'    => self::PREFIX . 'otp_section',
				),
				array(
					'title'   => __( 'Check the number', 'communiktor-for-woocommerce' ),
					'id'      => self::PREFIX . 'otp',
					'type'    => 'checkbox',
					'desc'    => __( 'Ask for a WhatsApp code at checkout', 'communiktor-for-woocommerce' ),
					'default' => 'no',
				),
				array(
					'title'   => __( 'Codes leave from', 'communiktor-for-woocommerce' ),
					'id'      => self::PREFIX . 'otp_sender',
					'type'    => 'select',
					'default' => 'shared',
					'options' => array(
						'shared'   => __( 'The number of Communiktor (nothing to connect)', 'communiktor-for-woocommerce' ),
						'instance' => __( 'My WhatsApp number, chosen above', 'communiktor-for-woocommerce' ),
					),
				),
				array(
					'type' => 'sectionend',
					'id'   => self::PREFIX . 'otp_section',
				),
			)
		);
	}

	/** A message: its text, or its template on the official API. The page shows the one of the chosen number. */
	private static function message_fields( $name, $text ) {
		return array(
			array(
				'title'   => __( 'Message', 'communiktor-for-woocommerce' ),
				'id'      => self::PREFIX . $name . '_text',
				'type'    => 'textarea',
				'class'   => 'communiktor-text',
				'css'     => 'min-width:420px;height:85px;',
				'default' => $text,
			),
			array(
				'title' => __( 'Template', 'communiktor-for-woocommerce' ),
				'id'    => self::PREFIX . $name . '_template',
				'type'  => 'communiktor_template',
			),
		);
	}

	/** The key is not written in the page: whoever can open the settings could take it. */
	public static function key_field( $field ) {
		printf(
			'<tr><th scope="row" class="titledesc"><label for="%1$s">%2$s</label></th><td class="forminp"><input type="password" id="%1$s" name="%1$s" value="" placeholder="%3$s" autocomplete="new-password" style="min-width:360px;" /></td></tr>',
			esc_attr( $field['id'] ),
			esc_html( $field['title'] ),
			esc_attr( '' === self::get( 'api_key' ) ? '' : __( 'Saved. Fill in to change it.', 'communiktor-for-woocommerce' ) )
		);
	}

	/** "Connected to Kmer Shop. Credit: 12 500 FCFA." */
	public static function status_field( $field ) {
		$ok      = false;
		$message = __( 'Paste your API key and save.', 'communiktor-for-woocommerce' );
		if ( '' !== self::get( 'api_key' ) ) {
			$account = Communiktor_Api::account();
			$ok      = $account['ok'];
			$message = $ok
				? sprintf(
					/* translators: 1: name of the Communiktor team, 2: credit left */
					__( 'Connected to %1$s. Credit: %2$s FCFA.', 'communiktor-for-woocommerce' ),
					$account['data']['team'],
					number_format_i18n( floor( $account['data']['credit']['balance'] ) )
				)
				/* translators: %s: error from Communiktor */
				: sprintf( __( 'Not connected: %s', 'communiktor-for-woocommerce' ), $account['message'] );
			if ( $ok && empty( $account['data']['otpService'] ) && self::enabled( 'otp' ) && 'shared' === self::get( 'otp_sender' ) ) {
				$message .= ' ' . __( 'Codes from the number of Communiktor are not available for your account at the moment: send them from your number.', 'communiktor-for-woocommerce' );
			}
		}
		printf(
			'<tr><th scope="row" class="titledesc">%1$s</th><td class="forminp"><span class="communiktor-connection %2$s">%3$s</span></td></tr>',
			esc_html( $field['title'] ),
			esc_attr( $ok ? 'is-ok' : 'is-off' ),
			esc_html( $message )
		);
	}

	/** The menu of templates; assets/settings.js fills it, with a field for each value. */
	public static function template_field( $field ) {
		$saved = get_option( $field['id'], array() );
		printf(
			'<tr class="communiktor-template"><th scope="row" class="titledesc"><label for="%1$s">%2$s</label></th><td class="forminp"><div data-communiktor-template="%1$s" data-saved="%3$s"></div></td></tr>',
			esc_attr( $field['id'] ),
			esc_html( $field['title'] ),
			esc_attr( wp_json_encode( is_array( $saved ) && $saved ? $saved : null ) )
		);
	}

	public static function save() {
		$fields = array_filter(
			self::fields(),
			function ( $field ) {
				return ! in_array( $field['type'], array( 'communiktor_key', 'communiktor_status', 'communiktor_template' ), true );
			}
		);
		woocommerce_update_options( $fields );
		// phpcs:ignore WordPress.Security.NonceVerification -- checked by WooCommerce before woocommerce_update_options.
		$key = isset( $_POST[ self::PREFIX . 'api_key' ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::PREFIX . 'api_key' ] ) ) : '';
		if ( '' !== $key ) {
			update_option( self::PREFIX . 'api_key', $key );
		}
		// A new key has other numbers.
		Communiktor_Api::forget();
		$numbers = array_column( Communiktor_Api::instances(), null, 'instance' );
		$current = self::get( 'instance' );
		if ( $numbers && ! isset( $numbers[ $current ] ) ) {
			$current = count( $numbers ) === 1 ? (string) key( $numbers ) : '';
			update_option( self::PREFIX . 'instance', $current );
		}
		if ( isset( $numbers[ $current ] ) ) {
			update_option( self::PREFIX . 'instance_type', $numbers[ $current ]['type'] );
			if ( 'official' === $numbers[ $current ]['type'] ) {
				self::save_templates( $current );
			}
		}
		// The next payment link gives the address of the store again, to the right number.
		Communiktor_Links::stop_listening();
		if ( self::enabled( 'carts' ) ) {
			Communiktor_Carts::schedule();
		} else {
			Communiktor_Carts::stop();
		}
	}

	/** Keeps each chosen template with what it takes, so a message is sent without asking for it again. */
	private static function save_templates( $instance ) {
		$known = array();
		foreach ( Communiktor_Api::templates( $instance ) as $template ) {
			$known[ $template['template'] . '|' . $template['language'] ] = $template;
		}
		$names = array_merge( array( 'owner', 'cart' ), preg_replace( '/^/', 'order_', Communiktor_Texts::status_names() ) );
		foreach ( $names as $name ) {
			$id = self::PREFIX . $name . '_template';
			// phpcs:ignore WordPress.Security.NonceVerification -- checked by WooCommerce before woocommerce_update_options.
			$posted = isset( $_POST[ $id ] ) && is_array( $_POST[ $id ] ) ? map_deep( wp_unslash( $_POST[ $id ] ), 'sanitize_text_field' ) : null;
			if ( null === $posted || ! isset( $posted['choice'] ) ) {
				continue;
			}
			if ( ! isset( $known[ $posted['choice'] ] ) ) {
				delete_option( $id );
				continue;
			}
			$template = $known[ $posted['choice'] ];
			$buttons  = array();
			foreach ( $template['buttons'] as $button ) {
				if ( $button['takesValue'] ) {
					$buttons[ (int) $button['index'] ] = (string) $button['url'];
				}
			}
			update_option(
				$id,
				array(
					'instance'  => $instance,
					'template'  => $template['template'],
					'language'  => $template['language'],
					'variables' => (int) $template['variables'],
					'header'    => isset( $template['header']['takes'] ) ? $template['header']['takes'] : null,
					'buttons'   => $buttons,
					'values'    => isset( $posted['values'] ) && is_array( $posted['values'] ) ? $posted['values'] : array(),
				)
			);
		}
	}

	/** The templates of a number, when another one is chosen on the page. */
	public static function ajax_templates() {
		check_ajax_referer( 'communiktor_wc_settings' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( self::number_details( sanitize_text_field( wp_unslash( $_GET['instance'] ?? '' ) ) ) );
	}

	/** Its type, and its templates when it is an official one. */
	private static function number_details( $instance ) {
		$numbers  = array_column( Communiktor_Api::instances(), null, 'instance' );
		$official = isset( $numbers[ $instance ] ) ? 'official' === $numbers[ $instance ]['type'] : ( self::get( 'instance' ) === $instance && Communiktor_Messages::official() );
		return array(
			'official'  => $official,
			'templates' => $official ? Communiktor_Api::templates( $instance ) : array(),
		);
	}

	/** "Send a test message", to the store owner's number. */
	public static function ajax_test() {
		check_ajax_referer( 'communiktor_wc_settings' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot do this.', 'communiktor-for-woocommerce' ) ), 403 );
		}
		$phone = Communiktor_Phone::normalize( self::get( 'owner_phone' ) );
		if ( '' === $phone ) {
			wp_send_json_error( array( 'message' => __( 'Save your WhatsApp number with its country code first.', 'communiktor-for-woocommerce' ) ) );
		}
		if ( '' === self::get( 'instance' ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose the number that sends the messages, and save first.', 'communiktor-for-woocommerce' ) ) );
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( Communiktor_Messages::official() ) {
			// The official API only takes a template here: the one of the new order alert, with made-up values.
			$template = self::template( 'owner' );
			if ( ! $template ) {
				wp_send_json_error( array( 'message' => __( 'Choose a template for the new order alert, save, then try again: the test sends it.', 'communiktor-for-woocommerce' ) ) );
			}
			$message = Communiktor_Messages::fill( $template, Communiktor_Texts::sample_values() );
		} else {
			$message = array(
				'text' => Communiktor_Texts::french()
					? sprintf( 'Test de %s : vos messages WhatsApp fonctionnent.', $site )
					: sprintf( 'Test from %s: your WhatsApp messages work.', $site ),
			);
		}
		$result = Communiktor_Api::send( $phone, $message, array( 'event' => 'test' ) );
		if ( $result['ok'] ) {
			wp_send_json_success( array( 'message' => __( 'Sent. Check your WhatsApp.', 'communiktor-for-woocommerce' ) ) );
		}
		wp_send_json_error( array( 'message' => $result['message'] ) );
	}

	public static function assets() {
		$screen = get_current_screen();
		if ( ! $screen || 'woocommerce_page_wc-settings' !== $screen->id || ! isset( $_GET['tab'] ) || 'communiktor' !== $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_enqueue_style( 'communiktor-wc-settings', COMMUNIKTOR_WC_URL . 'assets/settings.css', array(), COMMUNIKTOR_WC_VERSION );
		wp_enqueue_script( 'communiktor-wc-settings', COMMUNIKTOR_WC_URL . 'assets/settings.js', array(), COMMUNIKTOR_WC_VERSION, true );
		wp_localize_script(
			'communiktor-wc-settings',
			'communiktorSettings',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'communiktor_wc_settings' ),
				'number'  => self::number_details( self::get( 'instance' ) ),
				'strings' => array(
					'choose'   => __( 'Choose a template', 'communiktor-for-woocommerce' ),
					'none'     => __( 'This number has no approved template yet. Create one in Communiktor, on the page of the number.', 'communiktor-for-woocommerce' ),
					'help'     => __( 'On the official WhatsApp API, the first message to a customer is a template approved by Meta.', 'communiktor-for-woocommerce' ),
					/* translators: %s: number of the variable */
					'variable' => __( 'Variable %s', 'communiktor-for-woocommerce' ),
					'header'   => __( 'Header', 'communiktor-for-woocommerce' ),
					'file'     => __( 'Address of the header file', 'communiktor-for-woocommerce' ),
					/* translators: %s: text of the button */
					'button'   => __( 'Button "%s"', 'communiktor-for-woocommerce' ),
					'loading'  => __( 'Loading…', 'communiktor-for-woocommerce' ),
					'sending'  => __( 'Sending…', 'communiktor-for-woocommerce' ),
					'failed'   => __( 'The test could not be sent.', 'communiktor-for-woocommerce' ),
				),
			)
		);
	}

	public static function render() {
		woocommerce_admin_fields( self::fields() );
	}
}
