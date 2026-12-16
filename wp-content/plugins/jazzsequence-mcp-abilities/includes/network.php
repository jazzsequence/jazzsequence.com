<?php
/**
 * Multisite helpers.
 *
 * Gives the read-only abilities a way to look at other sites in the network and
 * gates network-level reads behind a dedicated capability instead of super admin.
 *
 * @package JazzSequence\MCP_Abilities
 */

declare( strict_types=1 );

namespace JazzSequence\MCP_Abilities;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability required to read network-level data or another site's data.
 *
 * Super admins hold every capability, so they pass automatically. The MCP user is
 * granted it by {@see grant_network_read_cap()}. It is never granted to a role, so
 * it does not leak to anyone else.
 *
 * @since 0.2.0
 */
const NETWORK_READ_CAP = 'jsmcp_read_network';

/**
 * Hook the multisite helpers.
 *
 * @since 0.2.0
 */
function register_network_hooks(): void {
	add_filter( 'user_has_cap', __NAMESPACE__ . '\\grant_network_read_cap', 10, 4 );
}

/**
 * Grant the network read capability to the MCP user.
 *
 * Read-only by construction: the capability only unlocks abilities that read.
 * Network writes (activating plugins, editing network settings, managing sites)
 * are deliberately not part of it.
 *
 * @since 0.2.0
 *
 * @param bool[]   $allcaps All capabilities of the user.
 * @param string[] $caps    Required primitive capabilities.
 * @param array    $args    Arguments of the capability check.
 * @param \WP_User $user    The user being checked.
 * @return bool[] Capabilities, with the network read capability added when it applies.
 */
function grant_network_read_cap( $allcaps, $caps, $args, $user ) {
	if ( ! is_multisite() || ! in_array( NETWORK_READ_CAP, (array) $caps, true ) ) {
		return $allcaps;
	}

	if ( ! $user instanceof \WP_User || Security\MCP_USER_LOGIN !== $user->user_login ) {
		return $allcaps;
	}

	/**
	 * Filter whether the MCP user may read network-level data.
	 *
	 * Return false to keep the MCP user to the site that serves the MCP endpoint.
	 *
	 * @since 0.2.0
	 *
	 * @param bool     $grant Whether to grant the capability. Default true.
	 * @param \WP_User $user  The MCP user.
	 */
	if ( apply_filters( 'jsmcp_grant_network_read', true, $user ) ) {
		$allcaps = (array) $allcaps;

		$allcaps[ NETWORK_READ_CAP ] = true;
	}

	return $allcaps;
}

/**
 * Abilities that accept a `site_id` and run against that site.
 *
 * Only abilities whose answer comes from the database belong here: switching sites
 * changes the tables and options that are read, but it does not load that site's
 * plugins or theme. Anything the running code registers (post types, taxonomies,
 * blocks, shortcodes, hooks, rewrite rules, custom fields) would describe the site
 * serving the request, not the one asked about, so those stay out. Every ability
 * here is read-only.
 *
 * @since 0.2.0
 *
 * @return string[] Ability IDs, without the category prefix.
 */
function get_site_scoped_abilities(): array {
	return [
		'discover-plugins',
		'discover-menus',
		'discover-options',
		'discover-capabilities',
		'discover-cron-jobs',
		'get-post',
		'query-posts',
		'get-term',
		'get-media',
		'get-option',
	];
}

/**
 * Read the requested site ID out of ability input.
 *
 * @since 0.2.0
 *
 * @param mixed $input Ability input.
 * @return int|null Site ID, or null when none was requested.
 */
function get_requested_site_id( $input ): ?int {
	if ( ! is_array( $input ) || ! isset( $input['site_id'] ) || '' === $input['site_id'] ) {
		return null;
	}

	return absint( $input['site_id'] );
}

/**
 * Whether the current user has at least one of the given capabilities.
 *
 * @since 0.2.0
 *
 * @param string|string[] $capabilities Capability, or alternatives where any one is enough.
 * @return bool True if the user has any of them.
 */
