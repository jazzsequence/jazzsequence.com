<?php
/**
 * Sunrise drop-in: serve the main site on additional hostnames.
 *
 * Multisite looks up the request hostname in the sites table and redirects to
 * wp-signup.php when it finds no row. This network has one real site per
 * hostname, so a second hostname for the SAME site (app.jazzsequence.com, the
 * headless backend host) has no row to find. Rather than create a duplicate
 * site, this drop-in tells core which site and network a given alias belongs
 * to. Core skips its own lookup when $current_blog and $current_site are
 * already set (wp-includes/ms-settings.php).
 *
 * The site keeps its real domain: only the lookup is aliased. Links WordPress
 * generates continue to use the site's own siteurl/home, and the cookie-domain
 * handling in mu-plugins/loader.php is unaffected.
 *
 * This file runs on EVERY request for EVERY site in the network, before
 * WordPress has loaded. Keep it dependency-free (only $wpdb and the request),
 * and keep every failure path falling through to core's normal behaviour.
 * Loaded by define( 'SUNRISE', true ) in wp-config.php.
 *
 * @package JazzSequence
 */

/**
 * Hostnames that serve an existing site, mapped to that site's blog ID.
 *
 * Not filterable: filters do not exist this early in the request.
 *
 * @return array<string,int> Lowercase hostname => blog ID.
 */
function jazzsequence_sunrise_aliases(): array {
	return [
		'app.jazzsequence.com' => 1,
	];
}

/**
 * Find the blog ID an alias hostname stands for.
 *
 * Exact matches only: a subdomain or suffix of an alias is not the alias.
 * Returns null for every host that is not an alias, which is every request
 * except the aliased one, so the common path does no work.
 *
 * @param string             $host    Request hostname, possibly with a port.
 * @param array<string,int>  $aliases Hostname => blog ID.
 * @return int|null Blog ID, or null when the host is not an alias.
 */
function jazzsequence_sunrise_resolve_alias( string $host, array $aliases ): ?int {
	/*
	 * The Host header is attacker-controlled, so normalise strictly: lowercase,
	 * at most one port of 1-5 digits, at most one trailing dot. \z (not $) so a
	 * trailing newline cannot slip past the anchor.
	 */
	$host = strtolower( $host );
	$host = (string) preg_replace( '/:\d{1,5}\z/', '', $host );
	$host = (string) preg_replace( '/\.\z/', '', $host );

	if ( '' === $host || ! isset( $aliases[ $host ] ) ) {
		return null;
	}

	return (int) $aliases[ $host ];
}

/**
 * Load the site and network rows for an alias host.
 *
 * Returns null unless BOTH rows exist, so core is never handed a site without
 * its network. Returning null means "not mine", and core carries on normally.
 *
 * @param object            $db      The $wpdb object.
 * @param string            $host    Request hostname.
 * @param array<string,int> $aliases Hostname => blog ID.
 * @return array{blog: object, site: object}|null
 */
function jazzsequence_sunrise_load( $db, string $host, array $aliases ): ?array {
	$blog_id = jazzsequence_sunrise_resolve_alias( $host, $aliases );
	if ( null === $blog_id ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from $wpdb itself.
	$blog = $db->get_row( $db->prepare( "SELECT * FROM {$db->blogs} WHERE blog_id = %d", $blog_id ) );
	if ( empty( $blog ) || empty( $blog->site_id ) ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from $wpdb itself.
	$site = $db->get_row( $db->prepare( "SELECT * FROM {$db->site} WHERE id = %d", (int) $blog->site_id ) );
	if ( empty( $site ) ) {
		return null;
	}

	return [
		'blog' => $blog,
		'site' => $site,
	];
}

/**
 * Populate the globals core checks for, when the request is for an alias.
 *
 * Does nothing if $wpdb is missing or if something earlier already chose a
 * site, and nothing at all for hosts that are not aliases.
 *
 * Core converts these rows to WP_Site / WP_Network itself after this runs.
 *
 * @return void
 */
function jazzsequence_sunrise_bootstrap(): void {
	/*
	 * Read $GLOBALS directly: `global $x` would create the key as null even when
	 * there is nothing to set.
	 */
	if ( empty( $GLOBALS['wpdb'] ) || isset( $GLOBALS['current_blog'] ) || isset( $GLOBALS['current_site'] ) ) {
		return;
	}

	$host   = isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared against a fixed allowlist.
	$result = jazzsequence_sunrise_load( $GLOBALS['wpdb'], $host, jazzsequence_sunrise_aliases() );

	if ( null === $result ) {
		return;
	}

	$GLOBALS['current_blog'] = $result['blog'];
	$GLOBALS['current_site'] = $result['site'];
}

jazzsequence_sunrise_bootstrap();
