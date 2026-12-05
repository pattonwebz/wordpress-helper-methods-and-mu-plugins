<?php
/**
 * Plugin Name: List Block Inline Comma
 * Description: Adds an "Inline, comma separated" block style to the core List block, so a short list reads as a sentence ("Chess, checkers, Go") while staying a real list for assistive technology.
 * Version: 1.0.0
 * Author: William Patton
 *
 * The problem
 * -----------
 * Some lists are really a run of short phrases: the languages a service supports, the tags on
 * an item, the days a program meets. Written as a bulleted list they take up a tall column of
 * mostly empty space. Written as a plain paragraph with commas they lose the list structure, and
 * the next editor has to retype the commas by hand every time an item changes.
 *
 * What this does
 * --------------
 * Registers one block style for core/list, "Inline, comma separated" (is-style-inline-comma).
 * Items flow along the line like a sentence and wrap, with a comma after every item except the
 * last. The markup stays a normal <ul> or <ol> with <li> items, so editors keep the list
 * controls and can add, remove or reorder items without touching any punctuation.
 *
 * - The comma is generated content (CSS ::after), not text in the item, so it is never part of
 *   the saved content and nothing needs retyping when the order changes.
 * - The comma is given an empty alternative text where the browser supports it, so screen
 *   readers do not announce it between items. Browsers without that support may read it, which
 *   sounds like normal punctuation.
 * - Removing the bullets can make Safari with VoiceOver stop treating the element as a list, so
 *   the rendered list gets role="list" and its top-level items role="listitem". The item count
 *   is still announced. Items of a nested list are left alone.
 *
 * Why CSS and not text
 * --------------------
 * Flex layout drops the whitespace between items, so the comma and the gap are the only
 * separation. An inline-block or float approach would leave stray gaps or break the wrapping.
 *
 * Using it
 * --------
 * Drop this file into wp-content/mu-plugins/. In the editor, select the list, open the Block tab
 * of the sidebar, open Styles, and pick "Inline, comma separated". The choice is stored in the
 * block's class name, so it is a database change: on a site with staging and production, repeat
 * it on each list on both. Removing this plugin leaves the lists as plain bulleted lists (the
 * style class stays in the content and does nothing).
 *
 * Keeping it working
 * ------------------
 * The CSS targets the markup core renders for a list (ul/ol.wp-block-list > li). The
 * role="listitem" step needs the WordPress HTML API processor (WordPress 6.4+). On older
 * versions only the list role is added. Rescan a page that uses the style with an accessibility
 * checker after a major WordPress update.
 *
 * @package list-block-inline-comma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The CSS for the style, loaded with the block (front end and editor).
 *
 * The comma is declared twice on purpose: the first declaration is the fallback for browsers
 * that do not understand the "content: <string> / <alt>" syntax, which they would otherwise drop
 * as invalid.
 *
 * @return string
 */
function pw_list_inline_comma_css() {
	return '
.wp-block-list.is-style-inline-comma {
	display: flex;
	flex-wrap: wrap;
	column-gap: .35em;
	list-style: none;
	margin-inline: 0;
	padding-inline-start: 0;
}
.wp-block-list.is-style-inline-comma > li {
	margin-block: 0;
}
.wp-block-list.is-style-inline-comma > li:not(:last-child)::after {
	content: ",";
	content: "," / "";
}';
}

/**
 * Register the List block style.
 */
function pw_list_inline_comma_register_style() {
	register_block_style(
		'core/list',
		array(
			'name'         => 'inline-comma',
			'label'        => __( 'Inline, comma separated', 'list-block-inline-comma' ),
			'inline_style' => pw_list_inline_comma_css(),
		)
	);
}
add_action( 'init', 'pw_list_inline_comma_register_style' );

/**
 * Keep list semantics for assistive technology when the style removes the bullets.
 *
 * @param string $block_content The rendered block HTML.
 * @param array  $block         The parsed block, including its attributes.
 * @return string
 */
function pw_list_inline_comma_render( $block_content, $block ) {
	$class_name = isset( $block['attrs']['className'] ) ? (string) $block['attrs']['className'] : '';
	$classes    = preg_split( '/\s+/', trim( $class_name ) );

	if ( ! in_array( 'is-style-inline-comma', $classes, true ) ) {
		return $block_content;
	}

	$html = new WP_HTML_Tag_Processor( $block_content );
	if ( $html->next_tag() && in_array( $html->get_tag(), array( 'UL', 'OL' ), true ) ) {
		$html->set_attribute( 'role', 'list' );
	}
	$block_content = $html->get_updated_html();

	// Item roles need the HTML Processor (WordPress 6.4+); older versions keep just the list role.
	if ( ! class_exists( 'WP_HTML_Processor' ) ) {
		return $block_content;
	}

	$items = WP_HTML_Processor::create_fragment( $block_content );
	if ( ! $items ) {
		return $block_content;
	}

	$list_depth = 0;
	while ( $items->next_tag() ) {
		$depth = count( $items->get_breadcrumbs() );
		if ( ! $list_depth ) {
			// The first tag is the list itself.
			$list_depth = $depth;
			continue;
		}
		if ( 'LI' === $items->get_tag() && $depth === $list_depth + 1 ) {
			$items->set_attribute( 'role', 'listitem' );
		}
	}

	return $items->get_updated_html();
}
add_filter( 'render_block_core/list', 'pw_list_inline_comma_render', 10, 2 );
