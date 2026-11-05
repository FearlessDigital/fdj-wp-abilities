<?php
/**
 * Redirect abilities, backed by the free Redirection plugin.
 *
 * Renaming a slug or merging duplicate posts is safe only with a redirect from
 * the old address, and until now that was the one step of an SEO cleanup that
 * had to be done by hand. Redirection stores redirects in the database, so
 * they work on hosts that ignore .htaccess (Pressable among them), and the
 * site owner can see and edit every one under Tools > Redirection.
 *
 * Deliberately narrow:
 * - Plain URL-to-URL redirects only (match type "url", action type "url").
 *   No regex, no conditional matches: those are the ones that take a site down.
 * - The homepage can never be a source, and a source equal to its target is
 *   refused, so the two easiest ways to break a site are closed.
 * - A source that already has a redirect is refused rather than duplicated;
 *   delete it first if it needs to change.
 *
 * Active only when Redirection is installed. Off until enabled on the settings
 * screen, like every other ability here.
 *
 * @package fdj-wp-abilities
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers redirect abilities with the WordPress Abilities API.
 */
class FDJ_MCP_Redirects {

	/** Hard ceiling on redirects returned by one fdj/list-redirects call. */
	const MAX_RESULTS = 500;

	/** HTTP codes fdj/create-redirect may use. */
	const ALLOWED_CODES = array( 301, 302, 307, 308 );

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Ability definitions.
	 *
	 * @return array<string, array>
	 */
	public static function get_definitions() {

		return array(

			'fdj/list-redirects' => array(
				'is_write'            => false,
				'requires'            => 'redirection',
				'label'               => 'List Redirects',
				'description'         => 'List redirects stored by the Redirection plugin: id, source path, target, HTTP code, enabled state and hit count, newest first. Pass "search" to filter by source or target. Check here before fdj/create-redirect so you do not add a duplicate or a chain.',
				'category'            => 'site',
				'annotations'         => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search' => array(
							'type'        => 'string',
							'description' => 'Substring matched against source and target. Omit to list everything.',
						),
						'limit'  => array(
							'type'        => 'integer',
							'description' => 'Maximum redirects to return. Capped at 500.',
							'default'     => 100,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'redirects' => array( 'type' => 'array' ),
						'count'     => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_list' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),

			'fdj/create-redirect' => array(
				'is_write'            => true,
				'requires'            => 'redirection',
				'label'               => 'Create Redirect',
				'description'         => 'Add a redirect with the Redirection plugin, e.g. after changing a slug or merging duplicate posts. "source" is a path on this site such as /old-post/; "target" is a path on this site or a full URL. Default code 301. Refuses the homepage as a source, a source equal to its target, and a source that already has a redirect. Run with dry_run first. Undo with fdj/delete-redirect.',
				'category'            => 'site',
				'annotations'         => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'source'  => array(
							'type'        => 'string',
							'description' => 'Path to redirect from, e.g. /old-post/. A full URL on this site is accepted and reduced to its path.',
						),
						'target'  => array(
							'type'        => 'string',
							'description' => 'Where to send visitors: a path on this site (/new-post/) or a full URL.',
						),
						'code'    => array(
							'type'        => 'integer',
							'enum'        => self::ALLOWED_CODES,
							'description' => '301 for a permanent move (the usual case), 302/307 for temporary, 308 permanent preserving method.',
							'default'     => 301,
						),
						'title'   => array(
							'type'        => 'string',
							'description' => 'Optional note shown next to the redirect in Tools > Redirection, e.g. why it exists.',
						),
						'dry_run' => array(
							'type'        => 'boolean',
							'description' => 'Report what would be created without creating it.',
							'default'     => false,
						),
					),
					'required'   => array( 'source', 'target' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => 'integer' ),
						'source'  => array( 'type' => 'string' ),
						'target'  => array( 'type' => 'string' ),
						'code'    => array( 'type' => 'integer' ),
						'dry_run' => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_create' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),

			'fdj/delete-redirect' => array(
				'is_write'            => true,
				'requires'            => 'redirection',
				'label'               => 'Delete Redirect',
				'description'         => 'Remove one Redirection plugin redirect by ID (from fdj/list-redirects). The undo for fdj/create-redirect.',
				'category'            => 'site',
				'annotations'         => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'Redirect ID from fdj/list-redirects.',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'deleted' => array( 'type' => 'integer' ),
						'source'  => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_delete' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),
		);
	}

	/**
	 * Register enabled abilities, only when Redirection is active.
	 */
	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		if ( ! fdj_mcp_integration_detected( 'redirection' ) ) {
			return;
		}

		foreach ( self::get_definitions() as $name => $def ) {

			if ( ! fdj_mcp_is_ability_enabled( $name ) ) {
				continue;
			}

			wp_register_ability(
				$name,
				array(
					'label'               => $def['label'],
					'description'         => $def['description'],
					'category'            => $def['category'],
					'input_schema'        => $def['input_schema'],
					'output_schema'       => $def['output_schema'],
					'execute_callback'    => $def['execute_callback'],
					'permission_callback' => $def['permission_callback'],
					// Same explicit pairing as the other providers: meta.public
					// alone is invisible to MCP on WP 6.9/7.0.
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => $def['annotations'],
						'mcp'          => array(
							'public' => true,
							'type'   => 'tool',
						),
					),
				)
			);
		}
	}

