<?php
/**
 * Tests for multisite awareness.
 *
 * The network tests need a multisite install, so they skip unless the suite runs
 * with WP_MULTISITE=1. The single-site tests run in both modes.
 *
 * @package JazzSequence\MCP_Abilities\Tests
 */

use JazzSequence\MCP_Abilities\Abilities\Discovery\Discovery_Engine;
use JazzSequence\MCP_Abilities\Abilities\Network\Network_Discovery;
use function JazzSequence\MCP_Abilities\scope_ability;
use function JazzSequence\MCP_Abilities\with_site;
use const JazzSequence\MCP_Abilities\NETWORK_READ_CAP;

/**
 * Test multisite awareness.
 */
class Test_Network extends WP_UnitTestCase {
	/**
	 * A second site in the network.
	 *
	 * @var int
	 */
	private $site_a = 0;

	/**
	 * Set up each test.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once JSMCP_PLUGIN_DIR . 'includes/abilities/discovery/class-discovery-engine.php';
		require_once JSMCP_PLUGIN_DIR . 'includes/abilities/network/class-network-discovery.php';

		if ( is_multisite() ) {
			$this->site_a = self::factory()->blog->create(
				[
					'domain' => 'a.' . WP_TESTS_DOMAIN,
					'path'   => '/',
					'title'  => 'Site A',
				]
			);
		}
	}

	/**
	 * Skip a test that only makes sense on a multisite install.
	 */
	private function require_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite install (run with WP_MULTISITE=1).' );
		}
	}

	/**
	 * Pick installed plugin files to activate in tests.
	 *
	 * @param int $count How many to pick.
	 * @return string[] Plugin files.
	 */
	private function installed_plugins( int $count ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$files = array_keys( get_plugins() );

		if ( count( $files ) < $count ) {
			$this->markTestSkipped( 'Not enough installed plugins to test with.' );
		}

		return array_slice( $files, 0, $count );
	}

	/**
	 * Create a super admin.
	 *
	 * @return int User ID.
	 */
	private function create_super_admin(): int {
		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );

		grant_super_admin( $user_id );

		return $user_id;
	}

	/**
	 * Single site: discover-plugins labels where each plugin comes from.
	 */
	public function test_discover_plugins_reports_source() {
		[ $plugin ] = $this->installed_plugins( 1 );

		update_option( 'active_plugins', [ $plugin ] );

		$result = ( new Discovery_Engine() )->discover_plugins();

		$this->assertArrayHasKey( $plugin, $result['data'] );
		$this->assertSame( 'site', $result['data'][ $plugin ]['source'] );
		$this->assertFalse( $result['data'][ $plugin ]['network_active'] );
	}

	/**
	 * Single site: abilities are untouched and no network abilities exist.
	 */
	public function test_single_site_has_no_network_surface() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single-site behaviour.' );
		}

		$this->assertFalse( wp_has_ability( 'jazzsequence-mcp/list-sites' ) );

		$scoped = scope_ability( 'get-option', [ 'type' => 'object' ], '__return_empty_array', 'manage_options' );

		$this->assertArrayNotHasKey( 'properties', $scoped['input_schema'] );

		$error = with_site( 1, '__return_true' );

		$this->assertWPError( $error );
		$this->assertSame( 'not_multisite', $error->get_error_code() );
	}

	/**
	 * Network-activated plugins show up in discover-plugins.
	 *
	 * They live in the network option active_sitewide_plugins, not the site's
	 * active_plugins, which is why they used to be missing.
	 */
	public function test_discover_plugins_includes_network_activated() {
		$this->require_multisite();

		[ $plugin ] = $this->installed_plugins( 1 );

		update_site_option( 'active_sitewide_plugins', [ $plugin => time() ] );

		$result = ( new Discovery_Engine() )->discover_plugins();

		$this->assertArrayHasKey( $plugin, $result['data'] );
		$this->assertTrue( $result['data'][ $plugin ]['network_active'] );
		$this->assertSame( 'network', $result['data'][ $plugin ]['source'] );
	}

	/**
	 * Network discovery separates network, site and inactive plugins.
	 */
	public function test_network_plugins_groups_by_activation() {
		$this->require_multisite();

		[ $network_plugin, $site_plugin ] = $this->installed_plugins( 2 );

		update_site_option( 'active_sitewide_plugins', [ $network_plugin => time() ] );
		update_blog_option( $this->site_a, 'active_plugins', [ $site_plugin ] );

		$data = ( new Network_Discovery() )->discover_network_plugins()['data'];

		$this->assertArrayHasKey( $network_plugin, $data['network_activated'] );
		$this->assertArrayHasKey( $site_plugin, $data['site_activated'] );
		$this->assertContains( $this->site_a, $data['site_activated'][ $site_plugin ]['active_on_sites'] );
		$this->assertArrayNotHasKey( $network_plugin, $data['inactive'] );
		$this->assertArrayNotHasKey( $site_plugin, $data['inactive'] );
	}

	/**
	 * A plugin that is active but gone from disk is reported, not hidden.
	 */
	public function test_network_plugins_reports_missing_files() {
		$this->require_multisite();

		update_site_option( 'active_sitewide_plugins', [ 'gone/gone.php' => time() ] );

		$data = ( new Network_Discovery() )->discover_network_plugins()['data'];

		$this->assertContains( 'gone/gone.php', $data['missing'] );
	}

	/**
	 * Listing sites returns each site with its theme, plugins and flags.
	 */
	public function test_list_sites_describes_each_site() {
		$this->require_multisite();

		[ $plugin ] = $this->installed_plugins( 1 );

		update_blog_option( $this->site_a, 'active_plugins', [ $plugin ] );

		$data  = ( new Network_Discovery() )->list_sites()['data'];
		$sites = array_column( $data['sites'], null, 'id' );

		$this->assertGreaterThanOrEqual( 2, $data['total'] );
		$this->assertArrayHasKey( $this->site_a, $sites );

		$site = $sites[ $this->site_a ];

		$this->assertSame( 'Site A', $site['name'] );
		$this->assertSame( [ $plugin ], $site['active_plugins'] );
		$this->assertArrayHasKey( 'stylesheet', $site['theme'] );
		$this->assertFalse( $site['archived'] );
		$this->assertFalse( $site['is_main_site'] );
		$this->assertTrue( $sites[ get_main_site_id() ]['is_main_site'] );
	}

	/**
	 * Listing sites paginates and still reports the full total.
	 */
	public function test_list_sites_paginates() {
		$this->require_multisite();

		$first  = ( new Network_Discovery() )->list_sites( [ 'number' => 1 ] )['data'];
		$second = ( new Network_Discovery() )->list_sites(
			[
				'number' => 1,
				'paged'  => 2,
			]
		)['data'];

		$this->assertCount( 1, $first['sites'] );
		$this->assertCount( 1, $second['sites'] );
		$this->assertGreaterThanOrEqual( 2, $first['total'] );
		$this->assertSame( $first['total'], $second['total'] );
		$this->assertNotSame( $first['sites'][0]['id'], $second['sites'][0]['id'] );
	}

	/**
	 * Archived and deleted sites are still listed, with their flags.
	 */
	public function test_list_sites_includes_flagged_sites() {
		$this->require_multisite();

		update_blog_status( $this->site_a, 'archived', 1 );

		$sites = array_column( ( new Network_Discovery() )->list_sites()['data']['sites'], null, 'id' );

		$this->assertTrue( $sites[ $this->site_a ]['archived'] );
	}

	/**
	 * Themes report where they are active.
	 */
	public function test_network_themes_report_active_sites() {
		$this->require_multisite();

		$data       = ( new Network_Discovery() )->discover_network_themes()['data'];
		$stylesheet = get_blog_option( $this->site_a, 'stylesheet' );

		$this->assertArrayHasKey( $stylesheet, $data );
		$this->assertContains( $this->site_a, $data[ $stylesheet ]['active_on_sites'] );
		$this->assertArrayHasKey( 'network_enabled', $data[ $stylesheet ] );
	}

	/**
	 * Network settings describe the network and list super admins, but no secrets.
	 */
	public function test_network_settings_are_allowlisted() {
		$this->require_multisite();

		$admin_id = $this->create_super_admin();

		update_site_option( 'some_license_key', 'do-not-leak' );

		$data = ( new Network_Discovery() )->discover_network_settings()['data'];

		$this->assertSame( get_current_network_id(), $data['network']['id'] );
		$this->assertGreaterThanOrEqual( 2, $data['network']['site_count'] );
		$this->assertArrayHasKey( 'registration', $data['options'] );
		$this->assertArrayNotHasKey( 'some_license_key', $data['options'] );
		$this->assertContains( $admin_id, wp_list_pluck( $data['super_admins'], 'id' ) );
		$this->assertStringNotContainsString( 'do-not-leak', wp_json_encode( $data ) );
	}

	/**
	 * Users come back with every site and role, and no email address.
	 */
	public function test_network_users_list_memberships_without_email() {
		$this->require_multisite();

		$user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );

		add_user_to_blog( $this->site_a, $user_id, 'editor' );

		$result = ( new Network_Discovery() )->list_network_users( [ 'number' => 200 ] );
		$users  = array_column( $result['data']['users'], null, 'id' );

		$this->assertArrayHasKey( $user_id, $users );

		$sites = wp_list_pluck( $users[ $user_id ]['sites'], 'roles', 'id' );

		$this->assertSame( [ 'editor' ], $sites[ $this->site_a ] );
		$this->assertSame( [ 'subscriber' ], $sites[ get_current_blog_id() ] );
		$this->assertStringNotContainsString( get_userdata( $user_id )->user_email, wp_json_encode( $result ) );
	}

	/**
	 * Users can be filtered by site, search and super admin.
	 */
	public function test_network_users_filters() {
		$this->require_multisite();

		$member = self::factory()->user->create(
			[
				'role'       => 'subscriber',
				'user_login' => 'only-on-a',
			]
		);

		remove_user_from_blog( $member, get_current_blog_id() );
		add_user_to_blog( $this->site_a, $member, 'author' );

		$admin_id  = $this->create_super_admin();
		$discovery = new Network_Discovery();

		$on_a = wp_list_pluck( $discovery->list_network_users( [ 'site_id' => $this->site_a ] )['data']['users'], 'id' );

		$this->assertContains( $member, $on_a );
		$this->assertNotContains( $admin_id, $on_a );

		$found = wp_list_pluck( $discovery->list_network_users( [ 'search' => 'only-on-a' ] )['data']['users'], 'id' );

		$this->assertSame( [ $member ], $found );

		$supers = wp_list_pluck( $discovery->list_network_users( [ 'super_admins_only' => true ] )['data']['users'], 'id' );

		$this->assertContains( $admin_id, $supers );
		$this->assertNotContains( $member, $supers );
	}

	/**
	 * With no super admins, the super-admin filter returns nobody rather than everybody.
	 */
	public function test_network_users_super_admin_filter_with_none() {
		$this->require_multisite();

		update_site_option( 'site_admins', [] );

		$result = ( new Network_Discovery() )->list_network_users( [ 'super_admins_only' => true ] );

		$this->assertSame( [], $result['data']['users'] );
	}

	/**
	 * The original site comes back after with_site(), even when the callback throws.
	 */
	public function test_with_site_restores_current_site() {
		$this->require_multisite();

		$original = get_current_blog_id();

		try {
			with_site(
				$this->site_a,
				static function () {
					throw new RuntimeException( 'boom' );
				}
			);
			$this->fail( 'The exception should have propagated.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		}

		$this->assertSame( $original, get_current_blog_id() );
	}

	/**
	 * The callback given to with_site() runs on the requested site.
	 */
	public function test_with_site_runs_on_target_site() {
		$this->require_multisite();

		$seen = with_site(
			$this->site_a,
			static function () {
				return get_current_blog_id();
			}
		);

		$this->assertSame( $this->site_a, $seen );
	}

	/**
	 * An unknown site is an error that points at list-sites.
	 */
	public function test_with_site_rejects_unknown_site() {
		$this->require_multisite();

		$error = with_site( 999999, '__return_true' );

		$this->assertWPError( $error );
		$this->assertSame( 'invalid_site', $error->get_error_code() );
		$this->assertStringContainsString( 'list-sites', $error->get_error_message() );
	}

	/**
	 * Site-scoped abilities gain a site_id and read from the requested site.
	 */
	public function test_site_scoped_ability_reads_other_site() {
		$this->require_multisite();

		update_blog_option( $this->site_a, 'jsmcp_probe', 'from-site-a' );
		update_option( 'jsmcp_probe', 'from-main' );

		wp_set_current_user( $this->create_super_admin() );

		$ability = wp_get_ability( 'jazzsequence-mcp/get-option' );

		$this->assertArrayHasKey( 'site_id', $ability->get_input_schema()['properties'] );

		$here  = $ability->execute( [ 'option_name' => 'jsmcp_probe' ] );
		$there = $ability->execute(
			[
				'option_name' => 'jsmcp_probe',
				'site_id'     => $this->site_a,
			]
		);

		$this->assertSame( 'from-main', $here['value'] );
		$this->assertArrayNotHasKey( 'site', $here );
		$this->assertSame( 'from-site-a', $there['value'] );
		$this->assertSame( $this->site_a, $there['site']['id'] );
		$this->assertSame( 'Site A', $there['site']['name'] );
	}

	/**
	 * Runtime-registered discovery (post types and the like) is not site-scoped.
	 */
	public function test_runtime_discovery_has_no_site_id() {
		$this->require_multisite();

		foreach ( [ 'discover-post-types', 'discover-taxonomies', 'discover-blocks', 'discover-hooks', 'create-post', 'update-option' ] as $id ) {
			$ability = wp_get_ability( 'jazzsequence-mcp/' . $id );

			$this->assertArrayNotHasKey( 'site_id', $ability->get_input_schema()['properties'] ?? [], $id );
		}
	}

	/**
	 * Targeting another site needs the network read capability as well.
	 */
	public function test_targeting_another_site_needs_network_capability() {
		$this->require_multisite();

		$scoped = scope_ability( 'get-option', [ 'type' => 'object' ], '__return_empty_array', 'manage_options' );
		$check  = $scoped['permission_callback'];
		$other  = [ 'site_id' => $this->site_a ];
		$own    = [ 'site_id' => get_current_blog_id() ];

		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

		wp_set_current_user( $admin );

		$this->assertTrue( $check( [] ), 'Own site needs only the ability capability.' );
		$this->assertTrue( $check( $own ) );
		$this->assertFalse( $check( $other ), 'A plain site admin cannot reach another site.' );

		wp_set_current_user( $this->create_super_admin() );

		$this->assertTrue( $check( $other ), 'Super admins hold every capability.' );
	}

	/**
	 * The MCP user gets the network read capability, and it can be switched off.
	 */
	public function test_mcp_user_is_granted_network_read() {
		$this->require_multisite();

		$mcp_user = self::factory()->user->create(
			[
				'role'       => 'administrator',
				'user_login' => 'claude-mcp',
			]
		);
		$other    = self::factory()->user->create( [ 'role' => 'administrator' ] );

		$this->assertTrue( user_can( $mcp_user, NETWORK_READ_CAP ) );
		$this->assertFalse( user_can( $other, NETWORK_READ_CAP ) );

		add_filter( 'jsmcp_grant_network_read', '__return_false' );

		$this->assertFalse( user_can( $mcp_user, NETWORK_READ_CAP ) );

		remove_filter( 'jsmcp_grant_network_read', '__return_false' );
	}

	/**
	 * The MCP user, with its real role and no membership of other sites, can use everything.
	 *
	 * Guards against capability checks that only a super admin or a plain administrator
	 * passes: on multisite activate_plugins maps to manage_network_plugins, which the
	 * AI Manager role does not have.
	 */
	public function test_mcp_user_with_real_role_can_use_network_abilities() {
		$this->require_multisite();

		update_blog_option( $this->site_a, 'jsmcp_probe', 'from-a' );

		$this->assertNotNull( get_role( 'ai_manager' ), 'The role is registered on init.' );

		$user_id = self::factory()->user->create(
			[
				'role'       => 'ai_manager',
				'user_login' => 'claude-mcp',
			]
		);

		wp_set_current_user( $user_id );

		$this->assertFalse( is_super_admin( $user_id ) );
		$this->assertFalse( is_user_member_of_blog( $user_id, $this->site_a ) );
		$this->assertFalse( user_can( $user_id, 'manage_network' ) );

		$network_ids = [
			'list-sites',
			'discover-network-plugins',
			'discover-network-themes',
			'discover-network-settings',
			'list-network-users',
		];

		foreach ( $network_ids as $id ) {
			$this->assertNotWPError( wp_get_ability( 'jazzsequence-mcp/' . $id )->execute( [] ), $id );
		}

		foreach ( [ 'discover-plugins', 'discover-menus', 'discover-options', 'discover-capabilities', 'discover-cron-jobs', 'query-posts' ] as $id ) {
			$result = wp_get_ability( 'jazzsequence-mcp/' . $id )->execute( [ 'site_id' => $this->site_a ] );

			$this->assertNotWPError( $result, $id );
			$this->assertSame( $this->site_a, $result['site']['id'], $id );
		}

		$own = wp_get_ability( 'jazzsequence-mcp/discover-plugins' )->execute( [] );

		$this->assertNotWPError( $own, 'discover-plugins on its own site' );

		$option = wp_get_ability( 'jazzsequence-mcp/get-option' )->execute(
			[
				'option_name' => 'jsmcp_probe',
				'site_id'     => $this->site_a,
			]
		);

		$this->assertSame( 'from-a', $option['value'] );
	}

	/**
	 * Network abilities are registered, read-only, public to MCP and gated.
	 */
	public function test_network_abilities_registered_and_gated() {
		$this->require_multisite();

		$ids = [
			'list-sites',
			'discover-network-plugins',
			'discover-network-themes',
			'discover-network-settings',
			'list-network-users',
		];

		$plain_admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

		foreach ( $ids as $id ) {
			$ability = wp_get_ability( 'jazzsequence-mcp/' . $id );

			$this->assertNotNull( $ability, $id );

			$meta = $ability->get_meta();

			$this->assertTrue( $meta['mcp']['public'], $id );
			$this->assertTrue( $meta['annotations']['readonly'], $id );

			wp_set_current_user( $plain_admin );
			$this->assertWPError( $ability->execute( [] ), $id . ' should refuse a plain site admin.' );

			wp_set_current_user( $this->create_super_admin() );
			$this->assertNotWPError( $ability->execute( [] ), $id );
		}
	}

	/**
	 * Network discovery supports markdown like the other discovery abilities.
	 */
	public function test_network_discovery_supports_markdown() {
		$this->require_multisite();

		$result = ( new Network_Discovery() )->list_sites( [ 'format' => 'markdown' ] );

		$this->assertSame( 'markdown', $result['format'] );
		$this->assertStringContainsString( '# Network Sites', $result['content'] );
	}
}
