<?php
/**
 * Settings → Harkbell, and the Settings link on the Plugins screen.
 *
 * Built from WordPress's own admin markup and classes only: the plugin adds
 * no stylesheet and no script to wp-admin.
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings page's address.
 *
 * @return string The URL of Settings → Harkbell.
 */
function harkbell_settings_url() {
	return admin_url( 'options-general.php?page=' . HARKBELL_SETTINGS_PAGE );
}

/**
 * The markup a translated sentence may carry: links and light emphasis.
 *
 * @return array A wp_kses() allowlist.
 */
function harkbell_allowed_html() {
	return array(
		'a'      => array(
			'href'   => array(),
			'target' => array(),
			'rel'    => array(),
		),
		'strong' => array(),
		'code'   => array(),
		'em'     => array(),
	);
}

/**
 * Adds Settings → Harkbell.
 *
 * @return void
 */
function harkbell_add_settings_page() {
	add_options_page(
		__( 'Harkbell AI Front Desk', 'harkbell' ),
		__( 'Harkbell', 'harkbell' ),
		'manage_options',
		HARKBELL_SETTINGS_PAGE,
		'harkbell_render_settings_page'
	);
}

/**
 * Declares the settings page's one section and its three fields.
 *
 * @return void
 */
function harkbell_register_settings_fields() {
	add_settings_section( 'harkbell_main', '', 'harkbell_render_main_section', HARKBELL_SETTINGS_PAGE );
	add_settings_field(
		'harkbell_token',
		__( 'Harkbell key', 'harkbell' ),
		'harkbell_render_token_field',
		HARKBELL_SETTINGS_PAGE,
		'harkbell_main',
		array( 'label_for' => 'harkbell-token' )
	);
	add_settings_field( 'harkbell_enabled', __( 'Talk button', 'harkbell' ), 'harkbell_render_enabled_field', HARKBELL_SETTINGS_PAGE, 'harkbell_main' );
	add_settings_field( 'harkbell_targeting', __( 'Where it appears', 'harkbell' ), 'harkbell_render_targeting_field', HARKBELL_SETTINGS_PAGE, 'harkbell_main' );
}

/**
 * The main section's introduction, which is deliberately empty.
 *
 * The page's own introduction and status sit above the form, so a section
 * heading here would only repeat them.
 *
 * @return void
 */
function harkbell_render_main_section() {
}

/**
 * Prints Settings → Harkbell.
 *
 * It never calls settings_errors(): options-head.php already prints them on
 * every Settings subpage, and a second call shows every notice twice.
 *
 * @return void
 */
function harkbell_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = harkbell_get_settings();

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Harkbell AI Front Desk', 'harkbell' ) . '</h1>';

	echo '<p>' . wp_kses(
		sprintf(
			/* translators: %s: the address of Harkbell's sign-up page. */
			__( 'Harkbell AI Front Desk puts your Harkbell agent’s talk button on this site, so visitors can ask their question out loud instead of filling out a form. It needs a Harkbell account: <a href="%s">create one at harkbell.com</a>, publish your agent, and copy its key from there.', 'harkbell' ),
			esc_url( 'https://harkbell.com/signup' )
		),
		harkbell_allowed_html()
	) . '</p>';

	harkbell_render_status( $settings );

	echo '<form action="options.php" method="post">';
	settings_fields( HARKBELL_SETTINGS_PAGE );
	do_settings_sections( HARKBELL_SETTINGS_PAGE );
	submit_button();
	echo '</form>';

	if ( '' !== $settings['token'] ) {
		echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
		echo '<input type="hidden" name="action" value="harkbell_check_connection" />';
		wp_nonce_field( 'harkbell_check_connection' );
		// Its own id, because the save button above already uses "submit".
		submit_button( __( 'Check connection', 'harkbell' ), 'secondary', 'submit', false, array( 'id' => 'harkbell-check-connection' ) );
		echo '</form>';
	}

	// The same disclosure the readme's External services section makes, on
	// the page where the owner actually decides to send anything.
	echo '<p>' . wp_kses(
		sprintf(
			/* translators: 1: the address of Harkbell's Terms of Service. 2: the address of Harkbell's Privacy Policy. */
			__( 'When a key is saved, the pages you choose here load the talk button from harkbell.com, and a visitor who presses it and allows the microphone talks to Harkbell’s voice service at voice.harkbell.com. Saving a key, or pressing Check connection, sends the key and this site’s address to Harkbell to confirm it is accepted. See Harkbell’s <a href="%1$s">Terms of Service</a> and <a href="%2$s">Privacy Policy</a>.', 'harkbell' ),
			esc_url( 'https://harkbell.com/terms' ),
			esc_url( 'https://harkbell.com/privacy' )
		),
		harkbell_allowed_html()
	) . '</p>';

	echo '</div>';
}

