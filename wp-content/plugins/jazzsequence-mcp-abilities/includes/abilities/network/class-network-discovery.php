<?php
/**
 * Network Discovery.
 *
 * Read-only introspection of a multisite network: its sites, the plugins and
 * themes installed across it, network-wide settings, and users with the sites
 * they belong to.
 *
 * @package JazzSequence\MCP_Abilities
 */

declare( strict_types=1 );

namespace JazzSequence\MCP_Abilities\Abilities\Network;

use function JazzSequence\MCP_Abilities\format_discovery_response;
use function JazzSequence\MCP_Abilities\with_site;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Network Discovery class.
 *
 * @since 0.2.0
 */
class Network_Discovery {

	/**
	 * Most sites or users returned in one page.
	 *
	 * @var int
	 */
	private const MAX_PAGE_SIZE = 200;

	/**
	 * Network-wide options reported by discover_network_settings().
	 *
	 * Allowlisted rather than dumped: sitemeta also holds salts, license keys and
	 * plugin secrets. `active_sitewide_plugins` and `site_admins` are reported on
	 * their own.
	 *
	 * @var string[]
	 */
	private const NETWORK_OPTIONS = [
		'site_name',
		'registration',
		'registrationnotification',
		'add_new_users',
		'menu_items',
		'upload_space_check_disabled',
		'blog_upload_space',
		'upload_filetypes',
		'fileupload_maxk',
		'illegal_names',
		'limited_email_domains',
		'banned_email_domains',
		'WPLANG',
		'global_terms_enabled',
		'ms_files_rewriting',
		'first_post',
		'first_page',
		'first_comment',
		'first_comment_author',
		'welcome_email',
		'welcome_user_email',
		'initial_db_version',
	];

	/**
	 * Multisite constants reported by discover_network_settings().
	 *
	 * @var string[]
	 */
	private const NETWORK_CONSTANTS = [
		'MULTISITE',
		'SUBDOMAIN_INSTALL',
		'DOMAIN_CURRENT_SITE',
		'PATH_CURRENT_SITE',
		'SITE_ID_CURRENT_SITE',
		'BLOG_ID_CURRENT_SITE',
		'SUNRISE',
		'COOKIE_DOMAIN',
		'NOBLOGREDIRECT',
		'WP_ALLOW_MULTISITE',
		'DISALLOW_FILE_MODS',
	];

	/**
	 * List the sites in the network.
	 *
	 * @since 0.2.0
	 *
	 * @param array $args Arguments: number, paged, format.
	 * @return array Discovery results.
	 */
	public function list_sites( array $args = [] ): array {
		$number = $this->page_size( $args );
		$paged  = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$format = (string) ( $args['format'] ?? 'json' );

		$network_id = get_current_network_id();

		$total = (int) get_sites(
			[
				'network_id' => $network_id,
				'number'     => 0,
				'count'      => true,
			]
		);

		$sites = get_sites(
			[
				'network_id' => $network_id,
				'number'     => $number,
				'offset'     => ( $paged - 1 ) * $number,
				'orderby'    => 'id',
				'order'      => 'ASC',
			]
		);

		$data = [
			'total'    => $total,
			'page'     => $paged,
			'per_page' => $number,
			'sites'    => array_map( [ $this, 'describe_site' ], $sites ),
		];

		return format_discovery_response( $data, $format, 'Network Sites' );
	}

