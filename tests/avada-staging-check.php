<?php
/**
 * Staging checks for the Avada control abilities (1.12.0).
 *
 * Not shipped (tests/ is export-ignored). Run on a STAGING site with Avada,
 * one step per WP-CLI call, because Pressable cuts output at ~500 characters
 * and each step needs a fresh PHP process to see what Avada loads at boot:
 *
 *   wp eval '$GLOBALS["fdj_step"]="schema"; require "<path>/tests/avada-staging-check.php";'
 *
 * Steps: registry, schema, unknown, optget, disable, check, enable, optset.
 * Loads the plugin from this checkout if it is not already active.
 *
 * @package fdj-wp-abilities
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'FDJ_MCP_Avada' ) ) {
	require_once dirname( __DIR__ ) . '/fdj-wp-abilities.php';
}

$fdj_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( $fdj_admins ? (int) $fdj_admins[0] : 0 );

$fdj_step = isset( $GLOBALS['fdj_step'] ) ? $GLOBALS['fdj_step'] : 'registry';
$fdj_out  = array( 'step' => $fdj_step );

/**
 * Short error/OK summary of an ability result.
 *
 * @param mixed $r Result.
 * @return string
 */
function fdj_t_res( $r ) {
	return is_wp_error( $r ) ? 'ERR:' . $r->get_error_code() : 'OK';
}

