<?php
/**
 * The plugin's one option: its shape, its defaults and its sanitizer.
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings a fresh install starts with.
 *
 * No key means nothing loads and nothing is sent anywhere: saving a key is the
 * site owner's consent to the talk button, so the default must be silent.
 *
 * @return array The default settings.
 */
function harkbell_default_settings() {
	return array(
		'token'      => '',
		'enabled'    => true,
		'targeting'  => 'all',
		'front_page' => false,
		'page_ids'   => array(),
	);
}

/**
 * The page-targeting modes the settings page offers.
 *
 * @return string[] Every accepted value of the targeting setting.
 */
function harkbell_targeting_modes() {
	return array( 'all', 'only', 'except' );
}

/**
 * Turns a list of post IDs, in any shape a form or a database can hold, into
 * a clean list.
 *
 * @param mixed $value An array of IDs, or a comma- or space-separated string.
 * @return int[] Unique positive IDs in ascending order, at most 500 of them.
 */
function harkbell_normalize_ids( $value ) {
	if ( is_string( $value ) ) {
		$value = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
	}
	if ( ! is_array( $value ) ) {
		return array();
	}

	$ids = array();
	foreach ( $value as $item ) {
		if ( is_int( $item ) ) {
			$id = $item;
		} elseif ( is_string( $item ) && '' !== $item && ctype_digit( $item ) ) {
			$id = (int) $item;
		} else {
			continue;
		}
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}

	$ids = array_unique( $ids );
	sort( $ids, SORT_NUMERIC );

	// The option is autoloaded on every request, so an unbounded list pasted
	// into the IDs box would be read on every page view of the site.
	return array_slice( $ids, 0, 500 );
}

/**
 * Coerces whatever is stored into the settings shape.
 *
 * This runs on every read, so a value tampered with in the database, or
 * written by an older or newer version, can never reach a script URL or a
 * page check in a shape the rest of the plugin does not expect.
 *
 * @param mixed $raw The stored option, or anything else.
 * @return array The settings, every key present and of the right type.
 */
function harkbell_normalize_settings( $raw ) {
	if ( ! is_array( $raw ) ) {
		$raw = array();
	}
	$defaults = harkbell_default_settings();

	$token     = isset( $raw['token'] ) && harkbell_is_valid_token( $raw['token'] ) ? $raw['token'] : '';
	$enabled   = isset( $raw['enabled'] ) ? (bool) $raw['enabled'] : $defaults['enabled'];
	$targeting = isset( $raw['targeting'] ) && in_array( $raw['targeting'], harkbell_targeting_modes(), true ) ? $raw['targeting'] : 'all';

	return array(
		'token'      => $token,
		'enabled'    => $enabled,
		'targeting'  => $targeting,
		'front_page' => ! empty( $raw['front_page'] ),
		'page_ids'   => harkbell_normalize_ids( isset( $raw['page_ids'] ) ? $raw['page_ids'] : array() ),
	);
}

/**
 * The saved settings, normalised.
 *
 * @return array The settings.
 */
function harkbell_get_settings() {
	return harkbell_normalize_settings( get_option( HARKBELL_OPTION, array() ) );
}

/**
 * Registers the option with its sanitizer.
 *
 * This runs on init rather than admin_init because the sanitizer is the only
 * thing standing between a paste and the option. WP-CLI's "wp option update"
 * and REST writes never fire admin_init, and without this they would store
 * raw input unchecked.
 *
 * @return void
 */
function harkbell_register_setting() {
	register_setting(
		HARKBELL_SETTINGS_PAGE,
		HARKBELL_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'harkbell_sanitize_settings',
			'default'           => harkbell_default_settings(),
			'show_in_rest'      => false,
		)
	);
}

/**
 * Sanitizes a submitted settings form into the stored shape.
 *
 * It must be idempotent. On the very first save WordPress runs it twice, once
 * in update_option() and again in the add_option() that call falls through
 * to, the second time over its own output. That second pass must return the
 * same array and raise no error, or the owner would see a failure notice for
 * a save that worked.
 *
 * @param mixed $input The submitted value.
 * @return array The settings to store.
 */
function harkbell_sanitize_settings( $input ) {
	$previous = harkbell_get_settings();
	if ( ! is_array( $input ) ) {
		return $previous;
	}

	$parsed = harkbell_parse_token_input( isset( $input['token'] ) ? $input['token'] : null );
	$token  = $parsed['token'];
	if ( '' !== $parsed['error'] ) {
		// A bad paste must never cost the owner a key that was working.
		$token = $previous['token'];
		harkbell_settings_error( $parsed['error'] );
	}

	$page_ids = array_merge(
		harkbell_normalize_ids( isset( $input['page_ids'] ) ? $input['page_ids'] : array() ),
		harkbell_normalize_ids( isset( $input['extra_ids'] ) ? $input['extra_ids'] : '' )
	);

	return harkbell_normalize_settings(
		array(
			'token'      => $token,
			// A checkbox that is not ticked is not submitted at all, so an
			// absent value is the owner switching the button off.
			'enabled'    => ! empty( $input['enabled'] ),
			'targeting'  => isset( $input['targeting'] ) ? $input['targeting'] : 'all',
			'front_page' => ! empty( $input['front_page'] ),
			'page_ids'   => $page_ids,
		)
	);
}

/**
 * Reports a refused paste on the settings page.
 *
 * @param string $code 'not_found', 'too_long' or 'several'.
 * @return void
 */
function harkbell_settings_error( $code ) {
	// add_settings_error() lives in wp-admin only. WP-CLI and REST writes reach
	// the sanitizer too, and calling it there would be a fatal error.
	if ( ! function_exists( 'add_settings_error' ) ) {
		return;
	}
	add_settings_error( HARKBELL_OPTION, 'harkbell_token_' . $code, harkbell_token_error_message( $code ), 'error' );
}

/**
 * The sentence shown for a refused paste.
 *
 * None of these repeats what was pasted: the paste is untrusted, and echoing
 * it back would be the one place the plugin printed it.
 *
 * @param string $code 'not_found', 'too_long' or 'several'.
 * @return string The message, translated.
 */
function harkbell_token_error_message( $code ) {
	if ( 'too_long' === $code ) {
		return __( 'That paste is too long to be a Harkbell key or embed code. Your saved key has not changed.', 'harkbell' );
	}
	if ( 'several' === $code ) {
		return __( 'That paste holds more than one Harkbell key. Paste just one. Your saved key has not changed.', 'harkbell' );
	}
	return __( 'No Harkbell key found in what you pasted. Copy the WordPress plugin key from Agent → Widget in Harkbell. Your saved key has not changed.', 'harkbell' );
}
