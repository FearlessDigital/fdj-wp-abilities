<?php
/**
 * General-purpose Avada abilities.
 *
 * Until 1.12.0 every Avada feature needed its own ability, and anything not
 * covered meant a manual UI save to discover a key name. These three read
 * Avada's own registries at request time, so a new element, attribute or
 * Global Option that Avada ships later is visible here with no plugin change:
 *
 * - fdj/avada-elements        Builder elements on/off (Avada Builder > Elements).
 * - fdj/avada-element-schema  The real attribute names an element accepts.
 * - fdj/avada-options         Global Options: read with defaults, write in one
 *                             save, and search the options schema by label.
 *
 * Design rules (keep them if this is extended):
 * - Names are validated against Avada's live registry. An unknown element tag
 *   or option key is refused with suggestions, never silently ignored: a wrong
 *   name that "succeeds" is the most expensive failure on an Avada build.
 * - Every write reads the stored value back from the database and returns
 *   `verified`, then resets Avada's caches.
 * - Global Options are read once, changed in memory and written once. Two
 *   update_option() calls on fusion_options in one request revert each other.
 * - No deletes. Disabling an element that is still used in content is refused
 *   unless allow_in_use is passed, because a disabled element prints its raw
 *   shortcode on every page that uses it.
 * - Output strings are folded to ASCII.
 *
 * @package fdj-wp-abilities
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Avada control abilities.
 */
class FDJ_MCP_Avada {

	/** Option that holds Avada Builder settings, including enabled elements. */
	const BUILDER_OPTION = 'fusion_builder_settings';

	/** Hard ceiling on schema rows returned by one fdj/avada-options call. */
	const MAX_SCHEMA_ROWS = 300;

	/**
	 * Elements Avada always loads, whatever the Elements screen says.
	 * Mirrors fusion_builder_filter_available_elements().
	 */
	const REQUIRED_ELEMENTS = array(
		'fusion_builder_container',
		'fusion_builder_row',
		'fusion_builder_row_inner',
		'fusion_builder_column_inner',
		'fusion_builder_column',
		'fusion_builder_blank_page',
		'fusion_builder_next_page',
		'fusion_builder_inline',
		'fusion_builder_form_step',
	);

	/**
	 * Toggles the Elements screen lists that are not builder-mapped elements.
	 * Mirrors the $plugin_elements list in Avada Builder's options screen; the
	 * same filter Avada uses (fusion_builder_plugin_elements) is applied on top.
	 */
	const PLUGIN_ELEMENTS = array(
		'fusion_featured_products_slider' => 'Woo Featured',
		'fusion_products_slider'          => 'Woo Carousel',
		'fusion_woo_shortcodes'           => 'Woo Shortcodes',
		'layerslider'                     => 'Layer Slider',
		'rev_slider'                      => 'Slider Revolution',
		'fusion_events'                   => 'Events',
		'fusion_fontawesome'              => 'Icon',
		'fusion_fusionslider'             => 'Avada Slider',
	);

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

