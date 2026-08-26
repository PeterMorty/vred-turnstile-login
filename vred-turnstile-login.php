<?php
/**
 * Plugin Name: VRED Turnstile Login
 * Description: Protects the native WordPress login and password recovery forms with Cloudflare Turnstile.
 * Version: 1.0.0
 * Author: VRED
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cloudflare Turnstile credentials.
 *
 * Replace both placeholder values with the credentials from your Turnstile widget.
 */
define( 'VRED_TURNSTILE_SITE_KEY', 'PASTE_SITE_KEY_HERE' );
define( 'VRED_TURNSTILE_SECRET_KEY', 'PASTE_SECRET_KEY_HERE' );

/** Check whether Turnstile protection is configured and enabled. */
function vred_turnstile_enabled(): bool {
	if (
		( defined( 'VRED_TURNSTILE_DISABLE' ) && VRED_TURNSTILE_DISABLE )
		|| ( defined( 'VRED_TURNSTILE_LOGIN_DISABLE' ) && VRED_TURNSTILE_LOGIN_DISABLE )
	) {
		return false;
	}

	return 'PASTE_SITE_KEY_HERE' !== VRED_TURNSTILE_SITE_KEY
		&& 'PASTE_SECRET_KEY_HERE' !== VRED_TURNSTILE_SECRET_KEY
		&& '' !== VRED_TURNSTILE_SITE_KEY
		&& '' !== VRED_TURNSTILE_SECRET_KEY;
}

/** Get the current native WordPress login action. */
function vred_turnstile_login_action(): string {
	if ( ! isset( $_REQUEST['action'] ) || ! is_string( $_REQUEST['action'] ) ) {
		return 'login';
	}

	return sanitize_key( wp_unslash( $_REQUEST['action'] ) );
}

/** Check whether this is a native WordPress login request. */
function vred_turnstile_is_native_login_request(): bool {
	global $pagenow;

	return 'wp-login.php' === $pagenow;
}

/** Load the Turnstile client script only on protected native forms. */
function vred_turnstile_enqueue_scripts(): void {
	if ( ! vred_turnstile_enabled() ) {
		return;
	}

	$action = vred_turnstile_login_action();

	if ( ! in_array( $action, array( 'login', 'lostpassword', 'retrievepassword' ), true ) ) {
		return;
	}

	wp_enqueue_script(
		'cloudflare-turnstile',
		'https://challenges.cloudflare.com/turnstile/v0/api.js',
		array(),
		null,
		false
	);

	wp_add_inline_style( 'login', '.cf-turnstile{margin:16px 0;}' );
}
add_action( 'login_enqueue_scripts', 'vred_turnstile_enqueue_scripts' );

/** Render a Turnstile widget for one protected action. */
function vred_turnstile_render_widget( string $action ): void {
	if ( ! vred_turnstile_enabled() ) {
		return;
	}

	printf(
		'<div class="cf-turnstile" data-sitekey="%1$s" data-action="%2$s"></div>',
		esc_attr( VRED_TURNSTILE_SITE_KEY ),
		esc_attr( $action )
	);
}

/** Render Turnstile inside the native WordPress login form. */
function vred_turnstile_render_login(): void {
	vred_turnstile_render_widget( 'wordpress-login' );
}
add_action( 'login_form', 'vred_turnstile_render_login' );

/** Render Turnstile inside the native WordPress password recovery form. */
function vred_turnstile_render_lostpassword(): void {
	vred_turnstile_render_widget( 'wordpress-lostpassword' );
}
add_action( 'lostpassword_form', 'vred_turnstile_render_lostpassword' );

/** Return the generic Turnstile validation error. */
function vred_turnstile_error(): WP_Error {
	return new WP_Error(
		'vred_turnstile_failed',
		__( '<strong>Error:</strong> Security verification failed. Please try again.', 'vred-turnstile-login' )
	);
}

/** Validate the submitted Turnstile token against Cloudflare. */
function vred_turnstile_verify( string $expected_action ): true|WP_Error {
	$token = isset( $_POST['cf-turnstile-response'] ) && is_string( $_POST['cf-turnstile-response'] )
		? trim( wp_unslash( $_POST['cf-turnstile-response'] ) )
		: '';

	if ( '' === $token || strlen( $token ) > 2048 ) {
		return vred_turnstile_error();
	}

	$response = wp_remote_post(
		'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		array(
			'timeout'     => 8,
			'redirection' => 0,
			'body'        => array(
				'secret'   => VRED_TURNSTILE_SECRET_KEY,
				'response' => $token,
			),
		)
	);

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return vred_turnstile_error();
	}

	$result = json_decode( wp_remote_retrieve_body( $response ), true );

	if (
		! is_array( $result )
		|| empty( $result['success'] )
		|| empty( $result['action'] )
		|| $expected_action !== $result['action']
	) {
		return vred_turnstile_error();
	}

	return true;
}

/** Validate Turnstile before WordPress checks login credentials. */
function vred_turnstile_validate_login( mixed $user, string $username, string $password ): mixed {
	unset( $username, $password );

	if (
		! vred_turnstile_enabled()
		|| ! vred_turnstile_is_native_login_request()
		|| 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' )
		|| 'login' !== vred_turnstile_login_action()
	) {
		return $user;
	}

	$result = vred_turnstile_verify( 'wordpress-login' );

	if ( true === $result ) {
		return $user;
	}

	if ( $user instanceof WP_Error ) {
		$user->add(
			'vred_turnstile_failed',
			$result->get_error_message()
		);

		return $user;
	}

	return $result;
}
add_filter( 'authenticate', 'vred_turnstile_validate_login', 0, 3 );

/** Validate Turnstile before WordPress processes native password recovery. */
function vred_turnstile_validate_lostpassword( WP_Error $errors, mixed $user_data ): WP_Error {
	unset( $user_data );

	if (
		! vred_turnstile_enabled()
		|| ! vred_turnstile_is_native_login_request()
		|| 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' )
		|| ! in_array( vred_turnstile_login_action(), array( 'lostpassword', 'retrievepassword' ), true )
	) {
		return $errors;
	}

	$result = vred_turnstile_verify( 'wordpress-lostpassword' );

	if ( true !== $result ) {
		$errors->add(
			'vred_turnstile_failed',
			$result->get_error_message()
		);
	}

	return $errors;
}
add_filter( 'lostpassword_errors', 'vred_turnstile_validate_lostpassword', 10, 2 );
