<?php
/**
 * Plugin Name: Admin REST URL
 * Plugin URI:  https://github.com/jazzsequence/jazzsequence.com
 * Description: Points the REST API root at the WordPress address (siteurl) inside wp-admin, so the block editor keeps working when the public address (home) is served by the headless frontend.
 * Version:     1.0.0
 * Author:      Chris Reynolds
 *
 * WHY THIS EXISTS
 *
 * WordPress builds the REST root from `home`, not `siteurl` (get_rest_url() uses
 * get_home_url()). That is right while both are the same host, and wrong once the public
 * address belongs to the headless frontend and WordPress itself lives on another host
 * (app.jazzsequence.com): the block editor's JavaScript would call
 * https://jazzsequence.com/wp-json/, which the frontend does not serve.
 *
 * `home` has to stay on the public host because everything public is built from it: permalinks,
 * links inside REST responses, and the ActivityPub actor and webfinger URLs. So the REST root is
 * moved to `siteurl` only where it is used by wp-admin, and nowhere else. REST responses, feeds
 * and the public site are untouched.
 *
 * It does nothing while `home` and `siteurl` are the same, so it can be deployed before
 * `siteurl` is changed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Move a REST URL from the home address to the WordPress address.
 *
 * Only URLs under `home` are rewritten, and only by exact path-segment prefix, so another host
 * that merely starts the same way (jazzsequence.com.evil.example, jazzsequence.community) and
 * URLs for other sites in the network are left alone.
 *
 * @param string $url  A REST URL.
 * @param string $home The home address.
 * @param string $site The WordPress address (siteurl).
 * @return string The URL on the WordPress address, or the original URL when nothing applies.
 */
function jazzsequence_admin_rest_url( string $url, string $home, string $site ): string {
	$home = rtrim( $home, '/\\' );
	$site = rtrim( $site, '/\\' );

	if ( '' === $home || '' === $site || $home === $site ) {
		return $url;
	}

	if ( 0 !== strpos( $url, $home . '/' ) ) {
		return $url;
	}

	return $site . substr( $url, strlen( $home ) );
}

/**
 * Filter callback for rest_url: applies the move inside wp-admin only.
 *
 * REST requests themselves are not admin requests, so the links WordPress puts in REST
 * responses keep the public host.
 *
 * @param string $url The REST URL.
 * @return string
 */
function jazzsequence_admin_rest_url_filter( $url ) {
	if ( ! is_admin() || ! is_string( $url ) ) {
		return $url;
	}

	return jazzsequence_admin_rest_url( $url, home_url(), site_url() );
}
add_filter( 'rest_url', 'jazzsequence_admin_rest_url_filter' );
