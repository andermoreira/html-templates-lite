<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

final class RendererTest extends TestCase {

	/** @var HTL_Renderer */
	private HTL_Renderer $renderer;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['htl_test_query_vars']       = array();
		$GLOBALS['htl_test_filters']          = array();
		$GLOBALS['htl_test_comment_calls']    = 0;
		$GLOBALS['htl_test_content_post']     = null;
		$GLOBALS['htl_test_shortcode_filter'] = null;
		$GLOBALS['htl_test_meta']             = array();
		$GLOBALS['htl_test_locked']           = array();
		$GLOBALS['htl_test_items']            = array();
		$GLOBALS['htl_test_query']            = null;
		$GLOBALS['htl_test_loop_types']       = null;
		$GLOBALS['htl_test_posts']            = array();
		$GLOBALS['post']                      = null;
		$this->renderer                       = new HTL_Renderer();
		$GLOBALS['htl_test_options']          = array();
		$GLOBALS['htl_test_post_types']       = array();
		$GLOBALS['htl_test_post_statuses']    = array();
		$GLOBALS['htl_test_conditions']       = array();
		$GLOBALS['htl_test_taxonomies']       = array();
	}

	public function test_archive_resolution_uses_specific_condition_order(): void {
		$GLOBALS['htl_test_options'][ HTL_Settings::OPTION_KEY ] = array(
			'404'  => 40,
			'home' => 10,
		);
		$GLOBALS['htl_test_conditions']                          = array(
			'404'  => true,
			'home' => true,
		);

		self::assertSame( 40, $this->invoke_private( 'resolve_archive_template' ) );
	}

	public function test_rule_resolution_returns_first_matching_rule(): void {
		$GLOBALS['htl_test_options']['htl_singular_rules'] = array(
			array(
				'post_type'   => 'post',
				'category'    => 'news',
				'template_id' => 20,
			),
			array(
				'post_type'   => 'post',
				'category'    => '',
				'template_id' => 21,
			),
		);
		$GLOBALS['htl_test_post_types'][5]                 = 'post';
		$GLOBALS['htl_test_taxonomies']['post:category']   = true;
		$GLOBALS['htl_test_taxonomies']['category:5:news'] = true;

		self::assertSame( 20, HTL_Renderer::resolve_rule_template( 5 ) );
	}

	public function test_content_filters_receive_loop_post_and_global_is_restored(): void {
		$original                         = new WP_Post( 1 );
		$item                             = new WP_Post( 2 );
		$GLOBALS['post']                  = $original;
		$GLOBALS['htl_test_posts'][2]     = $item;
		$GLOBALS['htl_test_content_post'] = null;

		$this->invoke_private( 'build_tags', 2 );

		self::assertSame( $item, $GLOBALS['htl_test_content_post'] );
		self::assertSame( $original, $GLOBALS['post'] );
	}

	public function test_meta_is_literal_in_page_and_loop(): void {
		$GLOBALS['htl_test_meta'][10][ HTL_Metabox::META_HTML ] = '<main>{{meta:note}}|{{loop}}{{meta:note}}{{/loop}}</main>';
		$GLOBALS['htl_test_meta'][1]['note']                    = '{{post_title}} & {{loop}}extra{{/loop}}';
		$GLOBALS['htl_test_meta'][2]['note']                    = '<b>{{post_content}}</b>';
		$GLOBALS['htl_test_items']                              = array( new WP_Post( 2 ) );

		ob_start();
		try {
			$this->invoke_private( 'render_page', 1, 10 );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		self::assertStringContainsString( '<main>{{post_title}} &amp; {{loop}}extra{{/loop}}|&lt;b&gt;{{post_content}}&lt;/b&gt;</main>', $html );
	}

	public function test_menu_labels_are_not_template_tags(): void {
		$menu = $this->invoke_private( 'resolve_menus', '{{menu location="primary"}}' );
		self::assertStringNotContainsString( '{{post_title}}', $menu );
		self::assertSame( '<ul><li>{{post_title}}</li></ul>', html_entity_decode( $menu ) );
	}

	public function test_locked_item_hides_comments_until_unlocked(): void {
		$GLOBALS['htl_test_post_types'][2] = 'post';
		$GLOBALS['htl_test_locked'][2]     = true;
		$tags                              = $this->invoke_private( 'build_tags', 2 );
		self::assertSame( 'Password form', $tags['{{post_content}}'] );
		self::assertSame( '', $tags['{{comments_list}}'] );

		$GLOBALS['htl_test_locked'][2] = false;
		self::assertSame( 'Comment', $this->invoke_private( 'build_tags', 2 )['{{comments_list}}'] );
	}

	public function test_search_loop_uses_unescaped_term(): void {
		$GLOBALS['htl_test_conditions']['search'] = true;
		$this->invoke_private( 'resolve_loops', '{{loop}}item{{/loop}}' );
		self::assertSame( 'A & B', $GLOBALS['htl_test_query']['s'] );
	}

	public function test_filtered_loop_rejects_template_in_post_type_list(): void {
		$GLOBALS['htl_test_loop_types'] = array( 'post', HTL_Post_Type::SLUG );
		$this->invoke_private( 'resolve_loops', '{{loop}}item{{/loop}}' );
		self::assertNull( $GLOBALS['htl_test_query'] );
	}

	public function test_title_loop_skips_unused_content_and_comments(): void {
		$GLOBALS['htl_test_posts'][2]      = new WP_Post( 2 );
		$GLOBALS['htl_test_items']         = array( $GLOBALS['htl_test_posts'][2] );
		$GLOBALS['htl_test_post_types'][2] = 'post';
		self::assertSame( 'Item 2', $this->invoke_private( 'resolve_loops', '{{loop}}{{post_title}}{{/loop}}' ) );
		self::assertNull( $GLOBALS['htl_test_content_post'] );
		self::assertSame( 0, $GLOBALS['htl_test_comment_calls'] );
	}

	public function test_tag_filter_still_receives_full_map(): void {
		$GLOBALS['htl_test_items']                        = array( new WP_Post( 2 ) );
		$GLOBALS['htl_test_post_types'][2]                = 'post';
		$GLOBALS['htl_test_filters']['htl_template_tags'] = static function ( $tags ) {
			$tags['{{summary}}'] = $tags['{{post_title}}'] . ' ' . $tags['{{comments_list}}'];
			return $tags;
		};
		self::assertSame( 'Item 2 Comment', $this->invoke_private( 'resolve_loops', '{{loop}}{{summary}}{{/loop}}' ) );
	}

	public function test_failing_shortcode_restores_context_and_filter(): void {
		$original        = new WP_Post( 1 );
		$GLOBALS['post'] = $original;
		try {
			$this->invoke_private( 'run_shortcodes', '[throw]', new WP_Post( 2 ) );
			self::fail( 'Expected the shortcode exception.' );
		} catch ( RuntimeException $error ) {
			self::assertSame( 'Shortcode failed', $error->getMessage() );
		}
		self::assertSame( $original, $GLOBALS['post'] );
		self::assertNull( $GLOBALS['htl_test_shortcode_filter'] );
	}

	public function test_failing_content_filter_restores_post(): void {
		$original                                   = new WP_Post( 1 );
		$GLOBALS['post']                            = $original;
		$GLOBALS['htl_test_posts'][2]               = new WP_Post( 2 );
		$GLOBALS['htl_test_filters']['the_content'] = static function () {
			throw new RuntimeException( 'Content failed' );
		};
		try {
			$this->invoke_private( 'build_tags', 2 );
			self::fail( 'Expected the content exception.' );
		} catch ( RuntimeException $error ) {
			self::assertSame( 'Content failed', $error->getMessage() );
		}
		self::assertSame( $original, $GLOBALS['post'] );
	}

	public function test_paged_loop_defaults_to_main_query_size_and_keeps_explicit_count(): void {
		$GLOBALS['htl_test_query_vars'] = array(
			'posts_per_page' => 12,
			'paged'          => 3,
		);
		$this->invoke_private( 'resolve_loops', '{{loop paged="true"}}item{{/loop}}' );
		self::assertSame( 12, $GLOBALS['htl_test_query']['posts_per_page'] );
		self::assertSame( 3, $GLOBALS['htl_test_query']['paged'] );
		$this->invoke_private( 'resolve_loops', '{{loop paged="true" count="7"}}item{{/loop}}' );
		self::assertSame( 7, $GLOBALS['htl_test_query']['posts_per_page'] );
		$GLOBALS['htl_test_query_vars']['posts_per_page'] = 100;
		$this->invoke_private( 'resolve_loops', '{{loop paged="true"}}item{{/loop}}' );
		self::assertSame( 50, $GLOBALS['htl_test_query']['posts_per_page'] );
		$this->invoke_private( 'resolve_loops', '{{loop}}item{{/loop}}' );
		self::assertSame( 5, $GLOBALS['htl_test_query']['posts_per_page'] );
	}

	public function test_date_loop_inherits_only_active_date_parts(): void {
		$GLOBALS['htl_test_conditions']['date'] = true;
		$GLOBALS['htl_test_query_vars']         = array(
			'year'     => 2025,
			'monthnum' => 4,
			'day'      => 2,
		);
		$this->invoke_private( 'resolve_loops', '{{loop}}item{{/loop}}' );
		self::assertSame( 2025, $GLOBALS['htl_test_query']['year'] ?? null );
		self::assertSame( 4, $GLOBALS['htl_test_query']['monthnum'] );
		self::assertSame( 2, $GLOBALS['htl_test_query']['day'] );
		$GLOBALS['htl_test_query_vars'] = array( 'm' => '202504' );
		$this->invoke_private( 'resolve_loops', '{{loop}}item{{/loop}}' );
		self::assertSame( '202504', $GLOBALS['htl_test_query']['m'] );
		self::assertArrayNotHasKey( 'day', $GLOBALS['htl_test_query'] );
	}

	public function test_theme_override_bypasses_rules_and_zero_restores_automatic_selection(): void {
		$GLOBALS['htl_test_post_types']                         = array(
			5  => 'post',
			20 => HTL_Post_Type::SLUG,
			21 => HTL_Post_Type::SLUG,
		);
		$GLOBALS['htl_test_post_statuses']                      = array(
			20 => 'publish',
			21 => 'publish',
		);
		$GLOBALS['htl_test_options'][ HTL_Settings::RULES_KEY ] = array(
			array(
				'post_type'   => 'post',
				'category'    => '',
				'template_id' => 20,
			),
		);
		foreach ( array(
			-1  => 0,
			0   => 20,
			21  => 21,
			999 => 20,
		) as $value => $expected ) {
			$GLOBALS['htl_test_meta'][5][ HTL_Metabox::META_TEMPLATE_ID ] = $value;
			self::assertSame( $expected, $this->invoke_private( 'resolve_singular_template', 5 ) );
		}
	}

	private function invoke_private( string $method, ...$arguments ) {
		$reflection = new ReflectionMethod( HTL_Renderer::class, $method );

		return $reflection->invokeArgs( $this->renderer, $arguments );
	}
}
