<?php
/**
 * Tests for the sunrise.php drop-in.
 *
 * Sunrise.php runs on every request for every site in the network, before
 * WordPress has finished booting. A mistake there is a network-wide outage, so
 * the tests lean toward proving the drop-in does NOTHING for hosts it does not
 * own, and fails open (falls through to core) when anything is unexpected.
 *
 * @package JazzSequence\Tests\Sunrise
 *
 * phpcs:disable Squiz.Commenting.FunctionComment.Missing
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests for jazzsequence_sunrise_*().
 */
class Test_Sunrise extends TestCase {

	private const ALIASES = [ 'app.jazzsequence.com' => 1 ];

	public function test_alias_host_resolves_to_its_blog_id(): void {
		$this->assertSame( 1, jazzsequence_sunrise_resolve_alias( 'app.jazzsequence.com', self::ALIASES ) );
	}

	public function test_host_matching_ignores_case_port_and_trailing_dot(): void {
		$this->assertSame( 1, jazzsequence_sunrise_resolve_alias( 'APP.JazzSequence.com', self::ALIASES ) );
		$this->assertSame( 1, jazzsequence_sunrise_resolve_alias( 'app.jazzsequence.com:443', self::ALIASES ) );
		$this->assertSame( 1, jazzsequence_sunrise_resolve_alias( 'app.jazzsequence.com.', self::ALIASES ) );
	}

	public function test_hosts_that_are_not_aliases_are_left_alone(): void {
		$this->assertNull( jazzsequence_sunrise_resolve_alias( 'jazzsequence.com', self::ALIASES ), 'the main site is resolved by core' );
		$this->assertNull( jazzsequence_sunrise_resolve_alias( 'recipes.jazzsequence.com', self::ALIASES ), 'other subsites are resolved by core' );
		$this->assertNull( jazzsequence_sunrise_resolve_alias( 'evil.app.jazzsequence.com', self::ALIASES ), 'a subdomain of an alias is not the alias' );
		$this->assertNull( jazzsequence_sunrise_resolve_alias( 'app.jazzsequence.com.evil.example', self::ALIASES ), 'a suffix is not the alias' );
		$this->assertNull( jazzsequence_sunrise_resolve_alias( 'xapp.jazzsequence.com', self::ALIASES ) );
	}

	/**
	 * The Host header is attacker-controlled. Anything that is not a hostname,
	 * optionally with one trailing dot and a valid port, must not match.
	 *
	 * @dataProvider malformed_hosts
	 *
	 * @param string $host Hostname as sent by the client.
	 */
	public function test_malformed_hosts_never_match( string $host ): void {
		$this->assertNull( jazzsequence_sunrise_resolve_alias( $host, self::ALIASES ) );
	}

