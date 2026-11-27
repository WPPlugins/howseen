<?php
/**
 * Signed requests, both directions. Same recipe as src/lib/wp-plugin-core.ts (signingString / signPluginRequest):
 * HMAC-SHA256 with the token over "ts \n nonce \n METHOD \n route \n sha256(body)", sent as "v1=<hex>".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function howseen_signature( $token, $ts, $nonce, $method, $route, $body ) {
	$data = $ts . "\n" . $nonce . "\n" . strtoupper( $method ) . "\n" . $route . "\n" . hash( 'sha256', (string) $body );
	return 'v1=' . hash_hmac( 'sha256', $data, $token );
}

/** The token pasted in Settings > Howseen ('' when none). */
function howseen_token() {
	$t = get_option( 'howseen_token', '' );
	return is_string( $t ) ? $t : '';
}

/** A token as Howseen issues it: "hswp_<payload>.<mac>". */
/** Paired: Howseen confirmed this token once. Kept through network errors; cleared by Disconnect or a refused token. */
function howseen_paired() {
	return '' !== howseen_token() && '1' === (string) get_option( 'howseen_paired', '' );
}

function howseen_token_valid_format( $token ) {
	return is_string( $token ) && strlen( $token ) < 600 && 1 === preg_match( '/^hswp_[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $token );
}

/**
 * Checks an incoming request from Howseen. Returns true or a WP_Error (401 / 409).
 *
 * @param WP_REST_Request $request Request.
 */
function howseen_verify_request( $request ) {
	$token = howseen_token();
	if ( '' === $token ) {
		return new WP_Error( 'howseen_not_configured', 'The Howseen plugin has no token (Settings > Howseen).', array( 'status' => 401 ) );
	}
	$ts    = (string) $request->get_header( 'x_howseen_timestamp' );
	$nonce = (string) $request->get_header( 'x_howseen_nonce' );
	$sig   = (string) $request->get_header( 'x_howseen_signature' );
	if ( ! ctype_digit( $ts ) ) {
		return new WP_Error( 'howseen_bad_signature', 'Missing timestamp.', array( 'status' => 401 ) );
	}
	// A clock off by more than 5 minutes is a server problem, not a revoked token: 400, never « reconnect ».
	if ( abs( time() - (int) $ts ) > HOWSEEN_SKEW ) {
		return new WP_Error( 'howseen_clock_skew', 'This server\'s clock differs from Howseen\'s by more than 5 minutes.', array( 'status' => 400 ) );
	}
	if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $nonce ) ) {
		return new WP_Error( 'howseen_bad_signature', 'Missing nonce.', array( 'status' => 401 ) );
	}
	$expected = howseen_signature( $token, $ts, $nonce, $request->get_method(), $request->get_route(), $request->get_body() );
	if ( '' === $sig || ! hash_equals( $expected, $sig ) ) {
		return new WP_Error( 'howseen_bad_signature', 'Signature refused.', array( 'status' => 401 ) );
	}
	// One-time nonce: a captured request cannot be replayed inside the clock window.
	$key = 'howseen_n_' . md5( $nonce );
	if ( false !== get_transient( $key ) ) {
		return new WP_Error( 'howseen_bad_signature', 'Request already used.', array( 'status' => 401 ) );
	}
	set_transient( $key, 1, 2 * HOWSEEN_SKEW );
	return true;
}

/**
 * Pairs this site with Howseen (token just saved) or tests the connection. Howseen answers only after it reached
 * this plugin back with a signed call, so « connected » here means publishing works.
 *
 * @return array{ok:bool,message:string}
 */
function howseen_register() {
	$token = howseen_token();
	if ( ! howseen_token_valid_format( $token ) ) {
		return array( 'ok' => false, 'message' => howseen_t( 'err_token_format' ) );
	}
	$body  = wp_json_encode(
		array(
			'token_id'       => substr( $token, 0, strrpos( $token, '.' ) ),
			'site_url'       => home_url(),
			'endpoint'       => rest_url( HOWSEEN_NAMESPACE . '/' ),
			'plugin_version' => HOWSEEN_VERSION,
			'wp_version'     => get_bloginfo( 'version' ),
		)
	);
	$ts    = (string) time();
	$nonce = wp_generate_password( 32, false, false );
	$res   = wp_remote_post(
		HOWSEEN_APP_URL . HOWSEEN_REGISTER_ROUTE,
		array(
			'timeout' => 30,
			'headers' => array(
				'Content-Type'        => 'application/json',
				'X-Howseen-Timestamp' => $ts,
				'X-Howseen-Nonce'     => $nonce,
				'X-Howseen-Signature' => howseen_signature( $token, $ts, $nonce, 'POST', HOWSEEN_REGISTER_ROUTE, $body ),
			),
			'body'    => $body,
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'message' => howseen_t( 'err_network' ) . ' ' . $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 === $code && is_array( $json ) && ! empty( $json['ok'] ) ) {
		update_option( 'howseen_paired', '1', false );
		return array( 'ok' => true, 'message' => howseen_t( 'ok_connected' ) );
	}
	$err    = is_array( $json ) && isset( $json['error'] ) ? (string) $json['error'] : 'http_' . $code;
	$detail = is_array( $json ) && isset( $json['detail'] ) ? (string) $json['detail'] : '';
	$map    = array(
		'invalid_token'  => 'err_token',
		'bad_signature'  => 'err_token',
		'token_expired'  => 'err_expired',
		'no_brand'       => 'err_token',
		'https_required' => 'err_https',
		'unreachable'    => 'err_unreachable',
		'no_author'      => 'err_no_author',
		'clock_skew'     => 'err_clock',
	);
	// A token Howseen refuses is not kept: nothing is counted or sent with it. A clock problem or a network error
	// never removes it; a signature refused for a token that was already paired neither (only a never-paired one).
	$refused = in_array( $err, array( 'invalid_token', 'token_expired', 'no_brand' ), true ) || ( 'bad_signature' === $err && ! howseen_paired() );
	if ( $refused ) {
		delete_option( 'howseen_paired' );
		delete_option( 'howseen_token' );
		wp_clear_scheduled_hook( 'howseen_send_reads' );
	}
	$msg    = isset( $map[ $err ] ) ? howseen_t( $map[ $err ] ) : howseen_t( 'err_generic' ) . ' (' . $err . ')';
	return array( 'ok' => false, 'message' => trim( $msg . ( 'unreachable' === $err && '' !== $detail ? ' ' . $detail : '' ) ) );
}

/** Status line shown in Settings > Howseen (set by the settings form and by a one-click claim). */
function howseen_set_status( $ok, $message ) {
	update_option(
		'howseen_status',
		array(
			'ok'      => (bool) $ok,
			'message' => (string) $message,
			'at'      => time(),
		),
		false
	);
}