	/**
	 * Discover plugins across the network.
	 *
	 * Covers network-activated plugins, plugins active on individual sites (and
	 * which ones), installed plugins that are active nowhere, mu-plugins and drop-ins.
	 *
	 * @since 0.2.0
	 *
	 * @param array $args Arguments: format.
	 * @return array Discovery results.
	 */
	public function discover_network_plugins( array $args = [] ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$format      = (string) ( $args['format'] ?? 'json' );
		$installed   = get_plugins();
		$network     = array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) );
		$per_site    = $this->get_active_plugins_by_site();
		$site_active = [];

		foreach ( $per_site as $site_id => $plugin_files ) {
			foreach ( $plugin_files as $plugin_file ) {
				$site_active[ $plugin_file ][] = $site_id;
			}
		}

		$data = [
			'network_activated' => [],
			'site_activated'    => [],
			'inactive'          => [],
			'missing'           => [],
			'mu_plugins'        => [],
			'drop_ins'          => [],
		];

		foreach ( $network as $plugin_file ) {
			if ( isset( $installed[ $plugin_file ] ) ) {
				$data['network_activated'][ $plugin_file ] = $this->summarize_plugin( $installed[ $plugin_file ] );
			} else {
				$data['missing'][] = $plugin_file;
			}
		}

		foreach ( $site_active as $plugin_file => $site_ids ) {
			if ( in_array( $plugin_file, $network, true ) ) {
				continue;
			}

			if ( ! isset( $installed[ $plugin_file ] ) ) {
				$data['missing'][] = $plugin_file;
				continue;
			}

			$data['site_activated'][ $plugin_file ] = $this->summarize_plugin( $installed[ $plugin_file ] ) + [
				'active_on_sites' => $site_ids,
			];
		}

		foreach ( $installed as $plugin_file => $plugin_data ) {
			if ( in_array( $plugin_file, $network, true ) || isset( $site_active[ $plugin_file ] ) ) {
				continue;
			}

			$data['inactive'][ $plugin_file ] = $this->summarize_plugin( $plugin_data );
		}

		foreach ( get_mu_plugins() as $plugin_file => $plugin_data ) {
			$data['mu_plugins'][ $plugin_file ] = $this->summarize_plugin( $plugin_data );
		}

		foreach ( get_dropins() as $plugin_file => $plugin_data ) {
			$data['drop_ins'][ $plugin_file ] = $this->summarize_plugin( $plugin_data );
		}

		$data['missing'] = array_values( array_unique( $data['missing'] ) );

		return format_discovery_response( $data, $format, 'Network Plugins' );
	}

	/**
	 * Discover themes across the network.
	 *
	 * @since 0.2.0
	 *
	 * @param array $args Arguments: format.
	 * @return array Discovery results.
	 */
	public function discover_network_themes( array $args = [] ): array {
		$format  = (string) ( $args['format'] ?? 'json' );
		$active  = [];
		$parents = [];

		foreach ( $this->get_site_ids() as $site_id ) {
			$stylesheet = (string) get_blog_option( $site_id, 'stylesheet' );
			$template   = (string) get_blog_option( $site_id, 'template' );

			$active[ $stylesheet ][] = $site_id;

			if ( $template && $template !== $stylesheet ) {
				$parents[ $template ][] = $site_id;
			}
		}

		$data = [];

		foreach ( wp_get_themes( [ 'errors' => null ] ) as $stylesheet => $theme ) {
			$error = $theme->errors();

			$data[ $stylesheet ] = [
				'name'            => $theme->get( 'Name' ),
				'version'         => $theme->get( 'Version' ),
				'template'        => $theme->get_template(),
				'parent'          => $theme->parent() ? $theme->parent()->get( 'Name' ) : null,
				'network_enabled' => (bool) $theme->is_allowed( 'network' ),
				'active_on_sites' => $active[ $stylesheet ] ?? [],
				'parent_of_active_on_sites' => $parents[ $stylesheet ] ?? [],
				'error'           => is_wp_error( $error ) ? $error->get_error_message() : null,
			];
		}

		return format_discovery_response( $data, $format, 'Network Themes' );
	}

	/**
	 * Discover network-wide settings and configuration.
	 *
	 * @since 0.2.0
	 *
	 * @param array $args Arguments: format.
	 * @return array Discovery results.
	 */
	public function discover_network_settings( array $args = [] ): array {
		global $wp_version;

		$format  = (string) ( $args['format'] ?? 'json' );
		$network = get_network();
		$missing = new \stdClass();

		$options = [];

		/**
		 * Filter which network options discover-network-settings reports.
		 *
		 * @since 0.2.0
		 *
		 * @param string[] $option_names Network option names.
		 */
		foreach ( apply_filters( 'jsmcp_network_option_names', self::NETWORK_OPTIONS ) as $option_name ) {
			$value = get_site_option( $option_name, $missing );

			if ( $value !== $missing ) {
				$options[ $option_name ] = $value;
			}
		}

		$constants = [];

		foreach ( self::NETWORK_CONSTANTS as $constant ) {
			if ( defined( $constant ) ) {
				$constants[ $constant ] = constant( $constant );
			}
		}

		$data = [
			'network'      => [
				'id'                => (int) $network->id,
				'domain'            => $network->domain,
				'path'              => $network->path,
				'name'              => $network->site_name,
				'main_site_id'      => get_main_site_id(),
				'subdomain_install' => is_subdomain_install(),
				'site_count'        => get_blog_count(),
				'user_count'        => get_user_count(),
				'network_count'     => (int) get_networks( [ 'count' => true ] ),
				'wp_version'        => $wp_version,
			],
			'options'      => $options,
			'constants'    => $constants,
			'super_admins' => $this->get_super_admins(),
		];

		return format_discovery_response( $data, $format, 'Network Settings' );
	}

	/**
	 * List users across the network with the sites and roles they have.
	 *
	 * Email addresses are left out on purpose.
	 *
	 * @since 0.2.0
	 *
	 * @param array $args Arguments: search, site_id, super_admins_only, number, paged, format.
	 * @return array Discovery results.
	 */
	public function list_network_users( array $args = [] ): array {
		global $wpdb;

		$number = $this->page_size( $args );
		$paged  = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$format = (string) ( $args['format'] ?? 'json' );

		$query_args = [
			'blog_id'      => 0,
			'number'       => $number,
			'paged'        => $paged,
			'orderby'      => 'ID',
			'order'        => 'ASC',
			'count_total'  => true,
		];

		if ( ! empty( $args['search'] ) ) {
			$query_args['search']         = '*' . sanitize_text_field( (string) $args['search'] ) . '*';
			$query_args['search_columns'] = [ 'user_login', 'user_nicename', 'display_name' ];
		}

		if ( ! empty( $args['site_id'] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Membership of a site is stored as user meta; there is no other way to ask for it.
			$query_args['meta_query'] = [
				[
					'key'     => $wpdb->get_blog_prefix( absint( $args['site_id'] ) ) . 'capabilities',
					'compare' => 'EXISTS',
				],
			];
		}

		if ( ! empty( $args['super_admins_only'] ) ) {
			$query_args['login__in'] = $this->get_super_admins_logins() ?: [ '' ];
		}

		$query = new \WP_User_Query( $query_args );
		$users = [];

		foreach ( $query->get_results() as $user ) {
			$users[] = $this->describe_user( $user );
		}

		$data = [
			'total'    => (int) $query->get_total(),
			'page'     => $paged,
			'per_page' => $number,
			'users'    => $users,
		];

		return format_discovery_response( $data, $format, 'Network Users' );
	}

	/**
	 * Describe one site.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_Site $site Site object.
	 * @return array Site details.
	 */
	private function describe_site( \WP_Site $site ): array {
		$site_id = (int) $site->blog_id;

		$details = with_site(
			$site_id,
			static function () {
				$stylesheet = (string) get_option( 'stylesheet' );
				$counts     = wp_count_posts( 'post' );
				$pages      = wp_count_posts( 'page' );

				return [
					'name'           => (string) get_option( 'blogname' ),
					'url'            => get_option( 'home' ),
					'siteurl'        => get_option( 'siteurl' ),
					'language'       => get_option( 'WPLANG' ) ?: get_locale(),
					'theme'          => [
						'stylesheet' => $stylesheet,
						'template'   => (string) get_option( 'template' ),
						'name'       => wp_get_theme( $stylesheet )->get( 'Name' ),
					],
					'active_plugins' => array_values( (array) get_option( 'active_plugins', [] ) ),
					'published'      => [
						'post' => (int) ( $counts->publish ?? 0 ),
						'page' => (int) ( $pages->publish ?? 0 ),
					],
				];
			}
		);

		return [
			'id'           => $site_id,
			'network_id'   => (int) $site->network_id,
			'domain'       => $site->domain,
			'path'         => $site->path,
			'is_main_site' => is_main_site( $site_id ),
			'registered'   => $site->registered,
			'last_updated' => $site->last_updated,
			'public'       => (bool) $site->public,
			'archived'     => (bool) $site->archived,
			'spam'         => (bool) $site->spam,
			'deleted'      => (bool) $site->deleted,
			'mature'       => (bool) $site->mature,
		] + ( is_array( $details ) ? $details : [] );
	}

	/**
	 * Describe one user and every site they belong to.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_User $user User object.
	 * @return array User details.
	 */
	private function describe_user( \WP_User $user ): array {
		$sites = [];

		foreach ( array_keys( get_blogs_of_user( $user->ID, true ) ) as $site_id ) {
			$roles = with_site(
				(int) $site_id,
				static function () use ( $user ) {
					return array_values( ( new \WP_User( $user->ID ) )->roles );
				}
			);

			$sites[] = [
				'id'    => (int) $site_id,
				'url'   => get_home_url( (int) $site_id ),
				'roles' => is_array( $roles ) ? $roles : [],
			];
		}

		return [
			'id'             => (int) $user->ID,
			'login'          => $user->user_login,
			'display_name'   => $user->display_name,
			'registered'     => $user->user_registered,
			'is_super_admin' => is_super_admin( $user->ID ),
			'spam'           => (bool) $user->spam,
			'deleted'        => (bool) $user->deleted,
			'sites'          => $sites,
		];
	}

	/**
	 * Summarize a plugin's header data.
	 *
	 * @since 0.2.0
	 *
	 * @param array $plugin_data Data from get_plugins(), get_mu_plugins() or get_dropins().
	 * @return array Name, version, description, author and URI.
	 */
	private function summarize_plugin( array $plugin_data ): array {
		return [
			'name'             => (string) ( $plugin_data['Name'] ?? '' ),
			'version'          => (string) ( $plugin_data['Version'] ?? '' ),
			'description'      => wp_strip_all_tags( (string) ( $plugin_data['Description'] ?? '' ) ),
			'author'           => wp_strip_all_tags( (string) ( $plugin_data['Author'] ?? '' ) ),
			'plugin_uri'       => (string) ( $plugin_data['PluginURI'] ?? '' ),
			'requires_network' => ! empty( $plugin_data['Network'] ),
		];
	}

	/**
	 * Get the active plugin files of every site, keyed by site ID.
	 *
	 * @since 0.2.0
	 *
	 * @return array<int, string[]> Active plugin files per site.
	 */
	private function get_active_plugins_by_site(): array {
		$by_site = [];

		foreach ( $this->get_site_ids() as $site_id ) {
			$by_site[ $site_id ] = array_values( (array) get_blog_option( $site_id, 'active_plugins', [] ) );
		}

		return $by_site;
	}

	/**
	 * Get the IDs of every site in the current network.
	 *
	 * @since 0.2.0
	 *
	 * @return int[] Site IDs.
	 */
	private function get_site_ids(): array {
		return array_map(
			'intval',
			get_sites(
				[
					'network_id' => get_current_network_id(),
					'number'     => 0,
					'fields'     => 'ids',
				]
			)
		);
	}

	/**
	 * Get super admin logins.
	 *
	 * @since 0.2.0
	 *
	 * @return string[] Logins.
	 */
	private function get_super_admins_logins(): array {
		return array_values( array_map( 'strval', get_super_admins() ) );
	}

	/**
	 * Describe the super admins, without email addresses.
	 *
	 * @since 0.2.0
	 *
	 * @return array[] Super admins.
	 */
	private function get_super_admins(): array {
		$admins = [];

		foreach ( $this->get_super_admins_logins() as $login ) {
			$user = get_user_by( 'login', $login );

			$admins[] = [
				'id'           => $user ? (int) $user->ID : null,
				'login'        => $login,
				'display_name' => $user ? $user->display_name : null,
			];
		}

		return $admins;
	}

	/**
	 * Resolve the requested page size.
	 *
	 * @since 0.2.0
	 *
	 * @param array $args Ability arguments.
	 * @return int Page size, between 1 and the maximum.
	 */
	private function page_size( array $args ): int {
		return min( self::MAX_PAGE_SIZE, max( 1, (int) ( $args['number'] ?? 50 ) ) );
	}
}
