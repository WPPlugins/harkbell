<?php
/**
 * Asking Harkbell whether it accepts the saved key on this site.
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The origin of a URL: its scheme, host and port.
 *
 * @param mixed $url A URL.
 * @return string 'scheme://host[:port]' in lower case, or ''.
 */
function harkbell_origin_from_url( $url ) {
	$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	$origin = $parts['scheme'] . '://' . $parts['host'];
	if ( ! empty( $parts['port'] ) ) {
		$origin .= ':' . $parts['port'];
	}
	return strtolower( $origin );
}

/**
 * The host of a URL, with its port when it has one.
 *
 * @param mixed $url A URL.
 * @return string 'host[:port]' in lower case, or ''.
 */
function harkbell_host_from_url( $url ) {
	$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return '';
	}
	$host = $parts['host'];
	if ( ! empty( $parts['port'] ) ) {
		$host .= ':' . $parts['port'];
	}
	return strtolower( $host );
}

/**
 * This site's origin, as a visitor's browser reports it to Harkbell.
 *
 * @return string 'scheme://host[:port]', or ''.
 */
function harkbell_site_origin() {
	return harkbell_origin_from_url( home_url( '/' ) );
}

/**
 * This site's host, as the owner would type it into Allowed domains.
 *
 * @return string 'host[:port]', or ''.
 */
function harkbell_site_host() {
	return harkbell_host_from_url( home_url( '/' ) );
}

/**
 * Reads Harkbell's answer to a connection check.
 *
 * The detail strings matched here are the voice engine's own, from its public
 * embed configuration route, and a test in Harkbell's repository holds them
 * to the engine's source: a reworded detail upstream would otherwise quietly
 * turn "add your domain" into "unexpected status" for every site that needs it.
 *
 * @param mixed $status The HTTP status, or 0 when there was no answer.
 * @param mixed $body   The response body.
 * @return array {
 *     @type string $state  'ok', 'domain', 'paused', 'unknown_key', 'unreachable' or 'unexpected'.
 *     @type int    $status The HTTP status.
 *     @type string $name   The business the key answers for, when Harkbell said.
 * }
 */
function harkbell_classify_check_response( $status, $body ) {
	$status = (int) $status;
	$data   = is_string( $body ) && '' !== $body ? json_decode( $body, true ) : null;
	if ( ! is_array( $data ) ) {
		$data = array();
	}
	$detail = isset( $data['detail'] ) && is_string( $data['detail'] ) ? $data['detail'] : '';

	$result = array(
		'state'  => 'unexpected',
		'status' => $status,
		'name'   => '',
	);

	if ( 200 === $status ) {
		$result['state'] = 'ok';
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) && isset( $data['settings']['businessName'] ) && is_string( $data['settings']['businessName'] ) ) {
			// The name is printed back on the settings page, so it is treated
			// like any other text from outside: stripped, and cut short.
			$name           = sanitize_text_field( $data['settings']['businessName'] );
			$result['name'] = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 120, 'UTF-8' ) : substr( $name, 0, 120 );
		}
	} elseif ( 403 === $status && 0 === strpos( $detail, 'Domain not allowed' ) ) {
		$result['state'] = 'domain';
	} elseif ( 403 === $status && false !== stripos( $detail, 'inactive' ) ) {
		$result['state'] = 'paused';
	} elseif ( 404 === $status ) {
		$result['state'] = 'unknown_key';
	} elseif ( 0 === $status || $status >= 500 ) {
		$result['state'] = 'unreachable';
	}

	return $result;
}

/**
 * Asks Harkbell whether it accepts a key on this site.
 *
 * This is the same read-only request the talk button makes on every page view,
 * sent as this site, so Harkbell applies the key's Allowed domains rule to it
 * exactly as it will for a visitor.
 *
 * @param mixed $token A Harkbell key.
 * @return array The classified answer, see harkbell_classify_check_response().
 */
