<?php
/**
 * Bootstrap file for JazzSequence MCP Abilities plugin.
 *
 * Handles plugin initialization, ability registration, and feature loading.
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
 * Bootstrap the plugin.
 *
 * @since 0.1.0
 */
function bootstrap(): void {
	// Load required files.
	require_once JSMCP_PLUGIN_DIR . 'includes/class-security.php';
	require_once JSMCP_PLUGIN_DIR . 'includes/class-audit-log.php';
	require_once JSMCP_PLUGIN_DIR . 'includes/helpers.php';
	require_once JSMCP_PLUGIN_DIR . 'includes/network.php';

	// Register ability category on the correct hook.
	add_action( 'wp_abilities_api_categories_init', __NAMESPACE__ . '\\register_ability_category' );

	// Register all abilities on the correct hook.
	add_action( 'wp_abilities_api_init', __NAMESPACE__ . '\\register_abilities' );

	// Initialize security features.
	Security\init();

	// Initialize audit logging.
	Audit_Log\init();

	// Let the MCP user read network-level data on multisite.
	register_network_hooks();

	// Flag the allowlisted core abilities as MCP-public before they register.
	expose_core_abilities();

	// Register MCP integration filter to expose ALL abilities.
	register_mcp_integration();
}

/**
 * Register the plugin's ability category.
 *
 * @since 0.1.0
 */
