<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['htl_test_options']       = array();
$GLOBALS['htl_test_post_types']    = array();
$GLOBALS['htl_test_post_statuses'] = array();
$GLOBALS['htl_test_conditions']    = array();
$GLOBALS['htl_test_taxonomies']    = array();

require_once __DIR__ . '/class-wp-post.php';

require_once __DIR__ . '/class-wp-query.php';

function add_action() {}
function add_filter( $hook, $callback ) {
	if ( 'do_shortcode_tag' === $hook ) {
		$GLOBALS['htl_test_shortcode_filter'] = $callback;
	}
}
function has_filter( $hook ) {
	return ! empty( $GLOBALS['htl_test_filters'][ $hook ] );
}
function apply_filters( $hook, $value ) {
	if ( 'htl_loop_query_args' === $hook && isset( $GLOBALS['htl_test_loop_types'] ) ) {
		$value['post_type'] = $GLOBALS['htl_test_loop_types'];
	}
	if ( has_filter( $hook ) ) {
		return $GLOBALS['htl_test_filters'][ $hook ]( $value );
	}
	if ( 'the_content' === $hook ) {
		$GLOBALS['htl_test_content_post'] = $GLOBALS['post'];
	}
	return $value;
}
function get_post( $id ) {
	return $GLOBALS['htl_test_posts'][ $id ] ?? null;
}
function setup_postdata( $post ) {}
function post_password_required( $post_id ) {
	return ! empty( $GLOBALS['htl_test_locked'][ $post_id ] );
}
function get_post_field( $field, $id ) {
	return '';
}
function get_the_title( $id ) {
	return 'Item ' . $id;
}
function get_the_excerpt( $id ) {
	return '';
}
function get_the_date( $format, $id ) {
	return '';
}
function get_the_author_meta( $field, $id ) {
	return '';
}
function get_the_category_list( $separator, $parents, $id ) {
	return '';
}
function get_the_tag_list( $before, $separator, $after, $id ) {
	return '';
}
function get_the_post_thumbnail_url( $id, $size ) {
	return '';
}
function get_permalink( $id ) {
	return '';
}
function comments_open( $id ) {
	return false;
}
function post_type_supports( $type, $feature ) {
	return 'post' === $type && 'comments' === $feature;
}
function get_comments( $args ) {
	++$GLOBALS['htl_test_comment_calls'];
	return array( 'Comment' );
}
function wp_list_comments( $args, $comments ) {
	echo esc_html( implode( '', $comments ) );
}
function get_the_password_form( $id ) {
	return 'Password form';
}
function check_admin_referer( $action ) {}
function wp_get_post_terms( $id, $taxonomy_name, $args ) {
	return array();
}
function wp_insert_post( $post, $wp_error ) {
	return $GLOBALS['htl_test_insert_error'] ?? 13;
}
function is_wp_error( $value ) {
	return isset( $GLOBALS['htl_test_insert_error'] ) && $GLOBALS['htl_test_insert_error'] === $value;
}
function esc_html__( $text, $domain ) {
	return esc_html( $text );
}
function wp_die( $message ) {
	throw new RuntimeException( esc_html( $message ) );
}
function get_edit_post_link( $id, $context ) {
	return 'edit';
}
function wp_safe_redirect( $location ) {
	throw new UnexpectedValueException( esc_html( $location ) );
}
function remove_filter( $hook, $callback ) {
	if ( 'do_shortcode_tag' === $hook && $GLOBALS['htl_test_shortcode_filter'] === $callback ) {
		$GLOBALS['htl_test_shortcode_filter'] = null;
	}
}
function do_shortcode( $html ) {
	if ( '[throw]' === $html ) {
		throw new RuntimeException( 'Shortcode failed' );
	}
	return $html;
}
function has_nav_menu( $location ) {
	return 'primary' === $location;
}
function wp_nav_menu( $args ) {
	return '<ul><li>{{post_title}}</li></ul>';
}
function get_query_var( $name, $fallback = '' ) {
	return $GLOBALS['htl_test_query_vars'][ $name ] ?? $fallback;
}
function shortcode_parse_atts( $text ) {
	if ( 'paged="true"' === $text ) {
		return array( 'paged' => 'true' );
	}
	if ( 'paged="true" count="7"' === $text ) {
		return array(
			'paged' => 'true',
			'count' => '7',
		);
	}
	return 'location="primary"' === $text ? array( 'location' => 'primary' ) : array();
}
function wp_parse_args( $args, $defaults ) {
	return array_merge( $defaults, $args );
}
function get_search_query( $escape = true ) {
	return $escape ? 'A &amp; B' : 'A & B';
}
function sanitize_text_field( $text ) {
	return trim( $text );
}
function home_url( $path ) {
	return 'https://example.test/blog' . $path;
}
function esc_url( $url ) {
	return esc_html( $url );
}
function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function is_protected_meta( $key, $type ) {
	return '_' === $key[0];
}
function get_post_meta( $id, $key, $single ) {
	return $GLOBALS['htl_test_meta'][ $id ][ $key ] ?? '';
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['htl_test_meta'][ $id ][ $key ] = wp_unslash( $value );
}
function wp_slash( $text ) {
	return addslashes( $text );
}
function current_user_can( $cap ) {
	return true;
}
// The fixtures only use plain CSS. Reject unexpected markup in this stub.
function wp_strip_all_tags( $text ) {
	if ( false !== strpos( $text, '<' ) ) {
		throw new LogicException( 'Expected plain CSS.' );
	}
	return trim( $text );
}
function language_attributes() {}
function bloginfo( $field ) {}
function wp_get_document_title() {
	return '';
}
function wp_head() {}
function body_class( $classes ) {}
function wp_body_open() {}
function wp_footer() {}
function get_bloginfo( $field ) {
	return '';
}
function wp_date( $format ) {
	return '';
}
function __( $text, $domain = null ) {
	return $text;
}
function absint( $value ) {
	return abs( (int) $value );
}
function get_option( $key, $fallback = false ) {
	return array_key_exists( $key, $GLOBALS['htl_test_options'] ) ? $GLOBALS['htl_test_options'][ $key ] : $fallback;
}
function get_post_type( $post_id ) {
	return $GLOBALS['htl_test_post_types'][ (int) $post_id ] ?? false;
}
function get_post_status( $post_id ) {
	return $GLOBALS['htl_test_post_statuses'][ (int) $post_id ] ?? false;
}
function post_type_exists( $post_type ) {
	return in_array( $post_type, array( 'post', 'page', 'book' ), true );
}
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}
function sanitize_title( $value ) {
	return sanitize_key( $value );
}
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function is_object_in_taxonomy( $post_type, $taxonomy ) {
	return $GLOBALS['htl_test_taxonomies'][ $post_type . ':' . $taxonomy ] ?? false;
}
function has_category( $category, $post_id ) {
	return $GLOBALS['htl_test_taxonomies'][ 'category:' . (int) $post_id . ':' . $category ] ?? false;
}

function htl_test_condition( $condition ) {
	return ! empty( $GLOBALS['htl_test_conditions'][ $condition ] );
}
function is_404() {
	return htl_test_condition( '404' );
}
function is_search() {
	return htl_test_condition( 'search' );
}
function is_author() {
	return htl_test_condition( 'author' );
}
function is_date() {
	return htl_test_condition( 'date' );
}
function is_tag() {
	return htl_test_condition( 'tag' );
}
function is_category() {
	return htl_test_condition( 'category' );
}
function is_home() {
	return htl_test_condition( 'home' );
}

require_once dirname( __DIR__ ) . '/includes/class-htl-post-type.php';
require_once dirname( __DIR__ ) . '/includes/class-htl-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-htl-metabox.php';
require_once dirname( __DIR__ ) . '/includes/class-htl-renderer.php';