	/* -----------------------------------------------------------------
	 * Permission
	 * ----------------------------------------------------------------- */

	/**
	 * Redirection's own admin requires manage_options; match it.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/* -----------------------------------------------------------------
	 * Helpers
	 * ----------------------------------------------------------------- */

	/**
	 * Redirection's items table.
	 *
	 * @return string
	 */
	private static function items_table() {
		global $wpdb;
		return $wpdb->prefix . 'redirection_items';
	}

	/**
	 * Reduce a path or same-site URL to a leading-slash path.
	 *
	 * @param string $value Path or URL.
	 * @return string|WP_Error
	 */
	private static function to_source_path( $value ) {
		$value = trim( (string) $value );
		$host  = wp_parse_url( $value, PHP_URL_HOST );

		if ( $host && strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return new WP_Error( 'fdj_bad_source', 'The source must be on this site.' );
		}

		$path  = (string) wp_parse_url( $value, PHP_URL_PATH );
		$query = (string) wp_parse_url( $value, PHP_URL_QUERY );
		$path  = '/' . ltrim( $path, '/' );

		return $query ? $path . '?' . $query : $path;
	}

	/**
	 * Comparable form of a path or URL: path only, no trailing slash, lowercase.
	 *
	 * @param string $value Path or URL.
	 * @return string
	 */
	private static function comparable( $value ) {
		$path = (string) wp_parse_url( (string) $value, PHP_URL_PATH );
		return strtolower( untrailingslashit( '/' . ltrim( $path, '/' ) ) );
	}

	/* -----------------------------------------------------------------
	 * Execute callbacks
	 * ----------------------------------------------------------------- */

