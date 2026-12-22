<?php
/**
 * Suggested text for the site's privacy policy.
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The paragraphs offered to the site owner under Settings → Privacy.
 *
 * A visitor who talks to the agent sends their voice to a third party,
 * and the site's policy is where they are entitled to learn that; the owner
 * should not have to work out what to write.
 *
 * It names Google as well as Harkbell because the talk button's script asks
 * Google's public STUN server for the visitor's public address on every call,
 * so Google sees the visitor's IP address. A policy that named Harkbell alone
 * would leave out a recipient, in words the owner pasted on our advice.
 *
 * @return string HTML paragraphs.
 */
function harkbell_privacy_policy_text() {
	$home    = 'https://harkbell.com';
	$privacy = 'https://harkbell.com/privacy';
	$stun    = 'stun.l.google.com';
	$google  = 'https://policies.google.com/privacy';

	$paragraphs = array(
		sprintf(
			/* translators: %s: a link to Harkbell's website. */
			esc_html__( 'This site uses Harkbell AI Front Desk, from Harkbell (%s), to let visitors talk out loud to an AI agent that answers for this business.', 'harkbell' ),
			'<a href="' . esc_url( $home ) . '">' . esc_html( $home ) . '</a>'
		),
		esc_html__( 'When a page with the talk button loads, your browser fetches the button from harkbell.com. As with any web request, Harkbell receives your IP address, your browser’s details and the address of the page.', 'harkbell' ),
		esc_html__( 'If you press the button and allow your microphone, your voice and the conversation are sent to Harkbell to be answered. Harkbell keeps the audio, a transcript and anything you choose to say, such as your name or phone number, for the owner of this site.', 'harkbell' ),
		sprintf(
			/* translators: 1: the host name of Google's STUN server. 2: a link to Google's privacy policy. */
			esc_html__( 'As the call starts, your browser also asks Google’s public STUN server (%1$s) for your network’s public address, which a voice call in the browser uses to reach Harkbell. Google receives your IP address in that request, and nothing you say. Google’s privacy policy: %2$s', 'harkbell' ),
			esc_html( $stun ),
			'<a href="' . esc_url( $google ) . '">' . esc_html( $google ) . '</a>'
		),
		sprintf(
			/* translators: %s: a link to Harkbell's privacy policy. */
			esc_html__( 'Harkbell’s privacy policy: %s', 'harkbell' ),
			'<a href="' . esc_url( $privacy ) . '">' . esc_html( $privacy ) . '</a>'
		),
	);

	return '<p>' . implode( '</p><p>', $paragraphs ) . '</p>';
}

/**
 * Registers the suggested privacy-policy text.
 *
 * @return void
 */
function harkbell_add_privacy_policy_content() {
	// Defined in wp-admin only, and admin_init also fires where it may not be.
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	wp_add_privacy_policy_content( 'Harkbell AI Front Desk', wp_kses_post( harkbell_privacy_policy_text() ) );
}
