<?php
/**
 * The Harkbell key: what one looks like, and how to find it in a paste.
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A key is "emb_" plus 43 URL-safe characters: secrets.token_urlsafe(32), the
// voice engine's embed token, exactly as Harkbell hands it out. Anything looser
// would let a pasted fragment of HTML be stored and later printed into a
// script URL on every page of the site.
define( 'HARKBELL_TOKEN_PATTERN', '/^emb_[A-Za-z0-9_-]{43}$/' );
// The same key as it appears inside the dashboard's embed code or its script
// URL. Only a real query parameter counts, so "data-token=" or "mytoken=" in
// the rest of a paste never does, and the lookahead refuses a longer run of
// key characters rather than silently cutting it down to a different key.
define( 'HARKBELL_SNIPPET_TOKEN_PATTERN', '/(?:^|[?&;])token=(emb_[A-Za-z0-9_-]{43})(?![A-Za-z0-9_-])/' );
// Embed code is a few hundred bytes. A paste far longer than that is a page of
// something else, and is refused before any pattern runs over it.
define( 'HARKBELL_MAX_PASTE_LENGTH', 4000 );

/**
 * Whether a value is a well-formed Harkbell key.
 *
 * @param mixed $value Anything, including a tampered database value.
 * @return bool True only for a string that matches HARKBELL_TOKEN_PATTERN.
 */
function harkbell_is_valid_token( $value ) {
	// "D" because PCRE's $ also matches before a final newline, so a stored
	// value of "emb_…\n" would otherwise pass as a key. The modifier is added
	// here rather than in the constant, which is kept flag-free so it reads the
	// same as the dashboard's JavaScript pattern.
	return is_string( $value ) && 1 === preg_match( HARKBELL_TOKEN_PATTERN . 'D', $value );
}

/**
 * Finds the one Harkbell key in whatever the owner pasted.
 *
 * Owners copy from the dashboard in several shapes: the bare key, the whole
 * embed code, just its URL, or an editor's view of it where every "&" has
 * become "&amp;" or "&#038;". All of them carry the same key, so all of them
 * are accepted, and only the key is ever kept.
 *
 * @param mixed $input The raw submitted value.
 * @return array {
 *     @type string $token The key found, or ''.
 *     @type string $error '', 'not_found', 'too_long' or 'several'.
 * }
 */
function harkbell_parse_token_input( $input ) {
	if ( null === $input ) {
		return array(
			'token' => '',
			'error' => '',
		);
	}
	if ( ! is_string( $input ) ) {
		return array(
			'token' => '',
			'error' => 'not_found',
		);
	}

	$raw = trim( $input );
	// An empty field is how an owner removes the key, not a mistake.
	if ( '' === $raw ) {
		return array(
			'token' => '',
			'error' => '',
		);
	}

	if ( strlen( $raw ) > HARKBELL_MAX_PASTE_LENGTH ) {
		return array(
			'token' => '',
			'error' => 'too_long',
		);
	}

	$bare = trim( $raw, "\"' " );
	if ( harkbell_is_valid_token( $bare ) ) {
		return array(
			'token' => $bare,
			'error' => '',
		);
	}

	// A copied editor view turns the snippet's "&" into "&amp;" or "&#038;",
	// which would hide "&token=" from the pattern below.
	$decoded = html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	$matches = array();
	preg_match_all( HARKBELL_SNIPPET_TOKEN_PATTERN, $decoded, $matches );
	$found = isset( $matches[1] ) ? array_values( array_unique( $matches[1] ) ) : array();

	if ( 0 === count( $found ) ) {
		return array(
			'token' => '',
			'error' => 'not_found',
		);
	}
	// Two different keys means two agents' snippets pasted together. Guessing
	// one would put the wrong business's agent on this site.
	if ( count( $found ) > 1 ) {
		return array(
			'token' => '',
			'error' => 'several',
		);
	}

	return array(
		'token' => $found[0],
		'error' => '',
	);
}