	/**
	 * List redirects.
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public static function execute_list( $input = array() ) {
		global $wpdb;

		$table = self::items_table();
		$limit = isset( $input['limit'] ) ? (int) $input['limit'] : 100;
		$limit = max( 1, min( self::MAX_RESULTS, $limit ) );

		if ( ! empty( $input['search'] ) ) {
			$like = '%' . $wpdb->esc_like( (string) $input['search'] ) . '%';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, url, action_data, action_code, status, last_count, last_access, group_id FROM {$table} WHERE url LIKE %s OR action_data LIKE %s ORDER BY id DESC LIMIT %d", $like, $like, $limit ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, url, action_data, action_code, status, last_count, last_access, group_id FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		}

		$out = array();

		foreach ( (array) $rows as $row ) {
			$target = $row['action_data'];
			$data   = maybe_unserialize( $target );

			if ( is_array( $data ) && isset( $data['url'] ) ) {
				$target = $data['url'];
			}

			$out[] = array(
				'id'          => (int) $row['id'],
				'source'      => $row['url'],
				'target'      => (string) $target,
				'code'        => (int) $row['action_code'],
				'enabled'     => 'enabled' === $row['status'],
				'hits'        => (int) $row['last_count'],
				'last_access' => $row['last_access'],
				'group_id'    => (int) $row['group_id'],
			);
		}

		return array(
			'redirects' => $out,
			'count'     => count( $out ),
		);
	}

	/**
	 * Create a redirect.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function execute_create( $input = array() ) {
		global $wpdb;

		if ( ! class_exists( 'Red_Item' ) ) {
			return new WP_Error( 'fdj_no_redirection', 'The Redirection plugin is not active.' );
		}

		$source = self::to_source_path( isset( $input['source'] ) ? $input['source'] : '' );

		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$target = trim( (string) ( isset( $input['target'] ) ? $input['target'] : '' ) );
		$code   = isset( $input['code'] ) ? (int) $input['code'] : 301;

		if ( '' === $target ) {
			return new WP_Error( 'fdj_bad_target', 'A target is required.' );
		}

		if ( ! in_array( $code, self::ALLOWED_CODES, true ) ) {
			return new WP_Error( 'fdj_bad_code', 'Code must be 301, 302, 307 or 308.' );
		}

		if ( '' === self::comparable( $source ) ) {
			return new WP_Error( 'fdj_homepage_source', 'Refused: the homepage cannot be a redirect source.' );
		}

		$target_host = wp_parse_url( $target, PHP_URL_HOST );
		$same_site   = ! $target_host || strtolower( $target_host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( $same_site && self::comparable( $source ) === self::comparable( $target ) ) {
			return new WP_Error( 'fdj_redirect_loop', 'Refused: source and target are the same address.' );
		}

		$table = self::items_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE url = %s OR url = %s OR url = %s LIMIT 1", $source, untrailingslashit( $source ), trailingslashit( $source ) ) );

		if ( $existing ) {
			return new WP_Error( 'fdj_redirect_exists', sprintf( 'A redirect for %s already exists (id %d). Delete it first if it needs to change.', $source, (int) $existing ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$group_id = (int) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}redirection_groups WHERE module_id = 1 ORDER BY id ASC LIMIT 1" );

		if ( ! $group_id ) {
			return new WP_Error( 'fdj_no_group', 'Redirection has no redirect group yet. Open Tools > Redirection once in wp-admin to finish its setup.' );
		}

		$details = array(
			'url'         => $source,
			'action_data' => array( 'url' => $target ),
			'action_type' => 'url',
			'action_code' => $code,
			'match_type'  => 'url',
			'group_id'    => $group_id,
			'title'       => isset( $input['title'] ) && '' !== $input['title'] ? (string) $input['title'] : 'Added through Claude (fdj/create-redirect)',
		);

		if ( ! empty( $input['dry_run'] ) ) {
			return array(
				'id'      => 0,
				'source'  => $source,
				'target'  => $target,
				'code'    => $code,
				'dry_run' => true,
			);
		}

		$item = Red_Item::create( $details );

		if ( is_wp_error( $item ) ) {
			return $item;
		}

		return array(
			'id'      => (int) $item->get_id(),
			'source'  => $source,
			'target'  => $target,
			'code'    => $code,
			'dry_run' => false,
		);
	}

	/**
	 * Delete a redirect.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function execute_delete( $input = array() ) {
		if ( ! class_exists( 'Red_Item' ) ) {
			return new WP_Error( 'fdj_no_redirection', 'The Redirection plugin is not active.' );
		}

		$item = Red_Item::get_by_id( (int) $input['id'] );

		if ( ! $item ) {
			return new WP_Error( 'fdj_not_found', 'No redirect with that ID.' );
		}

		$source = $item->get_url();
		$item->delete();

		return array(
			'deleted' => (int) $input['id'],
			'source'  => (string) $source,
		);
	}
}