function harkbell_check_connection( $token ) {
	$voice = harkbell_voice_origin();
	if ( ! harkbell_is_valid_token( $token ) || '' === $voice ) {
		return harkbell_classify_check_response( 0, '' );
	}

	$response = wp_remote_get(
		$voice . '/api/v1/public/embed/config/' . rawurlencode( $token ),
		array(
			// The settings page waits on this, so a slow answer counts as none.
			'timeout'     => 5,
			// A redirect could carry the key to a host this plugin never named.
			'redirection' => 0,
			'headers'     => array(
				'Origin' => harkbell_site_origin(),
				'Accept' => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return harkbell_classify_check_response( 0, '' );
	}
	return harkbell_classify_check_response( wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ) );
}

/**
 * Checks a key and remembers the answer for the settings page.
 *
 * @param mixed $token A Harkbell key.
 * @return array The answer, with the host it was checked as and when.
 */
function harkbell_store_connection_check( $token ) {
	$result               = harkbell_check_connection( $token );
	$result['host']       = harkbell_site_host();
	$result['checked_at'] = time();
	set_transient( HARKBELL_CHECK_TRANSIENT, $result, DAY_IN_SECONDS );
	return $result;
}

/**
 * Re-checks the connection whenever the saved key changes.
 *
 * Checking on save is what turns the most common failure, a site missing
 * from the key's Allowed domains, from an invisible absence on the front end
 * into a sentence on the settings page.
 *
 * @param mixed $old_value The previous option value.
 * @param mixed $new_value The new option value.
 * @return void
 */
function harkbell_on_settings_changed( $old_value, $new_value ) {
	$old = harkbell_normalize_settings( $old_value );
	$new = harkbell_normalize_settings( $new_value );
	if ( $old['token'] === $new['token'] ) {
		return;
	}
	if ( '' === $new['token'] ) {
		delete_transient( HARKBELL_CHECK_TRANSIENT );
		return;
	}
	harkbell_store_connection_check( $new['token'] );
}

/**
 * Runs when the option is first stored.
 *
 * @param mixed $option The option's name.
 * @param mixed $value  The stored value.
 * @return void
 */
function harkbell_on_settings_added( $option, $value ) {
	harkbell_on_settings_changed( array(), $value );
}

/**
 * Runs when the stored option changes.
 *
 * @param mixed $old_value The previous value.
 * @param mixed $value     The new value.
 * @return void
 */
function harkbell_on_settings_updated( $old_value, $value ) {
	harkbell_on_settings_changed( $old_value, $value );
}

/**
 * Handles the Check connection button, short of redirecting.
 *
 * Kept free of exit so it can be tested; the admin-post handler below does
 * the redirect.
 *
 * @return string Where to send the owner next.
 */
function harkbell_handle_check_connection_request() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to check the Harkbell connection.', 'harkbell' ), '', array( 'response' => 403 ) );
		return '';
	}
	// Dies on a missing or stale nonce. The return is checked as well so that
	// nothing below can ever run without one.
	if ( ! check_admin_referer( 'harkbell_check_connection' ) ) {
		return '';
	}

	$settings = harkbell_get_settings();
	if ( '' !== $settings['token'] ) {
		harkbell_store_connection_check( $settings['token'] );
	}
	return harkbell_settings_url();
}

/**
 * The admin-post action behind the Check connection button.
 *
 * @return void
 */
function harkbell_admin_post_check_connection() {
	wp_safe_redirect( harkbell_handle_check_connection_request() );
	exit;
}

/**
 * Words a stored connection check for the settings page.
 *
 * @param array $result A stored check, see harkbell_store_connection_check().
 * @return array {
 *     @type string $type    'success', 'warning' or 'error', the notice's colour.
 *     @type string $message Plain text; the caller escapes it.
 * }
 */
function harkbell_check_message( array $result ) {
	$state  = isset( $result['state'] ) && is_string( $result['state'] ) ? $result['state'] : '';
	$host   = isset( $result['host'] ) && is_string( $result['host'] ) ? $result['host'] : '';
	$name   = isset( $result['name'] ) && is_string( $result['name'] ) ? $result['name'] : '';
	$status = isset( $result['status'] ) ? (int) $result['status'] : 0;

	if ( 'ok' === $state ) {
		/* translators: %s: this site's host name, such as example.com. */
		$message = sprintf( __( 'Connected. Harkbell accepts this key on %s.', 'harkbell' ), $host );
		if ( '' !== $name ) {
			/* translators: %s: the name of the business the Harkbell agent answers for. */
			$message .= ' ' . sprintf( __( 'It answers for %s.', 'harkbell' ), $name );
		}
		return array(
			'type'    => 'success',
			'message' => $message,
		);
	}

	if ( 'domain' === $state ) {
		return array(
			'type'    => 'error',
			'message' => sprintf(
				/* translators: 1: this site's host name, such as example.com. 2: the same host name again. */
				__( 'Harkbell refused this site’s address, %1$s. In Harkbell, open Agent → Widget, add %2$s to Allowed domains (or empty the list), save, then republish. Visitors see no talk button until then.', 'harkbell' ),
				$host,
				$host
			),
		);
	}

	if ( 'paused' === $state ) {
		return array(
			'type'    => 'warning',
			'message' => __( 'Harkbell has switched this widget off. Open your Harkbell dashboard to see why; it comes back when the agent is live again.', 'harkbell' ),
		);
	}

	if ( 'unknown_key' === $state ) {
		return array(
			'type'    => 'error',
			'message' => __( 'Harkbell does not recognize this key. Copy the current WordPress plugin key from Agent → Widget and paste it again.', 'harkbell' ),
		);
	}

	if ( 'unreachable' === $state ) {
		return array(
			'type'    => 'warning',
			'message' => __( 'This server could not reach Harkbell just now, so the key was not checked. Visitors’ browsers connect on their own, so the button may still work. Try again in a minute.', 'harkbell' ),
		);
	}

	return array(
		'type'    => 'warning',
		/* translators: %d: the HTTP status code Harkbell answered with. */
		'message' => sprintf( __( 'Harkbell answered with an unexpected status (%d). Try again in a minute.', 'harkbell' ), $status ),
	);
}
