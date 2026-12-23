<?php
defined( 'WP_CLI' ) || exit;

$renderer = new HTL_Renderer();
$loop     = new ReflectionMethod( HTL_Renderer::class, 'resolve_loops' );
$item_id  = wp_insert_post(
	array(
		'post_title'   => 'Integration item',
		'post_content' => 'Example content',
		'post_status'  => 'publish',
	)
);
if ( ! $item_id ) {
	WP_CLI::error( 'Could not create the test post.' );
}

$content_calls = 0;
$comment_calls = 0;
add_filter(
	'the_content',
	static function ( $content ) use ( &$content_calls ) {
		++$content_calls;
		return $content;
	}
);
add_action(
	'pre_get_comments',
	static function () use ( &$comment_calls ) {
		++$comment_calls;
	}
);
$html = $loop->invoke( $renderer, '{{loop count="1" orderby="ID"}}{{post_title}}{{/loop}}' );
if ( 'Integration item' !== $html ) {
	WP_CLI::error( 'Unexpected item rendered.' );
}
if ( $content_calls || $comment_calls ) {
	WP_CLI::error( 'Title-only loop invoked content or comment hooks.' );
}
$html = $loop->invoke( $renderer, '{{loop count="1" orderby="ID"}}{{post_content}}{{comments_list}}{{/loop}}' );
if ( false === strpos( $html, 'Example content' ) || ! $content_calls || ! $comment_calls ) {
	WP_CLI::error( 'Requested content or comments were skipped.' );
}
WP_CLI::success( 'Loop rendering and hook counts verified.' );

$markup                            = '<input pattern="\d+">';
$style                             = '.icon::before { content: "\2192"; }';
$_POST[ HTL_Metabox::NONCE_FIELD ] = wp_create_nonce( HTL_Metabox::NONCE_ACTION );
$_POST['htl_template_html']        = wp_slash( $markup );
$_POST['htl_template_css']         = wp_slash( $style );
$template_id                       = wp_insert_post(
	array(
		'post_type'   => HTL_Post_Type::SLUG,
		'post_title'  => 'Revision test',
		'post_status' => 'publish',
	)
);
$matches_template                  = static function () use ( $template_id, $markup, $style ) {
	return get_post_meta( $template_id, HTL_Metabox::META_HTML, true ) === $markup
		&& get_post_meta( $template_id, HTL_Metabox::META_CSS, true ) === $style;
};
if ( ! $template_id || ! $matches_template() ) {
	WP_CLI::error( 'Saving template metadata failed.' );
}
// Exercise the update hook that creates the first revision.
wp_update_post(
	array(
		'ID'         => $template_id,
		'post_title' => 'Saved revision',
	)
);
$revisions = wp_get_post_revisions( $template_id );
if ( ! $revisions ) {
	WP_CLI::error( 'Expected a template revision.' );
}
$revision_id                = reset( $revisions )->ID;
$_POST['htl_template_html'] = 'Changed';
$_POST['htl_template_css']  = 'body {}';
wp_update_post( array( 'ID' => $template_id ) );
unset( $_POST[ HTL_Metabox::NONCE_FIELD ], $_POST['htl_template_html'], $_POST['htl_template_css'] );
if ( $matches_template() || ! wp_restore_post_revision( $revision_id ) || ! $matches_template() ) {
	WP_CLI::error( 'Template revision restoration failed.' );
}
$author_id = wp_insert_user(
	array(
		'user_login' => 'writer',
		'user_pass'  => wp_generate_password(),
		'role'       => 'author',
	)
);
if ( is_wp_error( $author_id ) || user_can( $author_id, 'edit_post', $template_id ) || ! current_user_can( 'edit_post', $template_id ) ) {
	WP_CLI::error( 'Unexpected template editing capabilities.' );
}
WP_CLI::success( 'Template persistence, revisions and editing capabilities verified.' );

foreach ( array( '2024-03-02', '2024-04-02', '2024-04-03', '2024-04-04' ) as $day ) {
	wp_insert_post(
		array(
			'post_status' => 'publish',
			'post_date'   => $day . ' 12:00:00',
			'post_title'  => $day,
		)
	);
}
$GLOBALS['wp_query']->query(
	array(
		'year'           => 2024,
		'monthnum'       => 4,
		'posts_per_page' => 2,
		'paged'          => 2,
	)
);
$html = $loop->invoke( $renderer, '{{loop paged="true"}}{{post_title}}{{/loop}}' );
if ( '2024-04-02' !== $html ) {
	WP_CLI::error( 'Unexpected items on the second monthly archive page.' );
}
WP_CLI::success( 'Monthly archive pagination verified.' );

ob_start();
( new HTL_Metabox() )->render_editor( get_post( $template_id ) );
$editor_markup = ob_get_clean();
if ( false !== strpos( $editor_markup, '<form' ) || false === strpos( $editor_markup, 'form="htl-copy-form"' ) ) {
	WP_CLI::error( 'The duplicate action must submit a separate form outside the post editor.' );
}
if ( false === strpos( $editor_markup, 'id="htl-workspace"' ) ) {
	WP_CLI::error( 'Missing template editor workspace.' );
}
WP_CLI::success( 'Editor markup verified.' );

if ( ! has_action( 'wp_ajax_htl_live_preview' ) || has_action( 'wp_ajax_nopriv_htl_live_preview' ) ) {
	WP_CLI::error( 'Expected a signed-in preview handler.' );
}
if ( false === strpos( $editor_markup, 'sandbox=""' ) || false === strpos( $editor_markup, 'id="htl-preview-context"' ) ) {
	WP_CLI::error( 'Missing isolated preview or context selector.' );
}

add_filter( 'wp_doing_ajax', '__return_true' );
add_filter(
	'wp_die_ajax_handler',
	static function () {
		return static function () {
			throw new RuntimeException( 'End of preview response' );
		};
	}
);
$request_preview = static function ( $nonce, $context ) use ( $template_id ) {
	$_POST    = array(
		'template_id' => $template_id,
		'context_id'  => $context,
		'html'        => '<main>Unsaved {{post_title}}</main>',
		'css'         => 'main { color: blue; }',
		'nonce'       => $nonce,
	);
	$_REQUEST = array( 'nonce' => $nonce );
	ob_start();
	try {
		do_action( 'wp_ajax_htl_live_preview' );
	} catch ( RuntimeException $error ) {
		if ( 'End of preview response' !== $error->getMessage() ) {
			throw $error;
		}
	}
	return json_decode( ob_get_clean(), true );
};
$preview_nonce   = wp_create_nonce( 'htl_live_preview_' . $template_id );
$response        = $request_preview( $preview_nonce, $item_id );
if ( empty( $response['success'] ) || false === strpos( $response['data'], '<main>Unsaved Integration item</main>' )
	|| false === strpos( $response['data'], 'main { color: blue; }' ) || ! $matches_template() ) {
	WP_CLI::error( 'Unsaved preview content, CSS, context or persistence mismatch.' );
}
$invalid = $request_preview( 'invalid', $item_id );
if ( false !== ( $invalid['success'] ?? null ) ) {
	WP_CLI::error( 'Preview accepted an invalid nonce.' );
}
wp_set_current_user( $author_id );
$denied = $request_preview( wp_create_nonce( 'htl_live_preview_' . $template_id ), $item_id );
if ( false !== ( $denied['success'] ?? null ) ) {
	WP_CLI::error( 'Author could preview another user’s template.' );
}
WP_CLI::success( 'Live preview, permissions and persistence verified.' );
