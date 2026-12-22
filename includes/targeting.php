<?php
/**
 * Which front-end requests get the talk button.
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the settings' page targeting includes a request.
 *
 * @param array $settings      Normalised settings.
 * @param bool  $is_front_page Whether the request is the site's home page.
 * @param int   $object_id     The post, page or product the request shows, or 0.
 * @return bool True when the button belongs on this request.
 */
function harkbell_is_targeted( array $settings, $is_front_page, $object_id ) {
	if ( ! isset( $settings['targeting'] ) || 'all' === $settings['targeting'] ) {
		return true;
	}

	$page_ids  = isset( $settings['page_ids'] ) && is_array( $settings['page_ids'] ) ? $settings['page_ids'] : array();
	$is_chosen = ( $is_front_page && ! empty( $settings['front_page'] ) )
		|| ( (int) $object_id > 0 && in_array( (int) $object_id, $page_ids, true ) );

	if ( 'only' === $settings['targeting'] ) {
		return $is_chosen;
	}
	if ( 'except' === $settings['targeting'] ) {
		return ! $is_chosen;
	}
	return true;
}

/**
 * The ID a page checkbox would name for the current request.
 *
 * Archives deliberately answer 0: their queried object is a term, a user or a
 * post type, and a category whose term ID happened to equal a ticked page's
 * ID would otherwise get that page's button.
 *
 * @return int The post ID, the posts page's ID, or 0.
 */
function harkbell_request_object_id() {
	if ( is_singular() ) {
		return (int) get_queried_object_id();
	}
	// The blog index set under Settings → Reading is a page the owner can tick,
	// but WordPress does not report it as singular.
	if ( is_home() && ! is_front_page() ) {
		return (int) get_option( 'page_for_posts', 0 );
	}
	return 0;
}

/**
 * Whether the talk button loads on the current request.
 *
 * @return bool True when the widget should be enqueued.
 */
function harkbell_widget_should_load() {
	// An oEmbed card of one of this site's posts, shown on somebody else's
	// site, must never carry this site's agent.
	if ( is_admin() || is_feed() || is_embed() ) {
		return false;
	}

	$settings = harkbell_get_settings();
	// Decided before the filter runs, so no filter can ever load the button
	// without a key or while the owner has switched it off.
	if ( '' === $settings['token'] || ! $settings['enabled'] ) {
		return false;
	}

	$object_id = harkbell_request_object_id();

	/**
	 * Filters whether the Harkbell talk button loads on this request.
	 *
	 * Runs only once a key is saved and the button is switched on. Within that,
	 * it can veto a page targeting chose or add one targeting cannot express (a
	 * WooCommerce shop archive, say) — but it can never load the button without
	 * a key, or while the owner has switched it off.
	 *
	 * @param bool $load      Whether the page targeting includes this request.
	 * @param int  $object_id The post or page shown, or 0 on archives.
	 */
	return (bool) apply_filters( 'harkbell_widget_enabled', harkbell_is_targeted( $settings, is_front_page(), $object_id ), $object_id );
}
