<?php
/**
 * Roda SÓ quando o usuário clica em "Excluir" na tela de Plugins (não em
 * "Desativar"). Remove todo post meta criado pelo plugin E os posts do
 * custom post type "htl_template" — antes só limpávamos o meta, mas
 * agora o conteúdo em si mora em posts de verdade, então também
 * precisam ser apagados na desinstalação.
 *
 * As diretrizes de revisão do WordPress.org pedem explicitamente que
 * plugins limpem o que criaram no banco ao serem desinstalados.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$meta_keys = array( '_htl_template_html', '_htl_template_css', '_htl_template_id' );

foreach ( $meta_keys as $meta_key ) {
	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- só roda uma vez, no momento da desinstalação.
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $meta_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- uninstall must remove all matching plugin metadata.
}

// Remove também os posts do tipo "htl_template" em si — não só o post
// meta que apontava pra eles.
$templates = get_posts(
	array(
		'post_type'      => 'htl_template',
		// get_post_stati() inclui auto-draft e trash, que o valor 'any'
		// deixa de fora (exclude_from_search) — sem isso sobrariam posts
		// órfãos no banco após a desinstalação.
		'post_status'    => get_post_stati(),
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);

foreach ( $templates as $template_id ) {
	wp_delete_post( $template_id, true ); // true = ignora a lixeira, apaga de vez.
}

// Remove a option com os templates escolhidos pra home/arquivos/busca/404.
delete_option( 'htl_archive_templates' );

// Remove a option com as regras de exibição (template por tipo de
// conteúdo). As pastas de assets em uploads/htl-templates/ são
// deliberadamente mantidas: são arquivos do usuário.
delete_option( 'htl_singular_rules' );

// Remove only the plugin's private taxonomy, never the site's categories.
if ( ! taxonomy_exists( 'htl_group' ) ) {
	register_taxonomy( 'htl_group', 'htl_template', array( 'public' => false ) );
}
$htl_groups = get_terms(
	array(
		'taxonomy'   => 'htl_group',
		'hide_empty' => false,
		'fields'     => 'ids',
	)
);
if ( ! is_wp_error( $htl_groups ) ) {
	foreach ( $htl_groups as $htl_group ) {
		wp_delete_term( $htl_group, 'htl_group' );
	}
}