switch ( $fdj_step ) {

	case 'registry':
		$r = FDJ_MCP_Avada::execute_elements( array( 'action' => 'list' ) );
		$h = FDJ_MCP_Avada::execute_elements( array( 'action' => 'list', 'include_hidden' => true ) );
		$t = wp_list_pluck( $h['elements'], 'enabled', 'tag' );

		$fdj_out += array(
			'cap'       => FDJ_MCP_Avada::can_manage(),
			'visible'   => count( $r['elements'] ),
			'all'       => count( $h['elements'] ),
			'all_on'    => $r['all_enabled'],
			'off'       => $r['disabled_count'],
			'checklist' => isset( $t['fusion_checklist'] ) ? $t['fusion_checklist'] : 'missing',
			'code'      => isset( $t['fusion_code'] ) ? $t['fusion_code'] : 'missing',
			'container' => isset( $t['fusion_builder_container'] ),
			'column'    => isset( $t['fusion_builder_column'] ),
		);
		break;

	case 'schema':
		$s = FDJ_MCP_Avada::execute_element_schema( array( 'tag' => 'fusion_title' ) );
		$c = FDJ_MCP_Avada::execute_element_schema( array( 'tag' => 'fusion_builder_container' ) );
		$b = FDJ_MCP_Avada::execute_element_schema( array( 'tag' => 'fusion_button', 'search' => 'hover' ) );

		$fdj_out += array(
			'title'          => fdj_t_res( $s ),
			'title_n'        => is_array( $s ) ? $s['attribute_count'] : 0,
			'font_size'      => is_array( $s ) && in_array( 'font_size', $s['attributes'], true ),
			'mb_small'       => is_array( $s ) && in_array( 'margin_bottom_small', $s['attributes'], true ),
			'font_family'    => is_array( $s ) && in_array( 'fusion_font_family_title_font', $s['attributes'], true ),
			'not_in_default' => is_array( $s ) ? count( $s['not_in_defaults'] ) : -1,
			'container'      => fdj_t_res( $c ),
			'container_n'    => is_array( $c ) ? $c['attribute_count'] : 0,
			'btn_hover'      => is_array( $b ) ? implode( ',', array_slice( $b['attributes'], 0, 4 ) ) : fdj_t_res( $b ),
		);
		break;

	case 'unknown':
		$u = FDJ_MCP_Avada::execute_elements( array( 'action' => 'enable', 'tags' => array( 'fusion_checklst' ) ) );
		$k = FDJ_MCP_Avada::execute_options( array( 'action' => 'set', 'dry_run' => true, 'changes' => array( array( 'path' => array( 'primary_colour' ), 'value' => '#000' ) ) ) );
		$e = FDJ_MCP_Avada::execute_element_schema( array( 'tag' => 'fusion_titel' ) );

		$fdj_out += array(
			'element'     => fdj_t_res( $u ),
			'element_msg' => is_wp_error( $u ) ? substr( $u->get_error_message(), 0, 120 ) : '',
			'option'      => fdj_t_res( $k ),
			'schema'      => fdj_t_res( $e ),
		);
		break;

	case 'optget':
		// A key that was never saved, with a scalar default: dry_run must
		// show the default as "before".
		$name   = 'fusion_options';
		$stored = get_option( $name, array() );
		$fields = apply_filters( 'fusion_settings_all_fields', array() );
		$pick   = '';
		foreach ( array( 'main_padding', 'primary_color', 'site_width', 'body_typography' ) as $candidate ) {
			if ( ! array_key_exists( $candidate, (array) $stored ) && isset( $fields[ $candidate ]['default'] ) ) {
				$pick = $candidate;
				break;
			}
		}
		if ( '' === $pick ) {
			foreach ( $fields as $key => $f ) {
				if ( ! array_key_exists( $key, (array) $stored ) && isset( $f['default'] ) && is_scalar( $f['default'] ) && '' !== $f['default'] ) {
					$pick = $key;
					break;
				}
			}
		}

		$path = is_array( $fields[ $pick ]['default'] ) ? array( $pick, (string) key( $fields[ $pick ]['default'] ) ) : array( $pick );
		$g    = FDJ_MCP_Avada::execute_options( array( 'action' => 'get', 'paths' => array( $path ) ) );
		$d    = FDJ_MCP_Avada::execute_options( array( 'action' => 'set', 'dry_run' => true, 'changes' => array( array( 'path' => $path, 'value' => 'x' ) ) ) );
		$sc   = FDJ_MCP_Avada::execute_options( array( 'action' => 'schema', 'search' => 'primary color' ) );

		$fdj_out += array(
			'path'          => implode( '/', $path ),
			'get_source'    => $g['values'][0]['source'],
			'get_value'     => $g['values'][0]['value'],
			'dry_before'    => is_array( $d ) ? $d['changes'][0]['before'] : fdj_t_res( $d ),
			'dry_source'    => is_array( $d ) ? $d['changes'][0]['before_source'] : '',
			'still_unsaved' => ! array_key_exists( $pick, (array) get_option( $name, array() ) ),
			'schema_hit'    => is_array( $sc ) ? $sc['total'] . ':' . ( $sc['fields'] ? $sc['fields'][0]['key'] : '-' ) : fdj_t_res( $sc ),
		);
		break;

	case 'disable':
		$post_id = (int) get_option( 'fdj_avada_check_post', 0 );
		if ( ! $post_id || ! get_post( $post_id ) ) {
			$post_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => 'FDJ Avada abilities check (staging, safe to trash)',
					'post_content' => '[fusion_checklist][fusion_li_item]One[/fusion_li_item][/fusion_checklist]',
				)
			);
			update_option( 'fdj_avada_check_post', $post_id, false );
		}

		$refused = FDJ_MCP_Avada::execute_elements( array( 'action' => 'disable', 'tags' => array( 'fusion_checklist' ) ) );
		$dry     = FDJ_MCP_Avada::execute_elements( array( 'action' => 'disable', 'tags' => array( 'fusion_checklist' ), 'dry_run' => true ) );
		$done    = FDJ_MCP_Avada::execute_elements( array( 'action' => 'disable', 'tags' => array( 'fusion_checklist' ), 'allow_in_use' => true ) );

		$fdj_out += array(
			'post'      => $post_id,
			'refused'   => fdj_t_res( $refused ),
			'dry'       => is_array( $dry ) ? ( $dry['changes'][0]['before'] ? 'on' : 'off' ) . '>' . ( $dry['changes'][0]['after'] ? 'on' : 'off' ) . ' in_use=' . count( $dry['changes'][0]['in_use'] ) : fdj_t_res( $dry ),
			'disabled'  => fdj_t_res( $done ),
			'verified'  => is_array( $done ) ? $done['verified'] : false,
			'list_size' => count( (array) get_option( 'fusion_builder_settings' )['fusion_elements'] ),
		);
		break;

	case 'check':
		$html = do_shortcode( '[fusion_checklist][fusion_li_item]One[/fusion_li_item][/fusion_checklist]' );
		$list = FDJ_MCP_Avada::execute_elements( array( 'action' => 'list' ) );
		$map  = wp_list_pluck( $list['elements'], 'enabled', 'tag' );

		$fdj_out += array(
			'listed_on'  => $map['fusion_checklist'],
			'registered' => shortcode_exists( 'fusion_checklist' ),
			'renders'    => false !== strpos( $html, 'fusion-checklist' ),
			'raw'        => false !== strpos( $html, '[fusion_checklist' ),
			'title_on'   => $map['fusion_title'],
		);
		break;

	case 'enable':
		$done = FDJ_MCP_Avada::execute_elements( array( 'action' => 'enable', 'tags' => array( 'fusion_checklist' ) ) );
		$again = FDJ_MCP_Avada::execute_elements( array( 'action' => 'enable', 'tags' => array( 'fusion_checklist' ) ) );

		$fdj_out += array(
			'enabled'  => fdj_t_res( $done ),
			'verified' => is_array( $done ) ? $done['verified'] : false,
			'resets'   => is_array( $done ) ? count( $done['caches_reset']['ran'] ) : 0,
			'again'    => is_array( $again ) ? ( $again['changed'] ? 'changed' : 'noop' ) : fdj_t_res( $again ),
		);
		break;

	case 'optset':
		// Two changes, one write, read back, then put both back.
		$name   = 'fusion_options';
		$before = get_option( $name, array() );
		$g      = FDJ_MCP_Avada::execute_options( array( 'action' => 'get', 'paths' => array( array( 'primary_color' ), array( 'site_width' ) ) ) );
		$orig_a = $g['values'][0]['value'];
		$orig_b = $g['values'][1]['value'];

		$set = FDJ_MCP_Avada::execute_options(
			array(
				'action'  => 'set',
				'changes' => array(
					array( 'path' => array( 'primary_color' ), 'value' => '#123456' ),
					array( 'path' => array( 'site_width' ), 'value' => '1201px' ),
				),
			)
		);
		$check = FDJ_MCP_Avada::execute_options( array( 'action' => 'get', 'paths' => array( array( 'primary_color' ), array( 'site_width' ) ) ) );
		$back  = FDJ_MCP_Avada::execute_options(
			array(
				'action'  => 'set',
				'changes' => array(
					array( 'path' => array( 'primary_color' ), 'value' => $orig_a ),
					array( 'path' => array( 'site_width' ), 'value' => $orig_b ),
				),
			)
		);

		$fdj_out += array(
			'set'      => fdj_t_res( $set ),
			'verified' => is_array( $set ) ? $set['verified'] : false,
			'both'     => $check['values'][0]['value'] . ' ' . $check['values'][1]['value'],
			'restored' => is_array( $back ) && $back['verified'],
			'now'      => implode( ' ', wp_list_pluck( FDJ_MCP_Avada::execute_options( array( 'action' => 'get', 'paths' => array( array( 'primary_color' ), array( 'site_width' ) ) ) )['values'], 'value' ) ),
			'orig'     => $orig_a . ' ' . $orig_b,
			'others'   => count( array_diff_key( (array) $before, array( 'primary_color' => 1, 'site_width' => 1 ) ) ) === count( array_diff_key( (array) get_option( $name ), array( 'primary_color' => 1, 'site_width' => 1 ) ) ),
		);
		break;
}

echo wp_json_encode( $fdj_out );
