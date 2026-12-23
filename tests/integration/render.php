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
if ( false === strpos( $editor_markup, 'id="htl-revision"' ) || false === strpos( $editor_markup, 'id="htl-restore"' ) ) {
	WP_CLI::error( 'Missing revision comparison controls.' );
}
foreach ( array( 'htl-find-toggle', 'htl-find-bar', 'htl-find', 'htl-replacement', 'htl-replace-all', 'htl-find-count' ) as $control ) {
	if ( 1 !== substr_count( $editor_markup, 'id="' . $control . '"' ) ) {
		WP_CLI::error( 'Missing or duplicated search control: ' . $control );
	}
}
if ( false === strpos( $editor_markup, 'id="htl-recovery"' )
	|| false === strpos( $editor_markup, 'data-template="' . $template_id . '"' )
	|| false === strpos( $editor_markup, 'data-fresh="0"' )
	|| false === strpos( $editor_markup, 'id="htl-discard"' ) ) {
	WP_CLI::error( 'Missing scoped local recovery controls.' );
}
$new_template = wp_insert_post(
	array(
		'post_type'   => HTL_Post_Type::SLUG,
		'post_status' => 'auto-draft',
		'post_title'  => 'Auto Draft',
	)
);
ob_start();
( new HTL_Metabox() )->render_editor( get_post( $new_template ) );
$new_markup = ob_get_clean();
if ( false === strpos( $new_markup, 'data-fresh="1"' ) || false === strpos( $new_markup, 'data-scope="' . esc_attr( admin_url() . ':' . get_current_user_id() ) . '"' ) ) {
	WP_CLI::error( 'New draft recovery scope missing.' );
}
WP_CLI::success( 'Editor markup verified.' );

$starters = new WP_HTML_Tag_Processor( $editor_markup );
$models   = array();
while ( $starters->next_tag( 'input' ) ) {
	$encoded = $starters->get_attribute( 'data-starter' );
	if ( ! is_string( $encoded ) ) {
		continue;
	}
	$model = json_decode( $encoded, true );
	$key   = $starters->get_attribute( 'value' );
	if ( empty( $model['title'] ) || ! is_string( $model['html'] ) || ! is_string( $model['css'] ) ) {
		WP_CLI::error( 'Invalid starter template.' );
	}
	$models[ $key ] = $model;
}
$expected_tags = array(
	'blank'   => '',
	'article' => '{{post_content}}',
	'landing' => '{{post_title}}',
	'archive' => '{{pagination}}',
	'search'  => '{{search_query}}',
	'404'     => '{{home_url}}',
	'header'  => '{{site_title}}',
	'footer'  => '{{current_year}}',
);
foreach ( $expected_tags as $key => $expected_tag ) {
	if ( ! isset( $models[ $key ] ) || ( $expected_tag && false === strpos( $models[ $key ]['html'], $expected_tag ) ) ) {
		WP_CLI::error( 'Starter missing its required markup: ' . $key );
	}
}
if ( '' !== $models['blank']['html'] || '' !== $models['blank']['css'] ) {
	WP_CLI::error( 'Blank starter must clear both buffers.' );
}
WP_CLI::success( 'Starter library verified.' );