	/**
	 * Hosts that embed an alias without being one.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function malformed_hosts(): array {
		return [
			'userinfo before'      => [ 'evil.example@app.jazzsequence.com' ],
			'userinfo after'       => [ 'app.jazzsequence.com@evil.example' ],
			'two ports'            => [ 'app.jazzsequence.com:443:80' ],
			'empty port'           => [ 'app.jazzsequence.com:' ],
			'port out of range'    => [ 'app.jazzsequence.com:99999999' ],
			'two trailing dots'    => [ 'app.jazzsequence.com..' ],
			'trailing newline'     => [ "app.jazzsequence.com\n" ],
			'newline after port'   => [ "app.jazzsequence.com:443\n" ],
			'header injection'     => [ "app.jazzsequence.com:443\r\nX-Evil: 1" ],
			'null byte'            => [ "app.jazzsequence.com\0" ],
			'leading space'        => [ ' app.jazzsequence.com' ],
			'path'                 => [ 'app.jazzsequence.com/' ],
			'fragment'             => [ 'app.jazzsequence.com#x' ],
		];
	}

	public function test_empty_or_missing_host_is_left_alone(): void {
		$this->assertNull( jazzsequence_sunrise_resolve_alias( '', self::ALIASES ), 'WP-CLI has no HTTP_HOST' );
	}

	public function test_alias_host_loads_the_aliased_blog_and_its_network(): void {
		$db       = new Fake_Wpdb();
		$db->rows = [
			'wp_blogs' => (object) [
				'blog_id' => '1',
				'site_id' => '1',
				'domain'  => 'jazzsequence.com',
				'path'    => '/',
			],
			'wp_site'  => (object) [
				'id'     => '1',
				'domain' => 'jazzsequence.com',
				'path'   => '/',
			],
		];

		$result = jazzsequence_sunrise_load( $db, 'app.jazzsequence.com', self::ALIASES );

		$this->assertSame( 'jazzsequence.com', $result['blog']->domain, 'the blog row is the real one, not rewritten to the alias' );
		$this->assertSame( '1', $result['site']->id );
	}

	public function test_non_alias_host_runs_no_queries(): void {
		$db = new Fake_Wpdb();

		$this->assertNull( jazzsequence_sunrise_load( $db, 'jazzsequence.com', self::ALIASES ) );
		$this->assertSame( [], $db->queries, 'ordinary requests must cost nothing' );
	}

	public function test_missing_blog_row_falls_through_to_core(): void {
		$db = new Fake_Wpdb();

		$this->assertNull( jazzsequence_sunrise_load( $db, 'app.jazzsequence.com', self::ALIASES ) );
	}

	public function test_missing_network_row_falls_through_to_core(): void {
		$db       = new Fake_Wpdb();
		$db->rows = [
			'wp_blogs' => (object) [
				'blog_id' => '1',
				'site_id' => '1',
				'domain'  => 'jazzsequence.com',
				'path'    => '/',
			],
		];

		$this->assertNull( jazzsequence_sunrise_load( $db, 'app.jazzsequence.com', self::ALIASES ), 'half a result would leave core with a blog and no network' );
	}

	public function test_bootstrap_without_wpdb_does_nothing(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['current_blog'], $GLOBALS['current_site'] );

		jazzsequence_sunrise_bootstrap();

		$this->assertArrayNotHasKey( 'current_blog', $GLOBALS );
		$this->assertArrayNotHasKey( 'current_site', $GLOBALS );
	}

	public function test_bootstrap_sets_the_globals_core_checks_for(): void {
		$db       = new Fake_Wpdb();
		$db->rows = [
			'wp_blogs' => (object) [
				'blog_id' => '1',
				'site_id' => '1',
				'domain'  => 'jazzsequence.com',
				'path'    => '/',
			],
			'wp_site'  => (object) [
				'id'     => '1',
				'domain' => 'jazzsequence.com',
				'path'   => '/',
			],
		];
		$GLOBALS['wpdb']      = $db;
		$_SERVER['HTTP_HOST'] = 'app.jazzsequence.com';
		unset( $GLOBALS['current_blog'], $GLOBALS['current_site'] );

		jazzsequence_sunrise_bootstrap();

		$this->assertSame( '1', $GLOBALS['current_blog']->blog_id );
		$this->assertSame( '1', $GLOBALS['current_site']->id );
		$this->assertSame( 'jazzsequence.com', $GLOBALS['current_blog']->domain );
	}

	public function test_bootstrap_does_not_overwrite_globals_something_else_set(): void {
		$existing                  = (object) [ 'blog_id' => '7' ];
		$GLOBALS['wpdb']           = new Fake_Wpdb();
		$GLOBALS['current_blog']   = $existing;
		$GLOBALS['current_site']   = (object) [ 'id' => '1' ];
		$_SERVER['HTTP_HOST']      = 'app.jazzsequence.com';

		jazzsequence_sunrise_bootstrap();

		$this->assertSame( $existing, $GLOBALS['current_blog'] );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['current_blog'], $GLOBALS['current_site'], $_SERVER['HTTP_HOST'] );
	}
}