			'fdj/avada-elements' => array(
				'is_write'            => true,
				'requires'            => 'avada',
				'label'               => 'List, Enable or Disable Avada Elements',
				'description'         => 'The Avada Builder > Elements screen. action "list" returns every registered builder element with its tag, display name and enabled state. action "enable" / "disable" takes an array of element tags (e.g. ["fusion_checklist","fusion_code"]). A disabled element is not loaded at all, so any page using it prints its raw shortcode: check here first when a page shows [fusion_...] text. Tags are validated against Avada\'s live element registry and an unknown tag is refused, not ignored. Disabling an element still used in content is refused unless allow_in_use is true. Resets Avada caches after a write. Run with dry_run first.',
				'category'            => 'site',
				'annotations'         => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'action'         => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'enable', 'disable' ),
							'description' => 'list (read only), enable or disable.',
							'default'     => 'list',
						),
						'tags'           => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Element shortcode tags for enable/disable, e.g. ["fusion_checklist"].',
						),
						'include_hidden' => array(
							'type'        => 'boolean',
							'description' => 'list only: also return child and structural elements the Elements screen hides (columns, checklist items...). Defaults to false.',
							'default'     => false,
						),
						'allow_in_use'   => array(
							'type'        => 'boolean',
							'description' => 'disable only: proceed even if published or draft content still uses the element. Defaults to false.',
							'default'     => false,
						),
						'dry_run'        => array(
							'type'        => 'boolean',
							'description' => 'Report what would change without saving. Defaults to false.',
							'default'     => false,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'action'   => array( 'type' => 'string' ),
						'elements' => array( 'type' => 'array' ),
						'changes'  => array( 'type' => 'array' ),
						'dry_run'  => array( 'type' => 'boolean' ),
						'verified' => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_elements' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),

			'fdj/avada-element-schema' => array(
				'is_write'            => false,
				'requires'            => 'avada',
				'label'               => 'Get an Avada Element\'s Real Attributes',
				'description'         => 'Return the attribute names one Avada element actually accepts, read from Avada\'s own element map: each control with its type, default, choices, the responsive variants (e.g. margin_bottom_small) and hover-state attributes it creates, plus the element\'s resolved defaults. Avada accepts unknown or misspelled attributes without any error and simply ignores them, so check names here before writing shortcode attributes. Works for containers and columns too. Pass "search" to filter attribute names and labels.',
				'category'            => 'site',
				'annotations'         => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'tag'                  => array(
							'type'        => 'string',
							'description' => 'Element shortcode tag, e.g. "fusion_title", "fusion_builder_container".',
						),
						'search'               => array(
							'type'        => 'string',
							'description' => 'Optional case-insensitive filter on attribute names, control labels and groups, e.g. "margin" or "hover".',
						),
						'include_descriptions' => array(
							'type'        => 'boolean',
							'description' => 'Include each control\'s help text. Defaults to false.',
							'default'     => false,
						),
					),
					'required'   => array( 'tag' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'tag'        => array( 'type' => 'string' ),
						'name'       => array( 'type' => 'string' ),
						'enabled'    => array( 'type' => 'boolean' ),
						'attributes' => array( 'type' => 'array' ),
						'params'     => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_element_schema' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),

			'fdj/avada-options' => array(
				'is_write'            => true,
				'requires'            => 'avada',
				'label'               => 'Read, Write or Search Avada Global Options',
				'description'         => 'Avada Global Options (fusion_options). action "get" reads one or more paths and returns the default when a key was never saved (Avada stores only non-default values, so an absent key is normal). action "set" applies several path/value changes in ONE save (two separate saves in one request revert each other), refuses keys Avada does not define, reads every value back and returns verified, then resets Avada caches. action "schema" searches Avada\'s options schema by key, label or section, so a label seen in the UI maps to its key without a manual save; with no search it lists the sections. Run set with dry_run first.',
				'category'            => 'site',
				'annotations'         => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'action'            => array(
							'type'        => 'string',
							'enum'        => array( 'get', 'set', 'schema' ),
							'description' => 'get, set or schema.',
							'default'     => 'get',
						),
						'paths'             => array(
							'type'        => 'array',
							'items'       => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'description' => 'get: paths into fusion_options, e.g. [["primary_color"],["h1_typography","font-size"]].',
						),
						'changes'           => array(
							'type'        => 'array',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'path'  => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'value' => array(),
								),
								'required'   => array( 'path', 'value' ),
							),
							'description' => 'set: list of {path, value}. All are applied in one write.',
						),
						'search'            => array(
							'type'        => 'string',
							'description' => 'schema: case-insensitive text matched against key, label and section, e.g. "main padding".',
						),
						'section'           => array(
							'type'        => 'string',
							'description' => 'schema: limit to one section id or label, e.g. "colors".',
						),
						'limit'             => array(
							'type'        => 'integer',
							'description' => 'schema: maximum fields returned. Default 50, max 300.',
							'default'     => 50,
						),
						'offset'            => array(
							'type'        => 'integer',
							'description' => 'schema: skip this many matches (paging).',
							'default'     => 0,
						),
						'allow_unknown_key' => array(
							'type'        => 'boolean',
							'description' => 'set: allow a top-level key that is not in Avada\'s options schema. Defaults to false; only for a key you have proven Avada reads.',
							'default'     => false,
						),
						'dry_run'           => array(
							'type'        => 'boolean',
							'description' => 'set: preview before/after without saving. Defaults to false.',
							'default'     => false,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'action'      => array( 'type' => 'string' ),
						'option_name' => array( 'type' => 'string' ),
						'values'      => array( 'type' => 'array' ),
						'changes'     => array( 'type' => 'array' ),
						'fields'      => array( 'type' => 'array' ),
						'sections'    => array( 'type' => 'array' ),
						'dry_run'     => array( 'type' => 'boolean' ),
						'verified'    => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_options' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),
		);
	}

	/**
	 * Register every enabled ability.
	 */
	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		if ( ! fdj_mcp_integration_detected( 'avada' ) ) {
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

	/**
	 * Every ability here changes or exposes site-wide configuration.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/* -----------------------------------------------------------------
	 * fdj/avada-elements
	 * ----------------------------------------------------------------- */

	/**
	 * List, enable or disable builder elements.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function execute_elements( $input = array() ) {
		$action = isset( $input['action'] ) ? (string) $input['action'] : 'list';

		if ( ! in_array( $action, array( 'list', 'enable', 'disable' ), true ) ) {
			return new WP_Error( 'fdj_bad_action', 'action must be list, enable or disable.' );
		}

		$registry = self::element_registry();

		if ( empty( $registry ) ) {
			return new WP_Error( 'fdj_avada_registry_empty', 'Avada Builder\'s element registry is empty on this site, so element tags cannot be validated. Is Avada Builder (fusion-builder) active?' );
		}

		$settings = get_option( self::BUILDER_OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();
		$stored   = ( isset( $settings['fusion_elements'] ) && is_array( $settings['fusion_elements'] ) ) ? array_values( $settings['fusion_elements'] ) : null;

		if ( 'list' === $action ) {
			$include_hidden = ! empty( $input['include_hidden'] );
			$elements       = array();

			foreach ( $registry as $tag => $row ) {
				if ( $row['hidden'] && ! $include_hidden ) {
					continue;
				}

				$elements[] = array(
					'tag'      => $tag,
					'name'     => $row['name'],
					'enabled'  => self::element_enabled( $tag, $registry, $stored ),
					'hidden'   => $row['hidden'],
					'required' => $row['required'],
					'parent'   => $row['parent'],
					'source'   => $row['source'],
				);
			}

			return array(
				'action'         => 'list',
				'all_enabled'    => ( null === $stored || empty( $stored ) ),
				'enabled_count'  => count( array_filter( wp_list_pluck( $elements, 'enabled' ) ) ),
				'disabled_count' => count( $elements ) - count( array_filter( wp_list_pluck( $elements, 'enabled' ) ) ),
				'elements'       => $elements,
			);
		}

		$tags = isset( $input['tags'] ) && is_array( $input['tags'] ) ? array_values( array_unique( array_map( 'strval', $input['tags'] ) ) ) : array();

		if ( empty( $tags ) ) {
			return new WP_Error( 'fdj_no_tags', 'Pass "tags": an array of element shortcode tags, e.g. ["fusion_checklist"]. Use action "list" to see them.' );
		}

		// Validate every tag before changing anything.
		$unknown = array();
		foreach ( $tags as $tag ) {
			if ( ! isset( $registry[ $tag ] ) ) {
				$unknown[ $tag ] = self::suggest( $tag, array_keys( $registry ) );
			}
		}

		if ( $unknown ) {
			$parts = array();
			foreach ( $unknown as $tag => $close ) {
				$parts[] = '"' . $tag . '"' . ( $close ? ' (did you mean ' . implode( ', ', $close ) . '?)' : '' );
			}

			return new WP_Error(
				'fdj_unknown_element',
				'Refused, nothing changed: not a registered Avada element: ' . implode( '; ', $parts ) . '. Note: Avada Slider, Portfolio, FAQs and Avada Forms elements disappear from the registry when that feature is switched off in Global Options; turn the feature on there first.'
			);
		}

		foreach ( $tags as $tag ) {
			if ( $registry[ $tag ]['parent'] ) {
				return new WP_Error(
					'fdj_child_element',
					sprintf( 'Refused, nothing changed: "%s" is a child of "%s" and follows it. Toggle "%s" instead.', $tag, $registry[ $tag ]['parent'], $registry[ $tag ]['parent'] )
				);
			}

			if ( 'disable' === $action && $registry[ $tag ]['required'] ) {
				return new WP_Error(
					'fdj_required_element',
					sprintf( 'Refused, nothing changed: "%s" is a structural element Avada always loads; it cannot be disabled.', $tag )
				);
			}
		}

		// "Never saved" and "empty" both mean every element is on. Materialise
		// the full list first, so disabling one element does not disable all
		// the others by omission.
		$list = ( null === $stored || empty( $stored ) ) ? self::all_toggleable_tags( $registry ) : $stored;

		$changes = array();
		$in_use  = array();

		foreach ( $tags as $tag ) {
			$before = self::element_enabled( $tag, $registry, $stored );

			if ( 'enable' === $action ) {
				if ( ! in_array( $tag, $list, true ) ) {
					$list[] = $tag;
				}
				$after = true;
			} else {
				$list  = array_values( array_diff( $list, array( $tag ) ) );
				$after = false;

				if ( $before ) {
					$used = self::content_using_tag( $tag );
					if ( $used ) {
						$in_use[ $tag ] = $used;
					}
				}
			}

			$changes[] = array(
				'tag'    => $tag,
				'name'   => $registry[ $tag ]['name'],
				'before' => $before,
				'after'  => $after,
				'in_use' => isset( $in_use[ $tag ] ) ? $in_use[ $tag ] : array(),
			);
		}

		if ( $in_use && empty( $input['allow_in_use'] ) && empty( $input['dry_run'] ) ) {
			$parts = array();
			foreach ( $in_use as $tag => $posts ) {
				$parts[] = $tag . ' (' . count( $posts ) . ( count( $posts ) >= 20 ? '+' : '' ) . ' posts, e.g. ID ' . $posts[0]['id'] . ')';
			}

			return new WP_Error(
				'fdj_element_in_use',
				'Refused, nothing changed: still used in content, so those pages would print raw shortcodes: ' . implode( '; ', $parts ) . '. Pass allow_in_use true to disable anyway.'
			);
		}

		$changed = false;
		foreach ( $changes as $c ) {
			if ( $c['before'] !== $c['after'] ) {
				$changed = true;
			}
		}

		if ( ! empty( $input['dry_run'] ) ) {
			return array(
				'action'   => $action,
				'dry_run'  => true,
				'changed'  => $changed,
				'changes'  => $changes,
				'verified' => false,
			);
		}

		if ( ! $changed ) {
			return array(
				'action'   => $action,
				'dry_run'  => false,
				'changed'  => false,
				'changes'  => $changes,
				'verified' => true,
				'note'     => 'Already in the requested state; nothing written.',
			);
		}

		$settings['fusion_elements'] = array_values( array_unique( $list ) );
		update_option( self::BUILDER_OPTION, $settings );

		// Read back from the database, not the object cache.
		$fresh       = self::read_option_from_db( self::BUILDER_OPTION );
		$fresh_list  = ( is_array( $fresh ) && isset( $fresh['fusion_elements'] ) && is_array( $fresh['fusion_elements'] ) ) ? array_values( $fresh['fusion_elements'] ) : null;
		$verified    = true;

		foreach ( $changes as $i => $c ) {
			$now                          = self::element_enabled( $c['tag'], $registry, $fresh_list );
			$changes[ $i ]['verified']    = ( $now === $c['after'] );
			$verified                     = $verified && $changes[ $i ]['verified'];
		}

		$reset = FDJ_MCP_Abilities::execute_avada_reset_caches();

		return array(
			'action'       => $action,
			'dry_run'      => false,
			'changed'      => true,
			'changes'      => $changes,
			'verified'     => $verified,
			'caches_reset' => $reset,
		);
	}

	/**
	 * Every element Avada knows about, keyed by tag.
	 *
	 * @return array<string, array{name:string,hidden:bool,required:bool,parent:string,source:string}>
	 */
	private static function element_registry() {
		$map      = self::element_map();
		$registry = array();

		// Child tag => parent tag, from each multi element's declaration.
		$children = array();
		foreach ( $map as $tag => $module ) {
			if ( isset( $module['multi'], $module['element_child'] ) && 'multi_element_parent' === $module['multi'] ) {
				$children[ (string) $module['element_child'] ] = (string) $tag;
			}
		}

		foreach ( $map as $tag => $module ) {
			$tag              = (string) $tag;
			$registry[ $tag ] = array(
				'name'     => self::ascii( isset( $module['name'] ) ? $module['name'] : $tag ),
				'hidden'   => ! empty( $module['hide_from_builder'] ),
				'required' => in_array( $tag, self::REQUIRED_ELEMENTS, true ),
				'parent'   => isset( $children[ $tag ] ) ? $children[ $tag ] : '',
				'source'   => 'builder',
			);
		}

		$plugin_elements = self::PLUGIN_ELEMENTS;

		try {
			$filtered = apply_filters( 'fusion_builder_plugin_elements', array() );
			if ( is_array( $filtered ) ) {
				foreach ( $filtered as $key => $row ) {
					if ( is_array( $row ) && ! empty( $row['shortcode'] ) ) {
						$plugin_elements[ (string) $row['shortcode'] ] = isset( $row['name'] ) ? $row['name'] : $row['shortcode'];
					}
				}
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}

		foreach ( $plugin_elements as $tag => $name ) {
			if ( ! isset( $registry[ $tag ] ) ) {
				$registry[ $tag ] = array(
					'name'     => self::ascii( $name ),
					'hidden'   => false,
					'required' => false,
					'parent'   => '',
					'source'   => 'plugin',
				);
			}
		}

		ksort( $registry );

		return $registry;
	}

	/**
	 * Avada's own element map, populated on demand.
	 *
	 * Avada only maps elements in wp-admin (fusion_builder_before_init) and,
	 * for containers, columns and a few others, on fusion_builder_wp_loaded.
	 * Neither fires during a REST or CLI request, so fire them here once. The
	 * map functions only call fusion_builder_map(); they do not render.
	 *
	 * @return array<string, array>
	 */
	private static function element_map() {
		global $all_fusion_builder_elements;

		foreach ( array( 'fusion_builder_before_init', 'fusion_builder_wp_loaded' ) as $hook ) {
			if ( ! did_action( $hook ) && function_exists( 'fusion_builder_map' ) ) {
				try {
					do_action( $hook );
				} catch ( Throwable $e ) {
					unset( $e );
				}
			}
		}

		return is_array( $all_fusion_builder_elements ) ? $all_fusion_builder_elements : array();
	}

	/**
	 * Whether an element is effectively loaded, mirroring Avada's own rules.
	 *
	 * @param string     $tag      Element tag.
	 * @param array      $registry From element_registry().
	 * @param array|null $stored   The saved fusion_elements list, or null.
	 * @return bool
	 */
	private static function element_enabled( $tag, $registry, $stored ) {
		if ( null === $stored || empty( $stored ) ) {
			return true;
		}

		if ( ! empty( $registry[ $tag ]['required'] ) ) {
			return true;
		}

		if ( ! empty( $registry[ $tag ]['parent'] ) ) {
			return in_array( $registry[ $tag ]['parent'], $stored, true );
		}

		return in_array( $tag, $stored, true );
	}

	/**
	 * Tags to write when materialising "everything on" into an explicit list.
	 *
	 * @param array $registry From element_registry().
	 * @return string[]
	 */
	private static function all_toggleable_tags( $registry ) {
		$tags = array();

		foreach ( $registry as $tag => $row ) {
			if ( '' === $row['parent'] ) {
				$tags[] = $tag;
			}
		}

		return $tags;
	}

	/**
	 * Up to 20 posts (any type, not trashed) whose content uses a shortcode.
	 *
	 * @param string $tag Shortcode tag.
	 * @return array<int, array{id:int,type:string,title:string}>
	 */
	private static function content_using_tag( $tag ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_type, post_title, post_content FROM {$wpdb->posts}
				 WHERE post_status NOT IN ('trash','auto-draft','inherit')
				 AND post_type <> 'revision'
				 AND post_content LIKE %s
				 LIMIT 200",
				'%' . $wpdb->esc_like( '[' . $tag ) . '%'
			)
		);

		$found   = array();
		$pattern = '/\[' . preg_quote( $tag, '/' ) . '(?=[\s\]\/])/';

		foreach ( (array) $rows as $row ) {
			if ( preg_match( $pattern, $row->post_content ) ) {
				$found[] = array(
					'id'    => (int) $row->ID,
					'type'  => (string) $row->post_type,
					'title' => self::ascii( $row->post_title ),
				);

				if ( count( $found ) >= 20 ) {
					break;
				}
			}
		}

		return $found;
	}

	/* -----------------------------------------------------------------
	 * fdj/avada-element-schema
	 * ----------------------------------------------------------------- */

	/**
	 * Real attribute names for one element.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function execute_element_schema( $input = array() ) {
		$tag = isset( $input['tag'] ) ? trim( (string) $input['tag'] ) : '';

		if ( '' === $tag ) {
			return new WP_Error( 'fdj_no_tag', 'tag is required, e.g. "fusion_title".' );
		}

		$map = self::element_map();

		if ( ! isset( $map[ $tag ] ) ) {
			$close = self::suggest( $tag, array_keys( $map ) );

			if ( in_array( $tag, array( 'fusion_builder_container', 'fusion_builder_column', 'fusion_builder_column_inner', 'fusion_builder_row', 'fusion_builder_row_inner' ), true ) ) {
				return new WP_Error(
					'fdj_structural_not_mapped',
					sprintf( '"%s" is not in Avada\'s element map on this site (this Avada version maps it somewhere this ability cannot reach), so its schema is unsupported here. Read its attributes from fusion-builder/shortcodes/ instead.', $tag )
				);
			}

			return new WP_Error(
				'fdj_unknown_element',
				sprintf( '"%s" is not a registered Avada element.%s', $tag, $close ? ' Did you mean ' . implode( ', ', $close ) . '?' : '' )
			);
		}

		$module       = $map[ $tag ];
		$params       = isset( $module['params'] ) && is_array( $module['params'] ) ? $module['params'] : array();
		$with_desc    = ! empty( $input['include_descriptions'] );
		$search       = isset( $input['search'] ) ? strtolower( trim( (string) $input['search'] ) ) : '';

		// Outside wp-admin Avada maps params raw: placeholder entries such as
		// fusion_margin_placeholder have not been expanded yet. Use Avada's own
		// filter for that, exactly as fusion_builder_map() does in admin.
		if ( ! self::params_processed( $params ) ) {
			try {
				$expanded = apply_filters( 'fusion_builder_element_params', $params, $tag );
				if ( is_array( $expanded ) ) {
					$params = $expanded;
				}
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}

		$defaults   = isset( $module['defaults'] ) && is_array( $module['defaults'] ) ? $module['defaults'] : array();
		$rows       = array();
		$attributes = array();

		foreach ( $params as $param ) {
			if ( ! is_array( $param ) || empty( $param['param_name'] ) ) {
				continue;
			}

			$row = self::describe_param( $param, $with_desc );

			foreach ( $row['attributes'] as $att ) {
				$attributes[ $att ] = true;
			}
			foreach ( $row['responsive'] as $atts ) {
				foreach ( $atts as $att ) {
					$attributes[ $att ] = true;
				}
			}
			foreach ( $row['states'] as $atts ) {
				foreach ( $atts as $att ) {
					$attributes[ $att ] = true;
				}
			}

			$rows[] = $row;
		}

		$from_params   = array_keys( $attributes );
		$from_defaults = array_map( 'strval', array_keys( $defaults ) );
		$all           = array_values( array_unique( array_merge( $from_params, $from_defaults ) ) );
		sort( $all );

		if ( '' !== $search ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $search ) {
						$hay = strtolower( $row['param'] . ' ' . $row['heading'] . ' ' . $row['group'] . ' ' . wp_json_encode( array( $row['attributes'], $row['responsive'], $row['states'] ) ) );
						return false !== strpos( $hay, $search );
					}
				)
			);
			$all  = array_values(
				array_filter(
					$all,
					function ( $att ) use ( $search ) {
						return false !== strpos( strtolower( $att ), $search );
					}
				)
			);
		}

		$resolved = array();
		foreach ( $all as $att ) {
			if ( array_key_exists( $att, $defaults ) ) {
				$resolved[ $att ] = self::ascii_deep( $defaults[ $att ] );
			}
		}

		$registry = self::element_registry();
		$settings = get_option( self::BUILDER_OPTION, array() );
		$stored   = ( is_array( $settings ) && isset( $settings['fusion_elements'] ) && is_array( $settings['fusion_elements'] ) ) ? array_values( $settings['fusion_elements'] ) : null;

		return array(
			'tag'                => $tag,
			'name'               => self::ascii( isset( $module['name'] ) ? $module['name'] : $tag ),
			'enabled'            => isset( $registry[ $tag ] ) ? self::element_enabled( $tag, $registry, $stored ) : true,
			'attribute_count'    => count( $all ),
			'attributes'         => $all,
			'not_in_defaults'    => $defaults ? array_values( array_intersect( $all, array_diff( $from_params, $from_defaults ) ) ) : array(),
			'defaults_available' => ! empty( $defaults ),
			'defaults'           => $resolved,
			'params'             => $rows,
			'note'               => $defaults ? 'attributes = every control-derived name plus every key the element parses (its defaults). not_in_defaults: names from controls the element does not list in its defaults; verify those by their rendered --awb-* CSS var before relying on them.' : 'Element defaults are unavailable (the element is disabled, so its class is not loaded); names come from its controls only.',
		);
	}

	/**
	 * Whether params are already keyed by param_name (wp-admin processing ran).
	 *
	 * @param array $params Element params.
	 * @return bool
	 */
	private static function params_processed( $params ) {
		if ( empty( $params ) ) {
			return true;
		}

		foreach ( $params as $key => $param ) {
			if ( ! is_string( $key ) || ! is_array( $param ) || ! isset( $param['param_name'] ) || $param['param_name'] !== $key ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * One control, with the attribute names it really writes.
	 *
	 * Mirrors Fusion_Builder_Element_Helper::add_responsive_params() and
	 * add_states_params(): responsive copies are param_name + "_" + state
	 * (dimension sub-keys get the suffix individually), hover states use the
	 * state's own param_name or param_name + "_" + state key.
	 *
	 * @param array $param     Raw Avada param.
	 * @param bool  $with_desc Include help text.
	 * @return array
	 */
	private static function describe_param( $param, $with_desc ) {
		$name  = (string) $param['param_name'];
		$type  = isset( $param['type'] ) ? (string) $param['type'] : '';
		$value = isset( $param['value'] ) ? $param['value'] : null;

		$attributes = self::param_attributes( $param );
		$choices    = null;

		if ( is_array( $value ) && ! in_array( $type, array( 'dimension', 'typography' ), true ) ) {
			$choices = array();
			foreach ( $value as $k => $label ) {
				$choices[ (string) $k ] = self::ascii( is_scalar( $label ) ? (string) $label : wp_json_encode( $label ) );
			}
		}

		if ( array_key_exists( 'default', $param ) ) {
			$default = $param['default'];
		} elseif ( is_scalar( $value ) ) {
			$default = $value;
		} else {
			$default = null;
		}

		// Responsive copies. A param already expanded (wp-admin context) carries
		// responsive.state itself and is reported as its own row.
		$responsive = array();
		$device     = '';

		if ( isset( $param['responsive']['state'] ) ) {
			$device = (string) $param['responsive']['state'];
		} elseif ( isset( $param['responsive'] ) && is_array( $param['responsive'] ) ) {
			$args   = $param['responsive'];
			$states = isset( $args['additional_states'] ) && is_array( $args['additional_states'] ) ? $args['additional_states'] : array( 'medium', 'small' );

			foreach ( $states as $state ) {
				$state = (string) $state;

				if ( 'dimension' === $type && is_array( $value ) ) {
					$responsive[ $state ] = array_map(
						function ( $att ) use ( $state ) {
							return $att . '_' . $state;
						},
						array_keys( $value )
					);
				} elseif ( 'typography' === $type ) {
					$state_param = $param;
					if ( isset( $args['values'][ $state ] ) && is_array( $args['values'][ $state ] ) ) {
						$state_param['choices'] = $args['values'][ $state ];
					} else {
						$state_param['choices'] = array();
						foreach ( isset( $param['choices'] ) && is_array( $param['choices'] ) ? $param['choices'] : array() as $prop => $att ) {
							if ( 'font-family' !== $prop && is_string( $att ) ) {
								$state_param['choices'][ $prop ] = $att . '_' . $state;
							}
						}
					}
					$responsive[ $state ] = self::param_attributes( $state_param );
				} else {
					$responsive[ $state ] = array( $name . '_' . $state );
				}
			}

			if ( ! empty( $args['exclude_main_state'] ) ) {
				$attributes = array();
			}
		}

		// Hover and other states.
		$states_out = array();

		if ( isset( $param['states'] ) && is_array( $param['states'] ) ) {
			foreach ( $param['states'] as $key => $state ) {
				if ( 'exclude_main_state' === $key || ! is_array( $state ) ) {
					continue;
				}

				$state_name             = isset( $state['param_name'] ) ? (string) $state['param_name'] : $name . '_' . $key;
				$states_out[ $key ]     = array( $state_name );
				$responsive_for_states  = isset( $param['responsive']['additional_states'] ) && is_array( $param['responsive']['additional_states'] ) ? $param['responsive']['additional_states'] : array();

				foreach ( $responsive_for_states as $rstate ) {
					$states_out[ $key ][] = str_replace( $key, $rstate . '_' . $key, $state_name );
				}
			}
		}

		$row = array(
			'param'      => $name,
			'type'       => $type,
			'heading'    => self::ascii( isset( $param['heading'] ) ? $param['heading'] : '' ),
			'group'      => self::ascii( isset( $param['group'] ) ? $param['group'] : '' ),
			'default'    => self::ascii_deep( $default ),
			'attributes' => $attributes,
			'responsive' => $responsive,
			'states'     => $states_out,
		);

		if ( '' !== $device ) {
			$row['device'] = $device;
		}

		if ( null !== $choices ) {
			$row['choices'] = $choices;
		}

		if ( 'typography' === $type && isset( $param['choices'] ) && is_array( $param['choices'] ) ) {
			$row['typography_map'] = self::ascii_deep( $param['choices'] );
		}

		if ( ! empty( $param['dependency'] ) && is_array( $param['dependency'] ) ) {
			$deps = array();
			foreach ( $param['dependency'] as $dep ) {
				if ( is_array( $dep ) && isset( $dep['element'] ) ) {
					$deps[] = $dep['element'] . ' ' . ( isset( $dep['operator'] ) ? $dep['operator'] : '==' ) . ' ' . ( isset( $dep['value'] ) && is_scalar( $dep['value'] ) ? $dep['value'] : '' );
				}
			}
			if ( $deps ) {
				$row['shown_when'] = self::ascii_deep( $deps );
			}
		}

		if ( $with_desc && ! empty( $param['description'] ) ) {
			$row['description'] = self::ascii( $param['description'] );
		}

		return $row;
	}

	/**
	 * Shortcode attribute names a single control writes.
	 *
	 * @param array $param Avada param.
	 * @return string[]
	 */
	private static function param_attributes( $param ) {
		$name  = (string) $param['param_name'];
		$type  = isset( $param['type'] ) ? (string) $param['type'] : '';
		$value = isset( $param['value'] ) ? $param['value'] : null;

		// Typography: the control itself is not stored; each property maps to
		// its own attribute, and font-family X becomes
		// fusion_font_family_X + fusion_font_variant_X.
		if ( 'typography' === $type ) {
			$atts = array();
			foreach ( isset( $param['choices'] ) && is_array( $param['choices'] ) ? $param['choices'] : array() as $prop => $att ) {
				if ( ! is_string( $att ) || '' === $att ) {
					continue;
				}
				if ( 'font-family' === $prop ) {
					$atts[] = 'fusion_font_family_' . $att;
					$atts[] = 'fusion_font_variant_' . $att;
				} else {
					$atts[] = $att;
				}
			}
			return $atts;
		}

		// Dimension: one attribute per sub-key (margin_top, margin_bottom...).
		if ( 'dimension' === $type && is_array( $value ) ) {
			return array_map( 'strval', array_keys( $value ) );
		}

		if ( ! empty( $param['remove_from_atts'] ) ) {
			return array();
		}

		return array( $name );
	}

	/* -----------------------------------------------------------------
	 * fdj/avada-options
	 * ----------------------------------------------------------------- */

	/**
	 * Get, set or search Global Options.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function execute_options( $input = array() ) {
		$action = isset( $input['action'] ) ? (string) $input['action'] : 'get';

		if ( ! in_array( $action, array( 'get', 'set', 'schema' ), true ) ) {
			return new WP_Error( 'fdj_bad_action', 'action must be get, set or schema.' );
		}

		$option_name = self::options_name();

		if ( 0 !== strpos( $option_name, 'fusion_options' ) ) {
			return new WP_Error( 'fdj_option_not_allowed', sprintf( 'Refused: Avada reports its options live in "%s", outside the allowed fusion_options prefix.', $option_name ) );
		}

		$fields = self::option_fields();

		if ( 'schema' === $action ) {
			return self::options_schema( $input, $fields, $option_name );
		}

		$stored = get_option( $option_name, array() );
		$stored = is_array( $stored ) ? $stored : array();

		if ( 'get' === $action ) {
			$paths = self::normalize_paths( isset( $input['paths'] ) ? $input['paths'] : array() );

			if ( empty( $paths ) ) {
				return new WP_Error( 'fdj_no_paths', 'Pass "paths", e.g. [["primary_color"],["h1_typography","font-size"]]. Use action "schema" to find key names.' );
			}

			$values = array();
			foreach ( $paths as $path ) {
				$values[] = self::read_path( $stored, $fields, $path );
			}

			return array(
				'action'      => 'get',
				'option_name' => $option_name,
				'values'      => $values,
			);
		}

		// set.
		$changes = isset( $input['changes'] ) && is_array( $input['changes'] ) ? $input['changes'] : array();

		if ( empty( $changes ) ) {
			return new WP_Error( 'fdj_no_changes', 'Pass "changes": a list of {"path": [...], "value": ...}.' );
		}

		$allow_unknown = ! empty( $input['allow_unknown_key'] );
		$new           = $stored;
		$report        = array();

		// Validate everything before touching anything.
		foreach ( $changes as $i => $change ) {
			$change = self::to_array( $change );
			$path   = self::normalize_paths( array( isset( $change['path'] ) ? $change['path'] : array() ) );
			$path   = $path ? $path[0] : array();

			if ( empty( $path ) ) {
				return new WP_Error( 'fdj_bad_path', sprintf( 'Refused, nothing changed: change %d has an empty path.', $i ) );
			}

			if ( ! array_key_exists( 'value', $change ) ) {
				return new WP_Error( 'fdj_no_value', sprintf( 'Refused, nothing changed: change %d has no value.', $i ) );
			}

			if ( ! isset( $fields[ $path[0] ] ) && ! array_key_exists( $path[0], $stored ) && ! $allow_unknown ) {
				$close = self::suggest( $path[0], array_keys( $fields ) );

				return new WP_Error(
					'fdj_unknown_option_key',
					sprintf(
						'Refused, nothing changed: "%s" is not an Avada Global Option on this site.%s Use action "schema" with a search to find the key, or pass allow_unknown_key if you have proven Avada reads it.',
						$path[0],
						$close ? ' Did you mean ' . implode( ', ', $close ) . '?' : ''
					)
				);
			}

			$before = self::read_path( $stored, $fields, $path );
			$value  = self::normalize_value( $change['value'] );
			$result = self::write_path( $new, $path, $value );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$report[] = array(
				'path'          => $path,
				'label'         => $before['label'],
				'before'        => $before['value'],
				'before_source' => $before['source'],
				'after'         => self::ascii_deep( $value ),
				'_after_raw'    => $value,
			);
		}

		if ( ! empty( $input['dry_run'] ) ) {
			return array(
				'action'      => 'set',
				'option_name' => $option_name,
				'dry_run'     => true,
				'changes'     => self::strip_raw( $report ),
				'verified'    => false,
			);
		}

		// One write for every change.
		update_option( $option_name, $new );

		$fresh    = self::read_option_from_db( $option_name );
		$fresh    = is_array( $fresh ) ? $fresh : array();
		$verified = true;

		foreach ( $report as $i => $row ) {
			$found = self::lookup( $fresh, $row['path'] );
			$ok    = $found['exists'] && self::same_value( $found['value'], $row['_after_raw'] );

			$report[ $i ]['verified'] = $ok;
			$verified                 = $verified && $ok;
		}

		if ( class_exists( 'Fusion_Settings' ) && method_exists( 'Fusion_Settings', 'get_instance' ) ) {
			try {
				$instance = Fusion_Settings::get_instance();
				if ( method_exists( $instance, 'reset_all_options' ) ) {
					$instance->reset_all_options();
				}
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}

		$reset = FDJ_MCP_Abilities::execute_avada_reset_caches();

		return array(
			'action'       => 'set',
			'option_name'  => $option_name,
			'dry_run'      => false,
			'changes'      => self::strip_raw( $report ),
			'verified'     => $verified,
			'caches_reset' => $reset,
		);
	}

	/**
	 * Search the options schema, or list sections.
	 *
	 * @param array  $input       Ability input.
	 * @param array  $fields      From option_fields().
	 * @param string $option_name Live option name.
	 * @return array
	 */
	private static function options_schema( $input, $fields, $option_name ) {
		$search  = isset( $input['search'] ) ? strtolower( trim( (string) $input['search'] ) ) : '';
		$section = isset( $input['section'] ) ? strtolower( trim( (string) $input['section'] ) ) : '';
		$limit   = isset( $input['limit'] ) ? max( 1, min( self::MAX_SCHEMA_ROWS, (int) $input['limit'] ) ) : 50;
		$offset  = isset( $input['offset'] ) ? max( 0, (int) $input['offset'] ) : 0;
		$places  = self::option_places();
		$stored  = get_option( $option_name, array() );
		$stored  = is_array( $stored ) ? $stored : array();

		if ( '' === $search && '' === $section ) {
			$sections = array();
			foreach ( $fields as $key => $field ) {
				$place = isset( $places[ $key ] ) ? $places[ $key ] : array( 'section_id' => 'other', 'section' => 'Other', 'subsection' => '' );
				$id    = $place['section_id'];
				if ( ! isset( $sections[ $id ] ) ) {
					$sections[ $id ] = array(
						'id'          => $id,
						'label'       => $place['section'],
						'field_count' => 0,
					);
				}
				$sections[ $id ]['field_count']++;
			}

			return array(
				'action'      => 'schema',
				'option_name' => $option_name,
				'field_count' => count( $fields ),
				'saved_count' => count( $stored ),
				'sections'    => array_values( $sections ),
				'note'        => 'Pass search (key, label or section text) or section to list fields.',
			);
		}

		$terms   = '' === $search ? array() : preg_split( '/\s+/', $search );
		$matches = array();

		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$ftype = isset( $field['type'] ) ? (string) $field['type'] : '';
			if ( in_array( $ftype, array( 'info', 'custom', 'sub-section', 'accordion' ), true ) ) {
				continue;
			}

			$place = isset( $places[ $key ] ) ? $places[ $key ] : array( 'section_id' => 'other', 'section' => 'Other', 'subsection' => '' );
			$label = self::ascii( isset( $field['label'] ) ? $field['label'] : '' );

			if ( '' !== $section && $section !== strtolower( $place['section_id'] ) && $section !== strtolower( $place['section'] ) ) {
				continue;
			}

			if ( $terms ) {
				$hay = strtolower( $key . ' ' . str_replace( '_', ' ', $key ) . ' ' . $label . ' ' . $place['section'] . ' ' . $place['subsection'] );
				$hit = true;
				foreach ( $terms as $term ) {
					if ( false === strpos( $hay, $term ) ) {
						$hit = false;
						break;
					}
				}
				if ( ! $hit ) {
					continue;
				}
			}

			$row = array(
				'key'        => (string) $key,
				'label'      => $label,
				'type'       => $ftype,
				'section'    => $place['section'],
				'subsection' => $place['subsection'],
				'default'    => self::ascii_deep( isset( $field['default'] ) ? $field['default'] : null ),
				'saved'      => array_key_exists( $key, $stored ),
			);

			if ( isset( $field['choices'] ) && is_array( $field['choices'] ) ) {
				$row['choices'] = self::ascii_deep( $field['choices'] );
			}

			$matches[] = $row;
		}

		return array(
			'action'      => 'schema',
			'option_name' => $option_name,
			'total'       => count( $matches ),
			'offset'      => $offset,
			'fields'      => array_slice( $matches, $offset, $limit ),
		);
	}

	/**
	 * Avada's live option name (multilingual sites use a per-language copy).
	 *
	 * @return string
	 */
	private static function options_name() {
		if ( class_exists( 'Fusion_Settings' ) && method_exists( 'Fusion_Settings', 'get_option_name' ) ) {
			try {
				$name = Fusion_Settings::get_option_name();
				if ( is_string( $name ) && '' !== $name ) {
					return $name;
				}
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}

		return 'fusion_options';
	}

	/**
	 * Every Global Option field Avada defines, keyed by option key.
	 *
	 * The fusion_settings_all_fields filter is the list Avada itself uses for
	 * defaults (Fusion_Settings::get_default), so anything a future Avada adds
	 * appears here with no change to this plugin.
	 *
	 * @return array<string, array>
	 */
	private static function option_fields() {
		$fields = array();

		try {
			$fields = apply_filters( 'fusion_settings_all_fields', array() );
		} catch ( Throwable $e ) {
			unset( $e );
		}

		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * Section and sub-section label for each option key, where Avada exposes it.
	 *
	 * @return array<string, array{section_id:string,section:string,subsection:string}>
	 */
	private static function option_places() {
		$places = array();

		if ( ! class_exists( 'Avada_Options' ) || ! method_exists( 'Avada_Options', 'get_instance' ) ) {
			return $places;
		}

		try {
			$sections = Avada_Options::get_instance()->sections;
		} catch ( Throwable $e ) {
			return $places;
		}

		foreach ( (array) $sections as $section_id => $section ) {
			if ( ! is_array( $section ) || empty( $section['fields'] ) || ! is_array( $section['fields'] ) ) {
				continue;
			}

			$section_label = self::ascii( isset( $section['label'] ) ? $section['label'] : $section_id );
			$section_key   = isset( $section['id'] ) ? (string) $section['id'] : (string) $section_id;

			foreach ( $section['fields'] as $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}

				$ftype = isset( $field['type'] ) ? $field['type'] : '';

				if ( in_array( $ftype, array( 'sub-section', 'accordion' ), true ) && ! empty( $field['fields'] ) && is_array( $field['fields'] ) ) {
					$sub_label = self::ascii( isset( $field['label'] ) ? $field['label'] : '' );
					foreach ( $field['fields'] as $sub ) {
						if ( is_array( $sub ) && isset( $sub['id'] ) ) {
							$places[ (string) $sub['id'] ] = array(
								'section_id' => $section_key,
								'section'    => $section_label,
								'subsection' => $sub_label,
							);
						}
					}
				} elseif ( isset( $field['id'] ) ) {
					$places[ (string) $field['id'] ] = array(
						'section_id' => $section_key,
						'section'    => $section_label,
						'subsection' => '',
					);
				}
			}
		}

		return $places;
	}

	/**
	 * Value at a path: saved if present, otherwise Avada's default.
	 *
	 * @param array    $stored Saved options.
	 * @param array    $fields From option_fields().
	 * @param string[] $path   Keys.
	 * @return array
	 */
	private static function read_path( $stored, $fields, $path ) {
		$key   = $path[0];
		$label = isset( $fields[ $key ]['label'] ) ? self::ascii( $fields[ $key ]['label'] ) : '';
		$saved = self::lookup( $stored, $path );

		if ( $saved['exists'] ) {
			return array(
				'path'   => $path,
				'label'  => $label,
				'value'  => self::ascii_deep( $saved['value'] ),
				'source' => 'saved',
			);
		}

		if ( isset( $fields[ $key ] ) && is_array( $fields[ $key ] ) && array_key_exists( 'default', $fields[ $key ] ) ) {
			$default = self::lookup( array( $key => $fields[ $key ]['default'] ), $path );

			return array(
				'path'   => $path,
				'label'  => $label,
				'value'  => $default['exists'] ? self::ascii_deep( $default['value'] ) : null,
				'source' => $default['exists'] ? 'default' : 'unset',
			);
		}

		return array(
			'path'   => $path,
			'label'  => $label,
			'value'  => null,
			'source' => isset( $fields[ $key ] ) ? 'unset' : 'unknown_key',
		);
	}

	/**
	 * Navigate an array by path.
	 *
	 * @param mixed    $data Array to search.
	 * @param string[] $path Keys.
	 * @return array{exists:bool,value:mixed}
	 */
	private static function lookup( $data, $path ) {
		foreach ( $path as $key ) {
			if ( ! is_array( $data ) || ! array_key_exists( $key, $data ) ) {
				return array(
					'exists' => false,
					'value'  => null,
				);
			}
			$data = $data[ $key ];
		}

		return array(
			'exists' => true,
			'value'  => $data,
		);
	}

	/**
	 * Set a value at a path, creating missing keys.
	 *
	 * @param array    $data  Array to change (by reference).
	 * @param string[] $path  Keys.
	 * @param mixed    $value Value.
	 * @return true|WP_Error
	 */
	private static function write_path( &$data, $path, $value ) {
		$cursor = &$data;
		$last   = array_pop( $path );

		foreach ( $path as $key ) {
			if ( array_key_exists( $key, $cursor ) && ! is_array( $cursor[ $key ] ) ) {
				unset( $cursor );

				return new WP_Error(
					'fdj_path_blocked',
					sprintf( 'Refused, nothing changed: "%s" holds a single value, so the path cannot continue through it. Write the whole key instead.', $key )
				);
			}

			if ( ! array_key_exists( $key, $cursor ) ) {
				$cursor[ $key ] = array();
			}

			$cursor = &$cursor[ $key ];
		}

		$cursor[ $last ] = $value;
		unset( $cursor );

		return true;
	}

	/**
	 * Paths as arrays of strings. Accepts ["a","b"] or "a/b" for each path.
	 *
	 * @param mixed $paths Raw input.
	 * @return array<int, string[]>
	 */
	private static function normalize_paths( $paths ) {
		$out = array();

		foreach ( (array) $paths as $path ) {
			$path = self::to_array( $path );

			if ( is_string( $path ) ) {
				$path = explode( '/', $path );
			}

			if ( ! is_array( $path ) ) {
				continue;
			}

			$path = array_values( array_filter( array_map( 'strval', $path ), 'strlen' ) );

			if ( $path ) {
				$out[] = $path;
			}
		}

		return $out;
	}

	/**
	 * JSON objects arrive as stdClass; options are stored as nested arrays.
	 *
	 * @param mixed $value Decoded value.
	 * @return mixed
	 */
	private static function normalize_value( $value ) {
		$value = self::to_array( $value );

		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = self::normalize_value( $v );
			}
		}

		return $value;
	}

	/**
	 * Cast a stdClass to an array, leaving everything else alone.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function to_array( $value ) {
		return $value instanceof stdClass ? (array) $value : $value;
	}

	/**
	 * Whether a read-back value matches what was written.
	 *
	 * Serialization keeps types, but a numeric string and a number are the
	 * same setting to Avada, so compare scalars loosely and arrays by JSON.
	 *
	 * @param mixed $a Read back.
	 * @param mixed $b Written.
	 * @return bool
	 */
	private static function same_value( $a, $b ) {
		if ( is_scalar( $a ) && is_scalar( $b ) ) {
			return (string) $a === (string) $b;
		}

		return wp_json_encode( $a ) === wp_json_encode( $b );
	}

	/**
	 * Drop internal keys from a change report.
	 *
	 * @param array $report Rows.
	 * @return array
	 */
	private static function strip_raw( $report ) {
		foreach ( $report as $i => $row ) {
			unset( $report[ $i ]['_after_raw'] );
		}

		return $report;
	}

	/* -----------------------------------------------------------------
	 * Shared helpers
	 * ----------------------------------------------------------------- */

	/**
	 * Read an option straight from the database, bypassing every cache.
	 *
	 * @param string $name Option name.
	 * @return mixed
	 */
	private static function read_option_from_db( $name ) {
		global $wpdb;

		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );

		return null === $raw ? null : maybe_unserialize( $raw );
	}

	/**
	 * Up to three close matches for a misspelled name.
	 *
	 * @param string   $needle     What was asked for.
	 * @param string[] $candidates Valid names.
	 * @return string[]
	 */
	private static function suggest( $needle, $candidates ) {
		$needle = strtolower( (string) $needle );
		$scored = array();

		foreach ( $candidates as $candidate ) {
			$candidate = (string) $candidate;
			$lower     = strtolower( $candidate );

			if ( '' !== $needle && ( false !== strpos( $lower, $needle ) || false !== strpos( $needle, $lower ) ) ) {
				$scored[ $candidate ] = 0;
				continue;
			}

			$distance = levenshtein( substr( $needle, 0, 255 ), substr( $lower, 0, 255 ) );

			if ( $distance <= max( 2, (int) floor( strlen( $needle ) / 3 ) ) ) {
				$scored[ $candidate ] = $distance;
			}
		}

		asort( $scored );

		return array_slice( array_keys( $scored ), 0, 3 );
	}

	/**
	 * Plain ASCII text: tags stripped, entities decoded, accents folded.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	private static function ascii( $text ) {
		if ( ! is_scalar( $text ) ) {
			return '';
		}

		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
		$text = remove_accents( $text );
		$text = preg_replace( '/[^\x20-\x7E]/', '', $text );

		return trim( preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * ascii() applied to every string inside a value; other scalars untouched.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function ascii_deep( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_string( $k ) ? self::ascii( $k ) : $k ] = self::ascii_deep( $v );
			}
			return $out;
		}

		if ( is_string( $value ) ) {
			// Values (colors, sizes, CSS) are kept as written apart from
			// non-ASCII bytes; only labels get tags stripped.
			return preg_replace( '/[^\x09\x0A\x0D\x20-\x7E]/', '', remove_accents( $value ) );
		}

		return $value;
	}
}