$admin_id = get_current_user_id();
// Exercise the same hooks that populate the native template list.
if ( ! taxonomy_exists( 'htl_group' ) || ! is_object_in_taxonomy( HTL_Post_Type::SLUG, 'htl_group' ) ) {
	WP_CLI::error( 'Missing private template categories.' );
}
$htl_taxonomy = get_taxonomy( 'htl_group' );
if ( $htl_taxonomy->public || user_can( $author_id, $htl_taxonomy->cap->assign_terms ) || ! current_user_can( $htl_taxonomy->cap->manage_terms ) ) {
	WP_CLI::error( 'Unexpected template category permissions.' );
}
$columns = apply_filters( 'manage_htl_template_posts_columns', array( 'title' => 'Title' ) );
if ( ! isset( $columns['htl_usage'] ) ) {
	WP_CLI::error( 'Missing template usage column.' );
}
$parent_id      = wp_insert_post(
	array(
		'post_type'   => HTL_Post_Type::SLUG,
		'post_status' => 'publish',
		'post_title'  => 'Including template',
	)
);
$rules_for_test = array(
	array(
		'post_type'   => 'post',
		'category'    => '',
		'template_id' => $template_id,
	),
	array(
		'post_type'   => 'post',
		'category'    => 'uncategorized',
		'template_id' => $parent_id,
	),
);
$settings       = new HTL_Settings();
update_option( HTL_Settings::RULES_KEY, $settings->sanitize_rules( $rules_for_test ) );
$category_loads   = 0;
$count_categories = static function ( $categories ) use ( &$category_loads ) {
	++$category_loads;
	return $categories;
};
add_filter( 'get_categories_taxonomy', $count_categories );
ob_start();
$settings->render_page();
$settings_markup = ob_get_clean();
remove_filter( 'get_categories_taxonomy', $count_categories );
if ( 1 !== $category_loads || 3 !== substr_count( $settings_markup, 'value="uncategorized"' ) ) {
	WP_CLI::error( 'Expected one category lookup for every rule and the row prototype together. Actual: ' . $category_loads );
}
if ( false === strpos( $settings_markup, 'htl-rule-up' ) || false === strpos( $settings_markup, 'htl-rule-handle' ) ) {
	WP_CLI::error( 'Missing rule ordering controls.' );
}
$resolve = new ReflectionMethod( HTL_Renderer::class, 'resolve_singular_template' );
if ( $resolve->invoke( $renderer, $item_id ) !== $template_id ) {
	WP_CLI::error( 'First matching rule did not win.' );
}
update_option( HTL_Settings::RULES_KEY, $settings->sanitize_rules( array_reverse( $rules_for_test ) ) );
if ( $resolve->invoke( $renderer, $item_id ) !== $parent_id ) {
	WP_CLI::error( 'Saved priority did not change the winning template.' );
}
$_POST[ HTL_Metabox::NONCE_FIELD ] = wp_create_nonce( HTL_Metabox::NONCE_ACTION );
$_POST['htl_template_id']          = '-1';
wp_update_post( array( 'ID' => $item_id ) );
ob_start();
( new HTL_Metabox() )->render_picker( get_post( $item_id ) );
$picker_markup = ob_get_clean();
if ( 0 !== $resolve->invoke( $renderer, $item_id ) || false === strpos( $picker_markup, 'value="-1" selected' )
	|| false === strpos( $picker_markup, 'Including template' ) || false === strpos( $picker_markup, '#1' ) ) {
	WP_CLI::error( 'Explicit theme exception or rule explanation missing.' );
}
$_POST['htl_template_id'] = '0';
wp_update_post( array( 'ID' => $item_id ) );
unset( $_POST[ HTL_Metabox::NONCE_FIELD ], $_POST['htl_template_id'] );
if ( $resolve->invoke( $renderer, $item_id ) !== $parent_id ) {
	WP_CLI::error( 'Automatic mode did not restore rule matching.' );
}
WP_CLI::success( 'Rule ordering and individual theme exceptions verified.' );

