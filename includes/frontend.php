<?php
/**
 * The talk button on the front end: its script URL and its tag.
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates an origin: a scheme and a host, an optional port, and nothing else.
 *
 * The origins end up inside a script URL printed on every page, and one can
 * come from a filter any other plugin may hook. A path, a query or a
 * javascript: scheme would all change what that tag loads, so each of them
 * means no origin at all, and therefore no button.
 *
 * @param mixed $value A candidate origin.
 * @return string The origin in lower case, or '' when it is not one.
 */
function harkbell_origin( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$origin = rtrim( trim( $value ), '/' );
	if ( 1 !== preg_match( '#^https?://[a-z0-9.-]+(?::[0-9]{1,5})?$#i', $origin ) ) {
		return '';
	}
	return strtolower( $origin );
}

/**
 * Where the talk button's script is served from.
 *
 * @return string The validated origin, or ''.
 */
function harkbell_widget_origin() {
	/**
	 * Filters the origin the talk button's script is loaded from.
	 *
	 * @param string $origin Defaults to HARKBELL_WIDGET_ORIGIN.
	 */
	return harkbell_origin( apply_filters( 'harkbell_widget_origin', HARKBELL_WIDGET_ORIGIN ) );
}

/**
 * Where the talk button's conversations are answered.
 *
 * @return string The validated origin, or ''.
 */
function harkbell_voice_origin() {
	/**
	 * Filters the origin of Harkbell's voice service.
	 *
	 * @param string $origin Defaults to HARKBELL_VOICE_ORIGIN.
	 */
	return harkbell_origin( apply_filters( 'harkbell_voice_origin', HARKBELL_VOICE_ORIGIN ) );
}

/**
 * The talk button's script URL for a key.
 *
 * It carries no environment and no v parameter, unlike the dashboard's
 * snippet: the widget reads only token and apiEndpoint from its own URL.
 *
 * @param mixed $token A Harkbell key.
 * @return string The URL, or '' when the key or either origin is not valid.
 */
function harkbell_widget_script_url( $token ) {
	if ( ! harkbell_is_valid_token( $token ) ) {
		return '';
	}
	$widget = harkbell_widget_origin();
	$voice  = harkbell_voice_origin();
	if ( '' === $widget || '' === $voice ) {
		return '';
	}
	return $widget . '/embed/harkbell-widget.js?token=' . rawurlencode( $token ) . '&apiEndpoint=' . rawurlencode( $voice );
}

/**
 * Enqueues the talk button on front-end requests that should have it.
 *
 * There is no server-side guard against the same widget also being pasted
 * into the theme: WordPress cannot see a snippet inside a template or a block
 * reliably, so the readme warns that two copies mean two buttons.
 *
 * @return void
 */
function harkbell_enqueue_widget() {
	if ( ! harkbell_widget_should_load() ) {
		return;
	}
	$settings = harkbell_get_settings();
	$src      = harkbell_widget_script_url( $settings['token'] );
	if ( '' === $src ) {
		return;
	}

	// A null version, so WordPress appends no ?ver= to a URL the widget parses
	// for itself. Freshness comes from harkbell.com serving the script with
	// Cache-Control: no-cache, not from a version this plugin would have to
	// bump on every widget release.
	// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Versioned by harkbell.com, see above.
	wp_enqueue_script(
		HARKBELL_SCRIPT_HANDLE,
		$src,
		array(),
		null,
		array(
			'strategy'  => 'async',
			'in_footer' => true,
		)
	);
	// phpcs:enable WordPress.WP.EnqueuedResourceParameters.MissingVersion
}

/**
 * Marks the talk button's tag as off-limits to JavaScript optimisers.
 *
 * Cloudflare Rocket Loader, LiteSpeed Cache and similar plugins otherwise
 * rewrite, combine or delay the tag, dropping the ?token= query the widget
 * reads its key from. The widget then dies silently and the owner sees a site
 * with no button and no error anywhere.
 *
 * @param mixed  $tag    The script tag WordPress is about to print.
 * @param string $handle The script's handle.
 * @return mixed The tag, with the opt-out attributes when it is ours.
 */
function harkbell_script_loader_tag( $tag, $handle ) {
	if ( HARKBELL_SCRIPT_HANDLE !== $handle || ! is_string( $tag ) || false !== strpos( $tag, 'data-cfasync' ) ) {
		return $tag;
	}
	$position = strpos( $tag, '<script ' );
	if ( false === $position ) {
		return $tag;
	}
	return substr_replace( $tag, '<script data-cfasync="false" data-no-optimize="1" data-no-defer="1" data-no-minify="1" ', $position, strlen( '<script ' ) );
}
