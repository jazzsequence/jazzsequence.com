<?php
/**
 * The base configuration for WordPress
 *
 * @link https://wordpress.org/support/article/editing-wp-config-php/
 *
 * @package WordPress
 */

// Load public and local server stuff.
require_once __DIR__ . '/server-config.php';

// Define WordPress constants.
define( 'WP_CACHE', true );
define( 'MULTISITE', true );
define( 'SUBDOMAIN_INSTALL', true );
define( 'PATH_CURRENT_SITE', '/' );
define( 'SITE_ID_CURRENT_SITE', 1 );
define( 'BLOG_ID_CURRENT_SITE', 1 );

/**
 * Load wp-content/sunrise.php, which lets the main site answer on extra
 * hostnames (app.jazzsequence.com, the headless backend host).
 */
define( 'SUNRISE', true );

/**
 * Define Dashboard Changelog repository.
 *
 * @see https://github.com/jazzsequence/dashboard-changelog#jsdc_repository
 */
define( 'JSDC_REPOSITORY', 'jazzsequence/jazzsequence.com' );

/**
 * Next.js site url
 * This is required by /wp-content/mu-plugins/headless-revalidation.php to revalidate
 * the Next.js frontend when new posts are published.
 */
define( 'NEXTJS_SITE_URL', 'https://live-jazz-nextjs15.pantheonsite.io' );

/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