$slug = get_post_field( 'post_name', $template_id );
update_post_meta( $parent_id, HTL_Metabox::META_HTML, '{{include:' . $slug . '}}{{include:' . $slug . '}}' );
update_post_meta( $item_id, HTL_Metabox::META_TEMPLATE_ID, $template_id );
update_option( HTL_Settings::OPTION_KEY, array( 'home' => $template_id ) );
update_option(
	HTL_Settings::RULES_KEY,
	array(
		array(
			'post_type'   => 'post',
			'category'    => 'stories',
			'template_id' => $template_id,
		),
	)
);
$render_usage = static function ( $id ) {
	ob_start();
	do_action( 'manage_htl_template_posts_custom_column', 'htl_usage', $id );
	return ob_get_clean();
};
$usage        = $render_usage( $template_id );
foreach ( array( 'Integration item', 'Including template', 'stories', 'Homepage', 'data-htl-referenced', 'post=' . $item_id ) as $expected ) {
	if ( false === strpos( $usage, $expected ) ) {
		WP_CLI::error( 'Missing usage detail: ' . $expected );
	}
}
if ( 1 !== substr_count( $usage, 'Including template' ) || false !== strpos( $render_usage( $parent_id ), 'data-htl-referenced' ) ) {
	WP_CLI::error( 'Repeated or outgoing includes counted as incoming references.' );
}
$actions = apply_filters( 'post_row_actions', array(), get_post( $template_id ) );
if ( empty( $actions['htl_copy'] ) || false === strpos( $actions['htl_copy'], 'form="htl-copy-' . $template_id . '"' ) ) {
	WP_CLI::error( 'Missing independent copy action.' );
}
if ( empty( $actions['htl_export'] ) || false === strpos( $actions['htl_export'], 'action=htl_export_template' ) ) {
	WP_CLI::error( 'Missing JSON download link.' );
}
wp_set_current_user( $author_id );
$actions = apply_filters( 'post_row_actions', array(), get_post( $template_id ) );
if ( isset( $actions['htl_export'] ) || isset( $actions['htl_copy'] ) || '' !== trim( $render_usage( $template_id ) ) ) {
	WP_CLI::error( 'Template actions or usage visible without permission.' );
}
wp_set_current_user( $admin_id );
WP_CLI::success( 'Template categories, references, copy action and permissions verified.' );

$groups = wp_set_object_terms( $template_id, 'Layout', HTL_Post_Type::GROUP );
if ( is_wp_error( $groups ) ) {
	WP_CLI::error( 'Could not assign a template category.' );
}
$_REQUEST  = array(
	'template_id' => $template_id,
	'_wpnonce'    => wp_create_nonce( 'htl_duplicate_' . $template_id ),
);
$intercept = static function () {
	throw new RuntimeException( 'Copy redirect' );
};
add_filter( 'wp_redirect', $intercept, PHP_INT_MIN );
try {
	do_action( 'admin_post_htl_duplicate_template' );
	WP_CLI::error( 'Expected a redirect to the draft copy.' );
} catch ( RuntimeException $error ) {
	if ( 'Copy redirect' !== $error->getMessage() ) {
		throw $error;
	}
} finally {
	remove_filter( 'wp_redirect', $intercept, PHP_INT_MIN );
	$_REQUEST = array();
}
$copies = get_posts(
	array(
		'post_type'   => HTL_Post_Type::SLUG,
		'post_status' => 'draft',
	)
);
if ( 1 !== count( $copies ) || ! has_term( 'Layout', HTL_Post_Type::GROUP, $copies[0] )
	|| get_post_meta( $copies[0]->ID, HTL_Metabox::META_HTML, true ) !== $markup
	|| (int) get_post_meta( $item_id, HTL_Metabox::META_TEMPLATE_ID, true ) !== $template_id ) {
	WP_CLI::error( 'Draft copy must preserve categories and code without changing the original assignment.' );
}
WP_CLI::success( 'Draft copy and original assignment verified.' );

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
$read_revision  = static function ( $template, $revision, $nonce ) {
	$_POST    = array(
		'template_id' => $template,
		'revision_id' => $revision,
		'nonce'       => $nonce,
	);
	$_REQUEST = array( 'nonce' => $nonce );
	ob_start();
	try {
		do_action( 'wp_ajax_htl_revision' );
	} catch ( RuntimeException $error ) {
		if ( 'End of preview response' !== $error->getMessage() ) {
			throw $error;
		}
	}
	return json_decode( ob_get_clean(), true );
};
$revision_nonce = wp_create_nonce( 'htl_revision_' . $template_id );
$history        = $read_revision( $template_id, $revision_id, $revision_nonce );
if ( empty( $history['success'] ) || array(
	'html' => $markup,
	'css'  => $style,
) !== $history['data'] ) {
	WP_CLI::error( 'History did not return the exact revision code.' );
}
wp_set_current_user( $author_id );
$unauthorized = $read_revision( $template_id, $revision_id, wp_create_nonce( 'htl_revision_' . $template_id ) );
wp_set_current_user( $admin_id );
foreach ( array(
	$unauthorized,
	$read_revision( $template_id, $revision_id, 'invalid' ),
	$read_revision( $parent_id, $revision_id, wp_create_nonce( 'htl_revision_' . $parent_id ) ),
	$read_revision( $template_id, $template_id, $revision_nonce ),
) as $rejected ) {
	if ( false !== ( $rejected['success'] ?? null ) || isset( $rejected['data'] ) ) {
		WP_CLI::error( 'Revision access validation failed.' );
	}
}
$_POST    = array();
$_REQUEST = array();
WP_CLI::success( 'Revision history and access controls verified.' );

