<?php
/**
 * Speed plugins leave the blocks' script as it is. Held back until the visitor first moves (WP Rocket's and
 * LiteSpeed's delay, Jetpack Boost, Cloudflare Rocket Loader), a client's file request, ID check or documents stay
 * blank until then, and a click-to-load form does not load on its first click. Each tool's own way, as maps' plugin
 * found them: attributes on the script tag, and the exclusion filters of SiteGround Optimizer, WP Rocket, LiteSpeed
 * Cache and Autoptimize.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/** The attributes the speed tools read as "leave this script alone". */
const DELTABREEN_SHARE_NO_OPTIMIZE = ' data-no-optimize="1" data-no-minify="1" data-no-defer="1" data-cfasync="false" nowprocket data-jetpack-boost="ignore"';

/**
 * Marks the blocks' script tag for the speed tools that read attributes.
 *
 * @param string $tag    The script's HTML.
 * @param string $handle Its handle.
 * @return string
 */
function deltabreen_share_script_tag( $tag, $handle ) {
	if ( 'deltabreen-share-view' !== $handle ) {
		return $tag;
	}
	return (string) preg_replace( '/<script(?![^>]*\sdata-no-optimize)(?=[\s>])/', '<script' . DELTABREEN_SHARE_NO_OPTIMIZE, $tag );
}

/**
 * What finds the script in an exclusion list: its path under the plugin.
 *
 * @return string[]
 */
function deltabreen_share_script_marks() {
	return array( (string) wp_parse_url( DELTABREEN_SHARE_URL . 'build/view.js', PHP_URL_PATH ) );
}

/**
 * Adds the script's handle to a list of handles (SiteGround Optimizer).
 *
 * @param mixed $handles The handles the tool leaves alone.
 * @return array<int, string>
 */
function deltabreen_share_exclude_handle( $handles ) {
	$handles   = is_array( $handles ) ? $handles : array();
	$handles[] = 'deltabreen-share-view';
	return $handles;
}

/**
 * Adds the script's path to a list of addresses (WP Rocket, LiteSpeed Cache).
 *
 * @param mixed $list The addresses the tool leaves alone.
 * @return array<int, string>
 */
function deltabreen_share_exclude_marks( $list ) {
	return array_merge( is_array( $list ) ? $list : array(), deltabreen_share_script_marks() );
}

/**
 * Adds the script's path to Autoptimize's list, which is one comma-separated line.
 *
 * @param mixed $list The addresses Autoptimize leaves alone.
 * @return string
 */
function deltabreen_share_exclude_autoptimize( $list ) {
	$list = trim( is_string( $list ) ? $list : '' );
	return ( '' === $list ? '' : $list . ', ' ) . implode( ', ', deltabreen_share_script_marks() );
}

add_filter( 'script_loader_tag', 'deltabreen_share_script_tag', 10, 2 );
add_filter( 'sgo_javascript_combine_exclude', 'deltabreen_share_exclude_handle' );
add_filter( 'sgo_js_minify_exclude', 'deltabreen_share_exclude_handle' );
add_filter( 'sgo_js_async_exclude', 'deltabreen_share_exclude_handle' );
add_filter( 'sgo_js_defer_exclude', 'deltabreen_share_exclude_handle' );
add_filter( 'litespeed_optimize_js_excludes', 'deltabreen_share_exclude_marks' );
add_filter( 'litespeed_optm_js_defer_exc', 'deltabreen_share_exclude_marks' );
add_filter( 'litespeed_optm_gm_js_exc', 'deltabreen_share_exclude_marks' );
add_filter( 'rocket_exclude_js', 'deltabreen_share_exclude_marks' );
add_filter( 'rocket_exclude_defer_js', 'deltabreen_share_exclude_marks' );
add_filter( 'rocket_delay_js_exclusions', 'deltabreen_share_exclude_marks' );
add_filter( 'autoptimize_filter_js_exclude', 'deltabreen_share_exclude_autoptimize' );