/**
 * Prints what the plugin is doing right now, above the form.
 *
 * @param array $settings Normalised settings.
 * @return void
 */
function harkbell_render_status( array $settings ) {
	if ( '' === $settings['token'] ) {
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'No key saved yet, so nothing loads on your site and nothing is sent to Harkbell.', 'harkbell' ) . '</p></div>';
		return;
	}

	echo '<p>' . esc_html( harkbell_targeting_summary( $settings ) ) . '</p>';

	// A key whose Allowed domains list leaves this site out loads nothing,
	// silently, so the host to add is spelled out before anything goes wrong.
	$host = '<code>' . esc_html( harkbell_site_host() ) . '</code>';
	echo '<p>' . wp_kses(
		sprintf(
			/* translators: 1: this site's host name, such as example.com. 2: the same host name again. */
			__( 'This site’s address is %1$s. If the Allowed domains list under Agent → Widget in Harkbell is not empty, it has to include %2$s (Harkbell treats www and the bare domain as one site). After changing that list, republish in Harkbell so your live widget picks it up.', 'harkbell' ),
			$host,
			$host
		),
		harkbell_allowed_html()
	) . '</p>';

	$check = get_transient( HARKBELL_CHECK_TRANSIENT );
	if ( is_array( $check ) ) {
		$message = harkbell_check_message( $check );
		echo '<div class="notice notice-' . esc_attr( $message['type'] ) . ' inline"><p>' . esc_html( $message['message'] ) . '</p></div>';
	}
}

/**
 * One sentence saying where the talk button loads.
 *
 * @param array $settings Normalised settings.
 * @return string The sentence, translated.
 */
function harkbell_targeting_summary( array $settings ) {
	if ( empty( $settings['enabled'] ) ) {
		return __( 'The talk button is turned off.', 'harkbell' );
	}

	$targeting = isset( $settings['targeting'] ) ? $settings['targeting'] : 'all';
	$page_ids  = isset( $settings['page_ids'] ) && is_array( $settings['page_ids'] ) ? $settings['page_ids'] : array();
	$count     = count( $page_ids ) + ( empty( $settings['front_page'] ) ? 0 : 1 );

	if ( 'only' === $targeting ) {
		if ( 0 === $count ) {
			return __( 'The talk button is set to show only on chosen pages, and none are chosen, so it loads nowhere.', 'harkbell' );
		}
		return sprintf(
			/* translators: %s: how many pages were chosen. */
			_n( 'The talk button loads only on %s chosen page.', 'The talk button loads only on %s chosen pages.', $count, 'harkbell' ),
			number_format_i18n( $count )
		);
	}

	if ( 'except' === $targeting && $count > 0 ) {
		return sprintf(
			/* translators: %s: how many pages were chosen. */
			_n( 'The talk button loads on every page except %s chosen page.', 'The talk button loads on every page except %s chosen pages.', $count, 'harkbell' ),
			number_format_i18n( $count )
		);
	}

	return __( 'The talk button loads on every page.', 'harkbell' );
}

/**
 * Prints the key field.
 *
 * Only the normalised key is ever printed back, never what was pasted: a
 * paste can hold a whole script tag, and this page must not render it.
 *
 * @return void
 */
function harkbell_render_token_field() {
	$settings = harkbell_get_settings();
	echo '<input type="text" id="harkbell-token" name="harkbell_settings[token]" value="' . esc_attr( $settings['token'] ) . '" class="regular-text code" autocomplete="off" spellcheck="false" />';
	echo '<p class="description">' . esc_html__( 'In Harkbell, open Agent → Widget and copy the WordPress plugin key. Pasting the whole embed code works too: only the key is kept.', 'harkbell' ) . '</p>';
}