$request_export  = static function ( $id, $nonce ) {
	$_REQUEST = array(
		'template_id' => $id,
		'_wpnonce'    => $nonce,
	);
	ob_start();
	try {
		do_action( 'admin_post_htl_export_template' );
	} catch ( RuntimeException $error ) {
		if ( 'End of preview response' !== $error->getMessage() ) {
			throw $error;
		}
	}
	return json_decode( ob_get_clean(), true );
};
$expected_export = array(
	'format' => 'html-templates-lite/1',
	'title'  => get_post( $template_id )->post_title,
	'html'   => $markup,
	'css'    => $style,
);
if ( $expected_export !== $request_export( $template_id, wp_create_nonce( 'htl_export_' . $template_id ) ) ) {
	WP_CLI::error( 'Saved template export does not match the editor format.' );
}
if ( $request_export( $template_id, 'invalid' ) || $request_export( $item_id, wp_create_nonce( 'htl_export_' . $item_id ) ) ) {
	WP_CLI::error( 'Export accepted an invalid nonce or post type.' );
}
wp_set_current_user( $author_id );
if ( $request_export( $template_id, wp_create_nonce( 'htl_export_' . $template_id ) ) ) {
	WP_CLI::error( 'Author could export a restricted template.' );
}
wp_set_current_user( $admin_id );
WP_CLI::success( 'JSON export, permissions and format verified.' );