function current_user_can_any( $capabilities ): bool {
	foreach ( (array) $capabilities as $capability ) {
		if ( current_user_can( $capability ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Run a callback against another site, always restoring the current one.
 *
 * @since 0.2.0
 *
 * @param int      $site_id  Site (blog) ID.
 * @param callable $callback Callback to run on that site.
 * @return mixed|\WP_Error The callback's return value, or an error for an unknown site.
 */
function with_site( int $site_id, callable $callback ) {
	if ( ! is_multisite() ) {
		return new \WP_Error(
			'not_multisite',
			__( 'This is not a multisite installation, so there is no other site to target.', 'jazzsequence-mcp-abilities' )
		);
	}

	if ( ! get_site( $site_id ) ) {
		return new \WP_Error(
			'invalid_site',
			sprintf(
				/* translators: %d: Site ID */
				__( 'Site %d does not exist in this network. Use list-sites to see valid IDs.', 'jazzsequence-mcp-abilities' ),
				$site_id
			)
		);
	}

	// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.switch_to_blog_switch_to_blog -- Read-only introspection of a known site, always restored below.
	switch_to_blog( $site_id );

	try {
		return $callback();
	} finally {
		restore_current_blog();
	}
}

/**
 * Identify a site in an ability response.
 *
 * @since 0.2.0
 *
 * @param int $site_id Site (blog) ID.
 * @return array Site ID, name and URL.
 */
function get_site_context( int $site_id ): array {
	return [
		'id'   => $site_id,
		'name' => (string) get_blog_option( $site_id, 'blogname' ),
		'url'  => get_home_url( $site_id ),
	];
}

/**
 * Add `site_id` targeting to an ability if it is a site-scoped one.
 *
 * Returns the input schema, execute callback and permission callback to register.
 * For abilities not in {@see get_site_scoped_abilities()}, or on a single site, the
 * schema and callback come back as given and permission is the plain capability
 * check. When another site is requested, the caller needs both the ability's own
 * capability and {@see NETWORK_READ_CAP}.
 *
 * @since 0.2.0
 *
 * @param string          $ability_id   Ability ID, without the category prefix.
 * @param array           $input_schema The ability's input schema.
 * @param callable        $execute      The ability's execute callback.
 * @param string|string[] $capability   Capability needed on the current site; with several, any one is enough.
 * @return array{input_schema: array, execute_callback: callable, permission_callback: callable}
 */
function scope_ability( string $ability_id, array $input_schema, callable $execute, $capability ): array {
	$permission = static function () use ( $capability ) {
		return current_user_can_any( $capability );
	};

	if ( ! is_multisite() || ! in_array( $ability_id, get_site_scoped_abilities(), true ) ) {
		return [
			'input_schema'        => $input_schema,
			'execute_callback'    => $execute,
			'permission_callback' => $permission,
		];
	}

	$input_schema['type']                         = $input_schema['type'] ?? 'object';
	$input_schema['properties']                   = $input_schema['properties'] ?? [];
	$input_schema['properties']['site_id']        = [
		'type'        => 'integer',
		'description' => __( 'Optional. Site (blog) ID to read from instead of the site serving this endpoint. Use list-sites to find IDs. Reads the database for that site only; code registered at runtime by that site\'s own plugins and theme is not loaded.', 'jazzsequence-mcp-abilities' ),
	];

	return [
		'input_schema'        => $input_schema,
		'execute_callback'    => static function ( $args = [] ) use ( $execute ) {
			$args    = is_array( $args ) ? $args : [];
			$site_id = get_requested_site_id( $args );

			unset( $args['site_id'] );

			if ( null === $site_id || get_current_blog_id() === $site_id ) {
				return $execute( $args );
			}

			$result = with_site(
				$site_id,
				static function () use ( $execute, $args ) {
					return $execute( $args );
				}
			);

			if ( is_array( $result ) ) {
				$result['site'] = get_site_context( $site_id );
			}

			return $result;
		},
		'permission_callback' => static function ( $input = null ) use ( $capability ) {
			if ( ! current_user_can_any( $capability ) ) {
				return false;
			}

			$site_id = get_requested_site_id( $input );

			if ( null === $site_id || get_current_blog_id() === $site_id ) {
				return true;
			}

			return current_user_can( NETWORK_READ_CAP );
		},
	];
}