/**
 * Prints the on/off switch.
 *
 * @return void
 */
function harkbell_render_enabled_field() {
	$settings = harkbell_get_settings();
	echo '<label><input type="checkbox" name="harkbell_settings[enabled]" value="1"' . checked( $settings['enabled'], true, false ) . ' /> ';
	echo esc_html__( 'Show the talk button on this site', 'harkbell' ) . '</label>';
}

/**
 * Prints the page-targeting choice and the pages to tick.
 *
 * @return void
 */
function harkbell_render_targeting_field() {
	$settings = harkbell_get_settings();
	$modes    = array(
		'all'    => __( 'Every page', 'harkbell' ),
		'only'   => __( 'Only the pages checked below', 'harkbell' ),
		'except' => __( 'Every page except the ones checked below', 'harkbell' ),
	);

	echo '<fieldset><legend class="screen-reader-text"><span>' . esc_html__( 'Where it appears', 'harkbell' ) . '</span></legend>';
	foreach ( $modes as $value => $label ) {
		echo '<label><input type="radio" name="harkbell_settings[targeting]" value="' . esc_attr( $value ) . '"' . checked( $settings['targeting'], $value, false ) . ' /> ' . esc_html( $label ) . '</label><br />';
	}
	echo '</fieldset>';

	// Capped so a site with thousands of pages still renders this screen; the
	// ID box below reaches everything the list leaves out.
	$pages = get_pages(
		array(
			'sort_column'  => 'menu_order,post_title',
			'hierarchical' => 0,
			'number'       => 300,
		)
	);
	if ( ! is_array( $pages ) ) {
		$pages = array();
	}

	echo '<fieldset><legend class="screen-reader-text"><span>' . esc_html__( 'Pages', 'harkbell' ) . '</span></legend>';
	echo '<label><input type="checkbox" name="harkbell_settings[front_page]" value="1"' . checked( $settings['front_page'], true, false ) . ' /> ' . esc_html__( 'Your home page', 'harkbell' ) . '</label><br />';

	$listed = array();
	foreach ( $pages as $page ) {
		if ( ! is_object( $page ) || ! isset( $page->ID ) ) {
			continue;
		}
		$page_id  = (int) $page->ID;
		$title    = isset( $page->post_title ) && is_string( $page->post_title ) ? $page->post_title : '';
		$listed[] = $page_id;
		if ( '' === trim( $title ) ) {
			/* translators: %d: the page's ID. */
			$title = sprintf( __( '(no title) #%d', 'harkbell' ), $page_id );
		}
		echo '<label><input type="checkbox" name="harkbell_settings[page_ids][]" value="' . esc_attr( (string) $page_id ) . '"' . checked( in_array( $page_id, $settings['page_ids'], true ), true, false ) . ' /> ' . esc_html( $title ) . '</label><br />';
	}
	if ( 300 === count( $pages ) ) {
		echo '<p class="description">' . esc_html__( 'Showing the first 300 pages. Add any others by ID below.', 'harkbell' ) . '</p>';
	}
	echo '</fieldset>';

	// Saved IDs the list above does not show (posts, products, pages past the
	// first 300) are printed here, so saving the form again keeps them.
	$extra = array_diff( $settings['page_ids'], $listed );
	echo '<p><label for="harkbell-extra-ids">' . esc_html__( 'Other posts, by ID', 'harkbell' ) . '</label><br />';
	echo '<input type="text" id="harkbell-extra-ids" name="harkbell_settings[extra_ids]" value="' . esc_attr( implode( ', ', $extra ) ) . '" class="regular-text" autocomplete="off" /></p>';
	echo '<p class="description">' . esc_html__( 'Comma-separated IDs, for posts, products or anything else that is not a page.', 'harkbell' ) . '</p>';
}

/**
 * Adds a Settings link to the plugin's row on the Plugins screen.
 *
 * @param mixed $links The row's action links.
 * @return array The links, Settings first.
 */
function harkbell_plugin_action_links( $links ) {
	if ( ! is_array( $links ) ) {
		$links = array();
	}
	array_unshift( $links, '<a href="' . esc_url( harkbell_settings_url() ) . '">' . esc_html__( 'Settings', 'harkbell' ) . '</a>' );
	return $links;
}
