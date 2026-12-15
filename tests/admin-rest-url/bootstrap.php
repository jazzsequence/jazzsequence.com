<?php
/**
 * PHPUnit bootstrap for the admin REST URL mu-plugin tests.
 *
 * Does not load WordPress: the logic is a pure function, and the few WordPress functions the
 * glue calls are stubbed here so the tests control what they return.
 *
 * @package JazzSequence\Tests\AdminRestUrl
 */

// Autoloader — root vendor directory.
$autoload = dirname( dirname( __DIR__ ) ) . '/vendor/autoload.php';

if ( file_exists( $autoload ) ) {
	require_once $autoload;
} else {
	exit( 'No autoloader found. Run composer install.' . PHP_EOL );
}

define( 'ABSPATH', __DIR__ . '/' );

/*
 * What the stubs report. Tests change these between cases.
 *
 * @var array{is_admin: bool, home: string, site: string, filters: array<string, callable[]>}
 */
$GLOBALS['jazzsequence_test'] = [
	'is_admin' => false,
	'home'     => 'https://jazzsequence.com',
	'site'     => 'https://app.jazzsequence.com',
	'filters'  => [],
];

/**
 * Record a registered filter so a test can run it.
 *
 * @param string   $hook     Hook name.
 * @param callable $callback Callback.
 */
function add_filter( $hook, $callback ) {
	$GLOBALS['jazzsequence_test']['filters'][ $hook ][] = $callback;
}

/**
 * Stub.
 *
 * @return bool
 */
function is_admin() {
	return $GLOBALS['jazzsequence_test']['is_admin'];
}

/**
 * Stub.
 *
 * @return string
 */
function home_url() {
	return $GLOBALS['jazzsequence_test']['home'];
}

/**
 * Stub.
 *
 * @return string
 */
function site_url() {
	return $GLOBALS['jazzsequence_test']['site'];
}

require_once dirname( dirname( __DIR__ ) ) . '/wp-content/mu-plugins/admin-rest-url.php';