function register_ability_category(): void {
	if ( ! function_exists( 'wp_register_ability_category' ) ) {
		return;
	}

	// Idempotent: skip if category is already registered (e.g. during test resets).
	if ( function_exists( 'wp_get_ability_categories' ) ) {
		$registered = wp_get_ability_categories();
		if ( isset( $registered[ JSMCP_ABILITY_CATEGORY ] ) ) {
			return;
		}
	}

	wp_register_ability_category(
		JSMCP_ABILITY_CATEGORY,
		[
			'label'       => __( 'JazzSequence MCP', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Comprehensive site management abilities for AI-powered WordPress administration via MCP.', 'jazzsequence-mcp-abilities' ),
		]
	);
}

/**
 * Register all plugin abilities.
 *
 * @since 0.1.0
 */
function register_abilities(): void {
	// Discovery Abilities (Read-Only Introspection).
	register_discovery_abilities();

	// Content Management Abilities (CRUD).
	register_content_abilities();

	// Media Management Abilities.
	register_media_abilities();

	// Taxonomy Management Abilities.
	register_taxonomy_abilities();

	// User Management Abilities.
	register_user_abilities();

	// System Management Abilities.
	register_system_abilities();

	// Configuration Management Abilities.
	register_configuration_abilities();

	// Network Discovery Abilities (multisite only).
	register_network_abilities();
}

/**
 * Register discovery abilities.
 *
 * @since 0.1.0
 */
function register_discovery_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	$discovery_abilities = [
		'discover-post-types'     => [
			'label'       => __( 'Discover Post Types', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get detailed information about all registered post types, their capabilities, supports, labels, and registered meta.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'read',
		],
		'discover-taxonomies'     => [
			'label'       => __( 'Discover Taxonomies', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get detailed information about all taxonomies, their terms, hierarchies, and relationships.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'read',
		],
		'discover-plugins'        => [
			'label'       => __( 'Discover Plugins', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'List the plugins running on a site with versions and descriptions: site-activated, network-activated (flagged network_active), mu-plugins and drop-ins. Each entry has a source.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'activate_plugins',
		],
		'discover-theme-structure' => [
			'label'       => __( 'Discover Theme Structure', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get information about active theme, parent/child relationships, templates, widget areas, and theme features.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'edit_theme_options',
		],
		'discover-custom-fields'  => [
			'label'       => __( 'Discover Custom Fields', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'List all registered custom fields, meta boxes, and field groups from CMB2, ACF, and other frameworks.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'edit_posts',
		],
		'discover-menus'          => [
			'label'       => __( 'Discover Menus', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get all registered menu locations, menus, and complete menu structures with items.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'edit_theme_options',
		],
		'discover-shortcodes'     => [
			'label'       => __( 'Discover Shortcodes', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'List all registered shortcodes and their signatures.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'edit_posts',
		],
		'discover-blocks'         => [
			'label'       => __( 'Discover Blocks', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'List all registered blocks, block patterns, and block templates.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'edit_posts',
		],
		'discover-hooks'          => [
			'label'       => __( 'Discover Hooks', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get information about registered action and filter hooks with attached callbacks.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
		],
		'discover-options'        => [
			'label'       => __( 'Discover Options', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'List site options, theme mods, and customizer settings.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
		],
		'discover-rewrite-rules'  => [
			'label'       => __( 'Discover Rewrite Rules', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get permalink structure and custom rewrite rules.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
		],
		'discover-capabilities'   => [
			'label'       => __( 'Discover Capabilities', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'List all user roles and their capabilities.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'list_users',
		],
		'discover-cron-jobs'      => [
			'label'       => __( 'Discover Cron Jobs', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'List scheduled tasks (cron jobs) with their schedules and frequencies.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
		],
	];

	foreach ( $discovery_abilities as $ability_id => $config ) {
		$ability_name = JSMCP_ABILITY_CATEGORY . '/' . $ability_id;

		if ( is_multisite() ) {
			$config['description'] .= in_array( $ability_id, get_site_scoped_abilities(), true )
				? ' ' . __( 'Pass site_id to read another site in the network.', 'jazzsequence-mcp-abilities' )
				: ' ' . __( 'Reflects the code loaded on the site serving this endpoint; other sites in the network may register different ones. Use the network discovery abilities to see what is active elsewhere.', 'jazzsequence-mcp-abilities' );
		}

		$capability = $config['capability'];

		/*
		 * On multisite, activate_plugins maps to the network capability
		 * manage_network_plugins unless Network Settings enables the Plugins menu for
		 * site admins, so the AI Manager role is refused even on its own site.
		 * Reading the plugin list is network-level information there, so the network
		 * read capability is accepted as well.
		 */
		if ( 'discover-plugins' === $ability_id && is_multisite() ) {
			$capability = [ $capability, NETWORK_READ_CAP ];
		}

		$scoped = scope_ability(
			$ability_id,
			[
				'type'       => 'object',
				'properties' => [
					'format' => [
						'type'        => 'string',
						'enum'        => [ 'json', 'markdown' ],
						'default'     => 'json',
						'description' => __( 'Output format for the discovery results.', 'jazzsequence-mcp-abilities' ),
					],
				],
			],
			function ( $args ) use ( $ability_id ) {
				return execute_discovery_ability( $ability_id, $args );
			},
			$capability
		);

		wp_register_ability(
			$ability_name,
			[
				'label'               => $config['label'],
				'description'         => $config['description'],
				'category'            => JSMCP_ABILITY_CATEGORY,
				'input_schema'        => $scoped['input_schema'],
				'execute_callback'    => $scoped['execute_callback'],
				'permission_callback' => $scoped['permission_callback'],
				'meta'                => [
					'show_in_rest' => true,
					'mcp'          => [
						'public' => true,
						'type'   => 'tool',
					],
				],
			]
		);
	}
}

/**
 * Register content management abilities.
 *
 * @since 0.1.0
 */
function register_content_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	require_once JSMCP_PLUGIN_DIR . 'includes/abilities/content/class-content-manager.php';

	$content_abilities = [
		'create-post'  => [
			'label'       => __( 'Create Post', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Create a new post of any post type.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'edit_posts',
			'method'      => 'create_post',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'post_title'   => [
						'type'        => 'string',
						'description' => __( 'Post title.', 'jazzsequence-mcp-abilities' ),
					],
					'post_content' => [
						'type'        => 'string',
						'description' => __( 'Post content (HTML or block markup).', 'jazzsequence-mcp-abilities' ),
					],
					'post_excerpt' => [
						'type'        => 'string',
						'description' => __( 'Post excerpt.', 'jazzsequence-mcp-abilities' ),
					],
					'post_status'  => [
						'type'        => 'string',
						'description' => __( 'Post status: draft, publish, pending, private.', 'jazzsequence-mcp-abilities' ),
					],
					'post_type'    => [
						'type'        => 'string',
						'description' => __( 'Post type slug (default: post).', 'jazzsequence-mcp-abilities' ),
					],
					'meta_input'   => [
						'type'        => 'object',
						'description' => __( 'Post meta key/value pairs to set on creation.', 'jazzsequence-mcp-abilities' ),
					],
					'tax_input'    => [
						'type'        => 'object',
						'description' => __( 'Taxonomy term assignments (e.g. {"post_tag": ["slug1", "slug2"]}).', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'post_title' ],
			],
		],
		'update-post'  => [
			'label'       => __( 'Update Post', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Update an existing post.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'edit_posts',
			'method'      => 'update_post',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'ID'           => [
						'type'        => 'integer',
						'description' => __( 'Post ID to update.', 'jazzsequence-mcp-abilities' ),
					],
					'post_title'   => [
						'type'        => 'string',
						'description' => __( 'New post title.', 'jazzsequence-mcp-abilities' ),
					],
					'post_content' => [
						'type'        => 'string',
						'description' => __( 'New post content.', 'jazzsequence-mcp-abilities' ),
					],
					'post_excerpt' => [
						'type'        => 'string',
						'description' => __( 'New post excerpt.', 'jazzsequence-mcp-abilities' ),
					],
					'post_status'  => [
						'type'        => 'string',
						'description' => __( 'New post status.', 'jazzsequence-mcp-abilities' ),
					],
					'meta_input'   => [
						'type'        => 'object',
						'description' => __( 'Post meta key/value pairs to update.', 'jazzsequence-mcp-abilities' ),
					],
					'tax_input'    => [
						'type'        => 'object',
						'description' => __( 'Taxonomy term assignments to update.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'ID' ],
			],
		],
		'delete-post'  => [
			'label'       => __( 'Delete Post', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Delete a post.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'delete_posts',
			'method'      => 'delete_post',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'ID'           => [
						'type'        => 'integer',
						'description' => __( 'Post ID to delete.', 'jazzsequence-mcp-abilities' ),
					],
					'force_delete' => [
						'type'        => 'boolean',
						'description' => __( 'Whether to bypass trash and permanently delete (default: false).', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'ID' ],
			],
		],
		'get-post'     => [
			'label'       => __( 'Get Post', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get a post by ID.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'read',
			'method'      => 'get_post',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'ID' => [
						'type'        => 'integer',
						'description' => __( 'Post ID to retrieve.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'ID' ],
			],
		],
		'query-posts'  => [
			'label'       => __( 'Query Posts', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Query posts with custom arguments.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'read',
			'method'      => 'query_posts',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'post_type'      => [
						'type'        => 'string',
						'description' => __( 'Post type slug (default: post).', 'jazzsequence-mcp-abilities' ),
					],
					'posts_per_page' => [
						'type'        => 'integer',
						'description' => __( 'Number of posts per page (default: 10).', 'jazzsequence-mcp-abilities' ),
					],
					'paged'          => [
						'type'        => 'integer',
						'description' => __( 'Page number (default: 1).', 'jazzsequence-mcp-abilities' ),
					],
					'post_status'    => [
						'type'        => 'string',
						'description' => __( 'Post status filter (default: publish).', 'jazzsequence-mcp-abilities' ),
					],
					'orderby'        => [
						'type'        => 'string',
						'description' => __( 'Field to order by (date, title, menu_order, etc.).', 'jazzsequence-mcp-abilities' ),
					],
					'order'          => [
						'type'        => 'string',
						'description' => __( 'Sort order: ASC or DESC.', 'jazzsequence-mcp-abilities' ),
					],
					's'              => [
						'type'        => 'string',
						'description' => __( 'Search keyword.', 'jazzsequence-mcp-abilities' ),
					],
					'tax_query'      => [
						'type'        => 'array',
						'description' => __( 'Taxonomy query arguments (WP_Query tax_query format).', 'jazzsequence-mcp-abilities' ),
					],
					'meta_query'     => [
						'type'        => 'array',
						'description' => __( 'Meta query arguments (WP_Query meta_query format).', 'jazzsequence-mcp-abilities' ),
					],
				],
			],
		],
	];

	$manager = new Abilities\Content\Content_Manager();

	foreach ( $content_abilities as $ability_id => $config ) {
		$scoped = scope_ability( $ability_id, $config['input_schema'], [ $manager, $config['method'] ], $config['capability'] );

		wp_register_ability(
			JSMCP_ABILITY_CATEGORY . '/' . $ability_id,
			[
				'label'               => $config['label'],
				'description'         => $config['description'],
				'category'            => JSMCP_ABILITY_CATEGORY,
				'input_schema'        => $scoped['input_schema'],
				'execute_callback'    => $scoped['execute_callback'],
				'permission_callback' => $scoped['permission_callback'],
				'meta'                => [
					'show_in_rest' => true,
					'mcp'          => [
						'public' => true,
						'type'   => 'tool',
					],
				],
			]
		);
	}
}

/**
 * Register media management abilities.
 *
 * @since 0.1.0
 */
function register_media_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	require_once JSMCP_PLUGIN_DIR . 'includes/abilities/media/class-media-manager.php';

	$media_abilities = [
		'upload-media-url'    => [
			'label'       => __( 'Upload Media from URL', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Upload media from a URL.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'upload_files',
			'method'      => 'upload_from_url',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'url'         => [
						'type'        => 'string',
						'description' => __( 'URL of the media file to upload.', 'jazzsequence-mcp-abilities' ),
					],
					'title'       => [
						'type'        => 'string',
						'description' => __( 'Attachment title.', 'jazzsequence-mcp-abilities' ),
					],
					'alt'         => [
						'type'        => 'string',
						'description' => __( 'Image alt text.', 'jazzsequence-mcp-abilities' ),
					],
					'description' => [
						'type'        => 'string',
						'description' => __( 'Attachment description.', 'jazzsequence-mcp-abilities' ),
					],
					'filename'    => [
						'type'        => 'string',
						'description' => __( 'Override filename (defaults to basename of URL).', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'url' ],
			],
		],
		'upload-media-base64' => [
			'label'       => __( 'Upload Media from Base64', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Upload media from base64 encoded data.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'upload_files',
			'method'      => 'upload_from_base64',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'data'     => [
						'type'        => 'string',
						'description' => __( 'Base64-encoded file contents.', 'jazzsequence-mcp-abilities' ),
					],
					'filename' => [
						'type'        => 'string',
						'description' => __( 'Filename including extension.', 'jazzsequence-mcp-abilities' ),
					],
					'title'    => [
						'type'        => 'string',
						'description' => __( 'Attachment title.', 'jazzsequence-mcp-abilities' ),
					],
					'alt'      => [
						'type'        => 'string',
						'description' => __( 'Image alt text.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'data', 'filename' ],
			],
		],
		'update-media'        => [
			'label'       => __( 'Update Media', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Update media attachment metadata.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'upload_files',
			'method'      => 'update_attachment',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'ID'          => [
						'type'        => 'integer',
						'description' => __( 'Attachment ID to update.', 'jazzsequence-mcp-abilities' ),
					],
					'title'       => [
						'type'        => 'string',
						'description' => __( 'New attachment title.', 'jazzsequence-mcp-abilities' ),
					],
					'caption'     => [
						'type'        => 'string',
						'description' => __( 'New attachment caption.', 'jazzsequence-mcp-abilities' ),
					],
					'description' => [
						'type'        => 'string',
						'description' => __( 'New attachment description.', 'jazzsequence-mcp-abilities' ),
					],
					'alt'         => [
						'type'        => 'string',
						'description' => __( 'New image alt text.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'ID' ],
			],
		],
		'delete-media'        => [
			'label'       => __( 'Delete Media', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Delete a media attachment.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'delete_files',
			'method'      => 'delete_attachment',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'ID'           => [
						'type'        => 'integer',
						'description' => __( 'Attachment ID to delete.', 'jazzsequence-mcp-abilities' ),
					],
					'force_delete' => [
						'type'        => 'boolean',
						'description' => __( 'Whether to skip trash and permanently delete (default: false).', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'ID' ],
			],
		],
		'get-media'           => [
			'label'       => __( 'Get Media', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get media attachment by ID.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'read',
			'method'      => 'get_attachment',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'ID' => [
						'type'        => 'integer',
						'description' => __( 'Attachment ID to retrieve.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'ID' ],
			],
		],
	];

	$manager = new Abilities\Media\Media_Manager();

	foreach ( $media_abilities as $ability_id => $config ) {
		$scoped = scope_ability( $ability_id, $config['input_schema'], [ $manager, $config['method'] ], $config['capability'] );

		wp_register_ability(
			JSMCP_ABILITY_CATEGORY . '/' . $ability_id,
			[
				'label'               => $config['label'],
				'description'         => $config['description'],
				'category'            => JSMCP_ABILITY_CATEGORY,
				'input_schema'        => $scoped['input_schema'],
				'execute_callback'    => $scoped['execute_callback'],
				'permission_callback' => $scoped['permission_callback'],
				'meta'                => [
					'show_in_rest' => true,
					'mcp'          => [
						'public' => true,
						'type'   => 'tool',
					],
				],
			]
		);
	}
}

/**
 * Register taxonomy management abilities.
 *
 * @since 0.1.0
 */
function register_taxonomy_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	require_once JSMCP_PLUGIN_DIR . 'includes/abilities/taxonomy/class-taxonomy-manager.php';

	$taxonomy_abilities = [
		'create-term' => [
			'label'       => __( 'Create Term', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Create a new taxonomy term.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_categories',
			'method'      => 'create_term',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'name'        => [
						'type'        => 'string',
						'description' => __( 'Term name.', 'jazzsequence-mcp-abilities' ),
					],
					'taxonomy'    => [
						'type'        => 'string',
						'description' => __( 'Taxonomy slug (e.g. category, post_tag).', 'jazzsequence-mcp-abilities' ),
					],
					'description' => [
						'type'        => 'string',
						'description' => __( 'Term description.', 'jazzsequence-mcp-abilities' ),
					],
					'slug'        => [
						'type'        => 'string',
						'description' => __( 'Term slug (auto-generated from name if omitted).', 'jazzsequence-mcp-abilities' ),
					],
					'parent'      => [
						'type'        => 'integer',
						'description' => __( 'Parent term ID (for hierarchical taxonomies).', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'name', 'taxonomy' ],
			],
		],
		'update-term' => [
			'label'       => __( 'Update Term', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Update an existing term.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_categories',
			'method'      => 'update_term',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'term_id'     => [
						'type'        => 'integer',
						'description' => __( 'Term ID to update.', 'jazzsequence-mcp-abilities' ),
					],
					'taxonomy'    => [
						'type'        => 'string',
						'description' => __( 'Taxonomy the term belongs to.', 'jazzsequence-mcp-abilities' ),
					],
					'name'        => [
						'type'        => 'string',
						'description' => __( 'New term name.', 'jazzsequence-mcp-abilities' ),
					],
					'slug'        => [
						'type'        => 'string',
						'description' => __( 'New term slug.', 'jazzsequence-mcp-abilities' ),
					],
					'description' => [
						'type'        => 'string',
						'description' => __( 'New term description.', 'jazzsequence-mcp-abilities' ),
					],
					'parent'      => [
						'type'        => 'integer',
						'description' => __( 'New parent term ID.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'term_id', 'taxonomy' ],
			],
		],
		'delete-term' => [
			'label'       => __( 'Delete Term', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Delete a taxonomy term.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_categories',
			'method'      => 'delete_term',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'term_id'  => [
						'type'        => 'integer',
						'description' => __( 'Term ID to delete.', 'jazzsequence-mcp-abilities' ),
					],
					'taxonomy' => [
						'type'        => 'string',
						'description' => __( 'Taxonomy the term belongs to.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'term_id', 'taxonomy' ],
			],
		],
		'get-term'    => [
			'label'       => __( 'Get Term', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get a term by ID.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'read',
			'method'      => 'get_term',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'term_id'  => [
						'type'        => 'integer',
						'description' => __( 'Term ID to retrieve.', 'jazzsequence-mcp-abilities' ),
					],
					'taxonomy' => [
						'type'        => 'string',
						'description' => __( 'Taxonomy the term belongs to.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'term_id', 'taxonomy' ],
			],
		],
	];

	$manager = new Abilities\Taxonomy\Taxonomy_Manager();

	foreach ( $taxonomy_abilities as $ability_id => $config ) {
		$scoped = scope_ability( $ability_id, $config['input_schema'], [ $manager, $config['method'] ], $config['capability'] );

		wp_register_ability(
			JSMCP_ABILITY_CATEGORY . '/' . $ability_id,
			[
				'label'               => $config['label'],
				'description'         => $config['description'],
				'category'            => JSMCP_ABILITY_CATEGORY,
				'input_schema'        => $scoped['input_schema'],
				'execute_callback'    => $scoped['execute_callback'],
				'permission_callback' => $scoped['permission_callback'],
				'meta'                => [
					'show_in_rest' => true,
					'mcp'          => [
						'public' => true,
						'type'   => 'tool',
					],
				],
			]
		);
	}
}

/**
 * Register user management abilities.
 *
 * @since 0.1.0
 */
function register_user_abilities(): void {
	/*
	 * User management intentionally limited.
	 * AI should not create, modify, or delete users.
	 */
}

/**
 * Register system management abilities.
 *
 * @since 0.1.0
 */
function register_system_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	require_once JSMCP_PLUGIN_DIR . 'includes/abilities/system/class-system-manager.php';

	$system_abilities = [
		'clear-cache'     => [
			'label'       => __( 'Clear Cache', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Clear various WordPress caches.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
			'method'      => 'clear_cache',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'types' => [
						'type'        => 'array',
						'description' => __( 'Cache types to clear: object, transients, rewrite. Defaults to all.', 'jazzsequence-mcp-abilities' ),
						'items'       => [ 'type' => 'string' ],
					],
				],
			],
		],
		'run-cron'        => [
			'label'       => __( 'Run Cron Job', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Execute a cron job immediately.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
			'method'      => 'run_cron',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'hook' => [
						'type'        => 'string',
						'description' => __( 'The cron hook name to execute.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'hook' ],
			],
		],
		'schedule-cron'   => [
			'label'       => __( 'Schedule Cron Job', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Schedule a new cron job.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
			'method'      => 'schedule_cron',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'hook'       => [
						'type'        => 'string',
						'description' => __( 'Hook name to schedule.', 'jazzsequence-mcp-abilities' ),
					],
					'timestamp'  => [
						'type'        => 'integer',
						'description' => __( 'Unix timestamp for first run (defaults to now for recurring).', 'jazzsequence-mcp-abilities' ),
					],
					'recurrence' => [
						'type'        => 'string',
						'description' => __( 'Recurrence interval (hourly, twicedaily, daily, weekly). Omit for single event.', 'jazzsequence-mcp-abilities' ),
					],
					'args'       => [
						'type'        => 'array',
						'description' => __( 'Arguments to pass to the hook callback.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'hook' ],
			],
		],
		'unschedule-cron' => [
			'label'       => __( 'Unschedule Cron Job', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Remove a scheduled cron job.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
			'method'      => 'unschedule_cron',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'hook'      => [
						'type'        => 'string',
						'description' => __( 'Hook name to unschedule.', 'jazzsequence-mcp-abilities' ),
					],
					'timestamp' => [
						'type'        => 'integer',
						'description' => __( 'Specific event timestamp to remove. Omit to remove all instances.', 'jazzsequence-mcp-abilities' ),
					],
					'args'      => [
						'type'        => 'array',
						'description' => __( 'Hook arguments to match.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'hook' ],
			],
		],
	];

	$manager = new Abilities\System\System_Manager();

	foreach ( $system_abilities as $ability_id => $config ) {
		$scoped = scope_ability( $ability_id, $config['input_schema'], [ $manager, $config['method'] ], $config['capability'] );

		wp_register_ability(
			JSMCP_ABILITY_CATEGORY . '/' . $ability_id,
			[
				'label'               => $config['label'],
				'description'         => $config['description'],
				'category'            => JSMCP_ABILITY_CATEGORY,
				'input_schema'        => $scoped['input_schema'],
				'execute_callback'    => $scoped['execute_callback'],
				'permission_callback' => $scoped['permission_callback'],
				'meta'                => [
					'show_in_rest' => true,
					'mcp'          => [
						'public' => true,
						'type'   => 'tool',
					],
				],
			]
		);
	}
}

/**
 * Register configuration management abilities.
 *
 * @since 0.1.0
 */
function register_configuration_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	require_once JSMCP_PLUGIN_DIR . 'includes/abilities/config/class-config-manager.php';

	$config_abilities = [
		'update-option' => [
			'label'       => __( 'Update Option', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Update a WordPress option.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
			'method'      => 'update_option',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'option_name' => [
						'type'        => 'string',
						'description' => __( 'Option name to update.', 'jazzsequence-mcp-abilities' ),
					],
					'value'       => [
						'description' => __( 'New option value.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'option_name', 'value' ],
			],
		],
		'get-option'    => [
			'label'       => __( 'Get Option', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Get a WordPress option value.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
			'method'      => 'get_option',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'option_name' => [
						'type'        => 'string',
						'description' => __( 'Option name to retrieve.', 'jazzsequence-mcp-abilities' ),
					],
					'default'     => [
						'description' => __( 'Default value if option does not exist.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'option_name' ],
			],
		],
		'delete-option' => [
			'label'       => __( 'Delete Option', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Delete a WordPress option.', 'jazzsequence-mcp-abilities' ),
			'capability'  => 'manage_options',
			'method'      => 'delete_option',
			'input_schema' => [
				'type'       => 'object',
				'properties' => [
					'option_name' => [
						'type'        => 'string',
						'description' => __( 'Option name to delete.', 'jazzsequence-mcp-abilities' ),
					],
				],
				'required'   => [ 'option_name' ],
			],
		],
	];

	$manager = new Abilities\Config\Config_Manager();

	foreach ( $config_abilities as $ability_id => $config ) {
		$scoped = scope_ability( $ability_id, $config['input_schema'], [ $manager, $config['method'] ], $config['capability'] );

		wp_register_ability(
			JSMCP_ABILITY_CATEGORY . '/' . $ability_id,
			[
				'label'               => $config['label'],
				'description'         => $config['description'],
				'category'            => JSMCP_ABILITY_CATEGORY,
				'input_schema'        => $scoped['input_schema'],
				'execute_callback'    => $scoped['execute_callback'],
				'permission_callback' => $scoped['permission_callback'],
				'meta'                => [
					'show_in_rest' => true,
					'mcp'          => [
						'public' => true,
						'type'   => 'tool',
					],
				],
			]
		);
	}
}

/**
 * Register network discovery abilities.
 *
 * Multisite only. Read-only, and gated by NETWORK_READ_CAP rather than super admin.
 *
 * @since 0.2.0
 */
function register_network_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) || ! is_multisite() ) {
		return;
	}

	require_once JSMCP_PLUGIN_DIR . 'includes/abilities/network/class-network-discovery.php';

	$format = [
		'type'        => 'string',
		'enum'        => [ 'json', 'markdown' ],
		'default'     => 'json',
		'description' => __( 'Output format for the discovery results.', 'jazzsequence-mcp-abilities' ),
	];

	$page = [
		'number' => [
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => 200,
			'default'     => 50,
			'description' => __( 'Results per page (maximum 200).', 'jazzsequence-mcp-abilities' ),
		],
		'paged'  => [
			'type'        => 'integer',
			'minimum'     => 1,
			'default'     => 1,
			'description' => __( 'Page number.', 'jazzsequence-mcp-abilities' ),
		],
	];

	$network_abilities = [
		'list-sites'                => [
			'label'       => __( 'List Network Sites', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'List every site in the multisite network with its ID, domain and path, status flags (public, archived, spam, deleted, mature), name, URLs, language, active theme, active plugins and published post and page counts. Start here to find site IDs for the site_id parameter on other abilities.', 'jazzsequence-mcp-abilities' ),
			'method'      => 'list_sites',
			'properties'  => $page + [ 'format' => $format ],
		],
		'discover-network-plugins'  => [
			'label'       => __( 'Discover Network Plugins', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Plugins across the whole network: network-activated, activated on individual sites (with the site IDs), installed but inactive, missing from disk, plus mu-plugins and drop-ins.', 'jazzsequence-mcp-abilities' ),
			'method'      => 'discover_network_plugins',
			'properties'  => [ 'format' => $format ],
		],
		'discover-network-themes'   => [
			'label'       => __( 'Discover Network Themes', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Every installed theme with its version, parent, whether it is network-enabled, which sites it is active on, and any load error.', 'jazzsequence-mcp-abilities' ),
			'method'      => 'discover_network_themes',
			'properties'  => [ 'format' => $format ],
		],
		'discover-network-settings' => [
			'label'       => __( 'Discover Network Settings', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Network-wide configuration: the network record, main site, site and user counts, registration and upload settings, multisite constants (domain, subdomain install, sunrise) and the super admins. Secrets stored in network options are not included.', 'jazzsequence-mcp-abilities' ),
			'method'      => 'discover_network_settings',
			'properties'  => [ 'format' => $format ],
		],
		'list-network-users'        => [
			'label'       => __( 'List Network Users', 'jazzsequence-mcp-abilities' ),
			'description' => __( 'Users across the network with the sites they belong to and their role on each, and whether they are super admins. Email addresses are not included.', 'jazzsequence-mcp-abilities' ),
			'method'      => 'list_network_users',
			'properties'  => $page + [
				'search'            => [
					'type'        => 'string',
					'description' => __( 'Match against login, nicename and display name.', 'jazzsequence-mcp-abilities' ),
				],
				'site_id'           => [
					'type'        => 'integer',
					'description' => __( 'Only users who belong to this site.', 'jazzsequence-mcp-abilities' ),
				],
				'super_admins_only' => [
					'type'        => 'boolean',
					'description' => __( 'Only super admins.', 'jazzsequence-mcp-abilities' ),
				],
				'format'            => $format,
			],
		],
	];

	$discovery = new Abilities\Network\Network_Discovery();

	foreach ( $network_abilities as $ability_id => $config ) {
		wp_register_ability(
			JSMCP_ABILITY_CATEGORY . '/' . $ability_id,
			[
				'label'               => $config['label'],
				'description'         => $config['description'],
				'category'            => JSMCP_ABILITY_CATEGORY,
				'input_schema'        => [
					'type'       => 'object',
					'properties' => $config['properties'],
				],
				'execute_callback'    => static function ( $args = [] ) use ( $discovery, $config ) {
					return $discovery->{$config['method']}( is_array( $args ) ? $args : [] );
				},
				'permission_callback' => static function () {
					return current_user_can( NETWORK_READ_CAP );
				},
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [ 'readonly' => true ],
					'mcp'          => [
						'public' => true,
						'type'   => 'tool',
					],
				],
			]
		);
	}
}

/**
 * Execute a discovery ability.
 *
 * @since 0.1.0
 *
 * @param string $ability_id The ability ID (without namespace).
 * @param array  $args       Ability arguments.
 * @return array|\WP_Error Discovery results or error.
 */
function execute_discovery_ability( string $ability_id, array $args ) {
	$format = $args['format'] ?? 'json';

	// Load discovery implementations.
	require_once JSMCP_PLUGIN_DIR . 'includes/abilities/discovery/class-discovery-engine.php';

	$discovery = new Abilities\Discovery\Discovery_Engine();

	switch ( $ability_id ) {
		case 'discover-post-types':
			return $discovery->discover_post_types( $format );

		case 'discover-taxonomies':
			return $discovery->discover_taxonomies( $format );

		case 'discover-plugins':
			return $discovery->discover_plugins( $format );

		case 'discover-theme-structure':
			return $discovery->discover_theme_structure( $format );

		case 'discover-custom-fields':
			return $discovery->discover_custom_fields( $format );

		case 'discover-menus':
			return $discovery->discover_menus( $format );

		case 'discover-shortcodes':
			return $discovery->discover_shortcodes( $format );

		case 'discover-blocks':
			return $discovery->discover_blocks( $format );

		case 'discover-hooks':
			return $discovery->discover_hooks( $format );

		case 'discover-options':
			return $discovery->discover_options( $format );

		case 'discover-rewrite-rules':
			return $discovery->discover_rewrite_rules( $format );

		case 'discover-capabilities':
			return $discovery->discover_capabilities( $format );

		case 'discover-cron-jobs':
			return $discovery->discover_cron_jobs( $format );

		default:
			return new \WP_Error(
				'unknown_ability',
				sprintf(
					/* translators: %s: Ability ID */
					__( 'Unknown discovery ability: %s', 'jazzsequence-mcp-abilities' ),
					$ability_id
				)
			);
	}
}

/**
 * Core abilities that should be reachable over MCP.
 *
 * Core flags its abilities with `meta.public`, but `register_mcp_integration()`
 * only lists abilities whose `meta.mcp.public` is true, so without this they are
 * registered yet never reach the MCP tool list. This is an allowlist (not every
 * `core/` ability) so a future core write ability is not exposed by accident.
 *
 * @since 0.1.7
 *
 * @return string[] Ability names.
 */
function get_exposed_core_abilities(): array {
	return [
		'core/get-site-info',
		'core/get-user-info',
		'core/get-environment-info',
		// Added in WordPress 7.2. Read-only, with row-level permission checks.
		'core/content-query',
		'core/users-query',
		'core/settings-get',
	];
}

/**
 * Mark the allowlisted core abilities as public to MCP.
 *
 * Hooks `wp_register_ability_args` (WordPress 7.2+; a no-op on older versions),
 * so the flag is set where the ability is registered and anything reading
 * `meta.mcp.public` picks it up, not just our tool list. An explicit
 * `meta.mcp.public` already on the ability is left alone.
 *
 * @since 0.1.7
 */
function expose_core_abilities(): void {
	add_filter(
		'wp_register_ability_args',
		function ( $args, $name ) {
			if ( ! is_array( $args ) || ! in_array( $name, get_exposed_core_abilities(), true ) ) {
				return $args;
			}

			$meta = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : [];
			$mcp  = isset( $meta['mcp'] ) && is_array( $meta['mcp'] ) ? $meta['mcp'] : [];

			if ( ! isset( $mcp['public'] ) ) {
				$mcp['public'] = true;
				$mcp['type']   = $mcp['type'] ?? 'tool';
			}

			$meta['mcp']  = $mcp;
			$args['meta'] = $meta;

			return $args;
		},
		10,
		2
	);
}

/**
 * Register MCP integration to expose all abilities.
 *
 * This filter exposes ALL abilities registered via the WordPress Abilities API
 * that have meta.mcp.public = true, not just jazzsequence-mcp abilities.
 *
 * This provides comprehensive MCP discovery of all site capabilities.
 *
 * @since 0.1.3
 */
function register_mcp_integration(): void {
	add_filter(
		'mcp_adapter_default_server_config',
		function ( $config ) {
			if ( ! function_exists( 'wp_get_abilities' ) ) {
				return $config;
			}

			$all_abilities = wp_get_abilities();

			foreach ( $all_abilities as $ability_name => $ability ) {
				$meta = $ability->get_meta();

				// Expose ANY ability that has mcp.public = true.
				if ( isset( $meta['mcp']['public'] ) && $meta['mcp']['public'] === true ) {
					$config['tools'][] = $ability_name;
				}
			}

			return $config;
		},
		10
	);
}