$request_preview = static function ( $nonce, $context, $source = null ) use ( $template_id ) {
	$_POST    = array(
		'template_id' => $template_id,
		'context_id'  => $context,
		'html'        => $source ?? '<main>Unsaved {{post_title}}</main>',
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
foreach ( $models as $key => $model ) {
	$context = in_array( $key, array( 'search', 'archive', 404 ), true ) ? 'archive' : $item_id;
	$result  = $request_preview( $preview_nonce, $context, $model['html'] );
	if ( empty( $result['success'] ) || preg_match( '/\{\{[a-z_]+\}\}/', $result['data'] )
		|| ( 'header' === $key && false === strpos( $result['data'], 'href="' . esc_url( home_url( '/' ) ) . '"' ) ) ) {
		WP_CLI::error( 'Unresolved starter in preview: ' . $key );
	}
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

wp_set_current_user( $admin_id );
$bulk_hook = 'bulk_actions-edit-' . HTL_Post_Type::SLUG;
if ( ! isset( apply_filters( $bulk_hook, array() )['htl_export_bundle'] )
	|| ! has_action( 'admin_post_htl_import_bundle' ) ) {
	WP_CLI::error( 'Missing bundle transfer controls.' );
}
$root        = wp_insert_post(
	array(
		'post_type'   => HTL_Post_Type::SLUG,
		'post_title'  => 'Bundle root',
		'post_status' => 'publish',
	)
);
$parent_slug = get_post_field( 'post_name', $parent_id );
update_post_meta( $root, HTL_Metabox::META_HTML, '{{include:' . $parent_slug . '}}' );
$transfer = new HTL_Bundle();
$bundle   = $transfer->build( array( $root, $parent_id ) );
if ( is_wp_error( $bundle ) || 3 !== count( $bundle['templates'] ) || 'html-templates-lite/bundle/1' !== $bundle['format'] ) {
	WP_CLI::error( 'Expected nested dependencies without duplicates.' );
}
$json = wp_json_encode( $bundle );
wp_set_current_user( $author_id );
if ( ! is_wp_error( $transfer->build( array( $root ) ) ) || ! is_wp_error( $transfer->import_json( $json ) ) ) {
	WP_CLI::error( 'Bundle transfer allowed without template permissions.' );
}
wp_set_current_user( $admin_id );
$before = wp_count_posts( HTL_Post_Type::SLUG )->draft;
$broken = $bundle;
array_pop( $broken['templates'] );
$duplicate                = $bundle;
$duplicate['templates'][] = $bundle['templates'][0];
foreach ( array( '{}', 'bad', wp_json_encode( $broken ), wp_json_encode( $duplicate ) ) as $bad ) {
	if ( ! is_wp_error( $transfer->import_json( $bad ) ) || wp_count_posts( HTL_Post_Type::SLUG )->draft !== $before ) {
		WP_CLI::error( 'Invalid bundle left drafts behind.' );
	}
}
$fail_second = static function ( $is_empty, $post ) use ( $parent_slug ) {
	return $is_empty || ( HTL_Post_Type::SLUG === $post['post_type'] && 0 === strpos( $post['post_name'], $parent_slug ) );
};
add_filter( 'wp_insert_post_empty_content', $fail_second, 10, 2 );
$failed_import = $transfer->import_json( $json );
remove_filter( 'wp_insert_post_empty_content', $fail_second );
if ( ! is_wp_error( $failed_import ) || wp_count_posts( HTL_Post_Type::SLUG )->draft !== $before ) {
	WP_CLI::error( 'Partial bundle not rolled back.' );
}
if ( ! is_wp_error( $transfer->import_json( str_repeat( ' ', 2 * MB_IN_BYTES ) . $json ) ) ) {
	WP_CLI::error( 'Oversized import accepted.' );
}
$ids = $transfer->import_json( $json );
if ( is_wp_error( $ids ) || 3 !== count( $ids ) || ! $matches_template() ) {
	WP_CLI::error( 'Bundle import failed or modified a source.' );
}
foreach ( $ids as $import_id ) {
	if ( 'draft' !== get_post_status( $import_id ) || HTL_Post_Type::SLUG !== get_post_type( $import_id ) ) {
		WP_CLI::error( 'Imported template must be a draft.' );
	}
}
$leaf      = $ids[ $slug ];
$child_tag = '{{include:' . get_post_field( 'post_name', $leaf ) . '}}';
if ( get_post_field( 'post_name', $leaf ) === $slug
	|| get_post_meta( $leaf, HTL_Metabox::META_HTML, true ) !== $markup
	|| get_post_meta( $leaf, HTL_Metabox::META_CSS, true ) !== $style
	|| get_post_meta( $ids[ $parent_slug ], HTL_Metabox::META_HTML, true ) !== $child_tag . $child_tag
	|| '{{include:' . get_post_field( 'post_name', $ids[ $parent_slug ] ) . '}}' !== get_post_meta( $ids['bundle-root'], HTL_Metabox::META_HTML, true ) ) {
	WP_CLI::error( 'Bundle collision mapping or code preservation failed.' );
}
update_post_meta( $root, HTL_Metabox::META_HTML, '{{include:bundle-root}}' );
$cycle = $transfer->build( array( $root ) );
if ( is_wp_error( $cycle ) || 1 !== count( $cycle['templates'] ) ) {
	WP_CLI::error( 'Cyclic dependency was not deduplicated.' );
}
update_post_meta( $root, HTL_Metabox::META_HTML, '{{include:missing-part}}' );
if ( ! is_wp_error( $transfer->build( array( $root ) ) ) || ! is_wp_error( $transfer->build( array( $item_id ) ) ) ) {
	WP_CLI::error( 'Incomplete or non-template export allowed.' );
}
WP_CLI::success( 'Bundle validation, dependencies, draft import and collisions verified.' );

if ( ! is_callable( array( 'HTL_Diagnostics', 'render' ) ) ) {
	WP_CLI::error( 'Missing template diagnostics panel.' );
}
$diagnose = static function () {
	ob_start();
	HTL_Diagnostics::render();
	return ob_get_clean();
};
wp_set_current_user( $author_id );
if ( '' !== $diagnose() ) {
	WP_CLI::error( 'Diagnostics visible without template permissions.' );
}
wp_set_current_user( $admin_id );
$draft_slug = get_post_field( 'post_name', $leaf );
update_post_meta( $root, HTL_Metabox::META_HTML, '{{include:MISSING-PART}}{{include:missing-part}}{{include:' . $draft_slug . '}}{{include:bundle-root}}' );
update_post_meta( $template_id, HTL_Metabox::META_HTML, '{{include:' . $parent_slug . '}}' );
$orphan_id = wp_insert_post(
	array(
		'post_title'  => 'No incoming links',
		'post_type'   => HTL_Post_Type::SLUG,
		'post_status' => 'publish',
	)
);
update_post_meta( $item_id, HTL_Metabox::META_TEMPLATE_ID, $leaf );
update_option( HTL_Settings::OPTION_KEY, array( 'home' => 987654321 ) );
update_option(
	HTL_Settings::RULES_KEY,
	array(
		array(
			'post_type'   => 'post',
			'category'    => '',
			'template_id' => $leaf,
		),
	)
);
$panel        = $diagnose();
$section      = static function ( $name ) use ( $panel ) {
	$parts = explode( 'id="htl-diagnostics-' . $name . '"', $panel );
	return explode( '</details>', $parts[1] ?? '' )[0];
};
$broken_links = $section( 'includes' );
if ( 1 !== substr_count( $broken_links, 'missing-part' ) || false === strpos( $broken_links, $draft_slug )
	|| false === strpos( $broken_links, 'post=' . $root ) ) {
	WP_CLI::error( 'Missing, repeated or unpublished includes not diagnosed correctly.' );
}
$cycles = $section( 'cycles' );
foreach ( array( 'bundle-root → bundle-root', $slug, $parent_slug ) as $fragment ) {
	if ( false === strpos( $cycles, $fragment ) ) {
		WP_CLI::error( 'Missing direct or indirect inclusion cycle.' );
	}
}
$unavailable = $section( 'unavailable' );
foreach ( array( '987654321', 'Homepage', 'Integration item', 'Rule #1', 'htl-archive-settings' ) as $fragment ) {
	if ( false === strpos( $unavailable, $fragment ) ) {
		WP_CLI::error( 'Missing unavailable assignment: ' . $fragment );
	}
}
$unused = $section( 'unused' );
if ( false === strpos( $unused, 'post=' . $orphan_id ) || false !== strpos( $unused, 'post=' . $leaf . '&' )
	|| false !== strpos( $unused, 'post=' . $template_id . '&' ) ) {
	WP_CLI::error( 'Unused template classification failed.' );
}
update_post_meta( $root, HTL_Metabox::META_HTML, '{{include:' . $slug . '}}' );
update_post_meta( $template_id, HTL_Metabox::META_HTML, wp_slash( $markup ) );
update_post_meta( $item_id, HTL_Metabox::META_TEMPLATE_ID, HTL_Metabox::USE_THEME );
update_option( HTL_Settings::OPTION_KEY, array( 'home' => $orphan_id ) );
update_option( HTL_Settings::RULES_KEY, array() );
$refreshed = $diagnose();
if ( false !== strpos( $refreshed, ' → ' ) || false !== strpos( $refreshed, 'missing-part' ) || false !== strpos( $refreshed, '987654321' )
	|| false !== strpos( $refreshed, 'post=' . $orphan_id . '&' ) || false !== strpos( $refreshed, 'Integration item' )
	|| ! $matches_template() ) {
	WP_CLI::error( 'Diagnostics stale or theme exception reported as missing.' );
}
for ( $batch_index = 0; $batch_index < 101; ++$batch_index ) {
	$batch_id = wp_insert_post(
		array(
			'post_title'  => 'Batch ' . $batch_index,
			'post_type'   => HTL_Post_Type::SLUG,
			'post_status' => 'draft',
		)
	);
}
update_post_meta( $batch_id, HTL_Metabox::META_HTML, '{{include:last-batch-part}}' );
if ( false === strpos( $diagnose(), 'last-batch-part' ) ) {
	WP_CLI::error( 'Diagnostics skipped later batches.' );
}
WP_CLI::success( 'Diagnostic groups, cycles, permissions, batching and refresh verified.' );
