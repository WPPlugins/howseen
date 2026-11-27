<?php
/**
 * What visitors and search engines see: FAQPage structured data and, when no SEO plugin handles it, the meta
 * description of articles published by Howseen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** An SEO plugin already prints the meta description (it received ours in howseen_save_meta). */
function howseen_seo_plugin_active() {
	return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' );
}

/** All in One SEO keeps descriptions in its own table: its documented filter receives ours for Howseen posts. */
function howseen_aioseo_description( $description ) {
	if ( is_singular() ) {
		$desc = (string) get_post_meta( get_queried_object_id(), '_howseen_meta_description', true );
		if ( '' !== $desc ) {
			return $desc;
		}
	}
	return $description;
}

function howseen_head_output() {
	if ( ! is_singular() ) {
		return;
	}
	$id = get_queried_object_id();
	if ( ! $id ) {
		return;
	}
	$desc = (string) get_post_meta( $id, '_howseen_meta_description', true );
	if ( '' !== $desc && ! howseen_seo_plugin_active() ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
	}
	$faq = json_decode( (string) get_post_meta( $id, '_howseen_faq', true ), true );
	if ( ! is_array( $faq ) || count( $faq ) < 2 ) {
		return;
	}
	$entities = array();
	foreach ( $faq as $pair ) {
		if ( is_array( $pair ) && isset( $pair['q'], $pair['a'] ) ) {
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => (string) $pair['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => (string) $pair['a'],
				),
			);
		}
	}
	if ( count( $entities ) < 2 ) {
		return;
	}
	$json = wp_json_encode(
		array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $entities,
		),
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
	);
	if ( $json ) {
		echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON_HEX_TAG: no "<" can close the script.
	}
}

/** Bing and Google ownership tags set by Howseen (site/verify), on every page: both engines read the home page. */
function howseen_verification_output() {
	$tags = array(
		'msvalidate.01'            => (string) get_option( 'howseen_verify_bing', '' ),
		'google-site-verification' => (string) get_option( 'howseen_verify_google', '' ),
	);
	foreach ( $tags as $name => $code ) {
		if ( '' !== $code ) {
			echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $code ) . '" />' . "\n";
		}
	}
}
