<?php
/**
 * PHPUnit bootstrap for the sunrise.php drop-in tests.
 *
 * Deliberately does NOT load WordPress. sunrise.php runs before WordPress has
 * finished booting, so it may only rely on $wpdb and the request. Loading the
 * whole test library here would let the drop-in quietly depend on functions
 * that do not exist yet when it really runs.
 *
 * @package JazzSequence\Tests\Sunrise
 */

// Autoloader — root vendor directory.
$autoload = dirname( dirname( __DIR__ ) ) . '/vendor/autoload.php';

if ( file_exists( $autoload ) ) {
	require_once $autoload;
} else {
	exit( 'No autoloader found. Run composer install.' . PHP_EOL );
}

require_once __DIR__ . '/class-fake-wpdb.php';
require_once dirname( dirname( __DIR__ ) ) . '/wp-content/sunrise.php';
