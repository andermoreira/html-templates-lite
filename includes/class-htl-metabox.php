<?php
/**
 * HTL_Metabox
 * ---------------------------------------------------------------------
 * Duas telas diferentes, uma classe só:
 *
 *   1. Em post/página (e outros post types filtrados via
 *      htl_supported_post_types): um <select> simples — "qual template
 *      usar aqui?". Nenhum HTML/CSS é digitado nesta tela.
 *
 *   2. No custom post type "htl_template" (registrado por
 *      HTL_Post_Type): os campos de HTML e CSS de verdade, com editor
 *      de código nativo do WP.
 *
 * Essa separação é o que resolve a reusabilidade (item 5): o mesmo
 * template pode ser escolhido em N posts/páginas diferentes, porque o
 * conteúdo mora num lugar só.
 */

defined( 'ABSPATH' ) || exit;

class HTL_Metabox {

	// Chaves de post meta centralizadas aqui — evita strings mágicas
	// espalhadas pelas outras classes (elas leem estas constantes).
	const META_HTML        = '_htl_template_html'; // Vive nos posts "htl_template".
	const META_CSS         = '_htl_template_css';  // Vive nos posts "htl_template".
	const USE_THEME        = -1;
	const META_TEMPLATE_ID = '_htl_template_id';   // Vive nos posts/páginas normais — aponta pro template escolhido.
	const NONCE_ACTION     = 'htl_save_template';
	const NONCE_FIELD      = 'htl_nonce';

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'save_post', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'init', array( $this, 'register_meta_fields' ) );
		add_action( 'wp_ajax_htl_revision', array( $this, 'read_revision' ) );
		add_action( 'admin_post_htl_duplicate_template', array( $this, 'handle_duplicate' ) );
	}

	/**
	 * Em quais post types aparece o SELETOR de template (não o editor de
	 * HTML/CSS — esse é fixo no CPT htl_template). Filtro, de propósito:
	 * quem instalar o plugin pode adicionar um CPT próprio via
	 * functions.php, sem precisar editar o plugin.
	 *
	 *     add_filter( 'htl_supported_post_types', function ( $types ) {
	 *         $types[] = 'produto';
	 *         return $types;
	 *     } );
	 */
	private function get_supported_post_types() {
		return apply_filters( 'htl_supported_post_types', array( 'post', 'page' ) );
	}

	/**
	 * Registra os três meta keys do plugin no sistema de meta do
	 * WordPress. O motivo de fazer isso (em vez de só usar
	 * update_post_meta/get_post_meta direto, como na v0.1) é o argumento
	 * `revisions_enabled` — introduzido no WordPress 6.4 (ver
	 * wp_post_revision_meta_keys()). Com ele, o HTML/CSS de um template
	 * passa a ganhar uma revisão a cada salvamento, igual ao conteúdo de
	 * qualquer post — e "Restaurar esta revisão" passa a funcionar
	 * também pra esses campos. Isso resolve o item 4 da nossa lista de
	 * pendências.
	 *
	 * Em WordPress mais antigo que 6.4, este argumento é simplesmente
	 * ignorado pelo core — o plugin continua funcionando normalmente,
	 * só sem o histórico de revisão dos campos.
	 */
	public function register_meta_fields() {
		$common_args = array(
			'single'            => true,
			'show_in_rest'      => false,
			'revisions_enabled' => true,
		);

		// HTML/CSS só existem no CPT de template — registrar para todos os
		// post types criaria uma superfície de meta/revisionamento inútil
		// nos demais (e, com revisions_enabled, linhas de revisão sem
		// propósito em cada post comum salvo).
		register_post_meta( HTL_Post_Type::SLUG, self::META_HTML, array_merge( $common_args, array( 'type' => 'string' ) ) );
		register_post_meta( HTL_Post_Type::SLUG, self::META_CSS, array_merge( $common_args, array( 'type' => 'string' ) ) );

		// O seletor mora nos post types suportados. Se um plugin adicionar
		// um CPT próprio via htl_supported_post_types DEPOIS deste hook de
		// init, o meta dele não é registrado (o select continua
		// funcionando — o registro só afeta REST/revisões).
		foreach ( $this->get_supported_post_types() as $post_type ) {
			register_post_meta( $post_type, self::META_TEMPLATE_ID, array_merge( $common_args, array( 'type' => 'integer' ) ) );
		}
	}

	public function register_metabox() {
		// Metabox 1: o seletor, em post/página e no que mais for filtrado.
		foreach ( $this->get_supported_post_types() as $post_type ) {
			add_meta_box(
				'htl_template_picker',
				__( 'HTML Template/CSS (HTML Templates Lite)', 'html-templates-lite' ),
				array( $this, 'render_picker' ),
				$post_type,
				'normal',
				'high'
			);
		}

		// Metabox 2: o editor de HTML/CSS de verdade, só no CPT de template.
		add_meta_box(
			'htl_template_editor',
			__( 'Template content (HTML Templates Lite)', 'html-templates-lite' ),
			array( $this, 'render_editor' ),
			HTL_Post_Type::SLUG,
			'normal',
			'high'
		);
	}

	/**
	 * Carrega o editor de código NATIVO do WordPress (CodeMirror, já
	 * embutido no core desde a 4.9 — o mesmo motor do Editor de Temas em
	 * Aparência → Editor de Temas). Só faz sentido na tela do próprio
	 * template — é lá que existe HTML/CSS pra editar; nas telas de
	 * post/página normais agora só tem um <select>, sem asset extra
	 * nenhum precisando ser carregado.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		global $post;
		if ( ! $post || HTL_Post_Type::SLUG !== $post->post_type ) {
			return;
		}

		$html_settings = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
		$css_settings  = wp_enqueue_code_editor( array( 'type' => 'text/css' ) );

		wp_enqueue_script(
			'htl-admin',
			HTL_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery', 'code-editor' ),
			HTL_VERSION,
			true
		);

		// Nem todo post type usa a taxonomia "category" (páginas nunca
		// usam; muitos CPTs customizados também não). O JS usa esta
		// lista pra esconder o campo "Categoria" no helper de loop
		// quando o tipo escolhido não tiver essa taxonomia — em vez de
		// deixar o campo visível sem fazer efeito nenhum (melhoria
		// mapeada: evitar o loop "falhar silenciosamente" nesse caso).
		$post_types_with_category = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $public_post_type ) {
			if ( is_object_in_taxonomy( $public_post_type, 'category' ) ) {
				$post_types_with_category[] = $public_post_type;
			}
		}

		wp_localize_script(
			'htl-admin',
			'htlEditorSettings',
			array(
				'html'                  => $html_settings,
				'css'                   => $css_settings,
				'postTypesWithCategory' => $post_types_with_category,
				'previewId'             => $post->ID,
				'revisionNonce'         => wp_create_nonce( 'htl_revision_' . $post->ID ),
				'previewNonce'          => wp_create_nonce( 'htl_live_preview_' . $post->ID ),
				'customTags'            => has_filter( 'htl_template_tags' ),
				'i18n'                  => array(
					/* translators: %s: Local date and time. */
					'recoveryPending' => __( 'Local copy from %s. Automatic backup is paused until you recover or discard it.', 'html-templates-lite' ),
					'recoveryConfirm' => __( 'Replace the title, HTML and CSS in this editor with the local copy? Review the code before saving.', 'html-templates-lite' ),
					'recoveryDiscard' => __( 'Delete this local copy? The editor and WordPress will keep their current content.', 'html-templates-lite' ),
					'recoverySaved'   => __( 'Backed up in this browser. Save in WordPress to keep your changes.', 'html-templates-lite' ),
					'recoveryError'   => __( 'Local backup unavailable. Save in WordPress or export JSON before leaving.', 'html-templates-lite' ),
					/* translators: 1: Match count, 2: Active editor tab. */
					'replaceMatches'  => __( 'Replace all matches (%1$d) in %2$s?', 'html-templates-lite' ),
					'revisionBusy'    => __( 'Loading revision…', 'html-templates-lite' ),
					'revisionFailed'  => __( 'Revision unavailable. Refresh the editor and try again.', 'html-templates-lite' ),
					'revisionSame'    => __( 'The HTML and CSS match this revision.', 'html-templates-lite' ),
					'revisionDiff'    => __( '− Current editor lines · + Selected revision lines', 'html-templates-lite' ),
					'revisionConfirm' => __( 'Replace the current HTML and CSS with this revision? Unsaved code will be lost. The title will stay the same.', 'html-templates-lite' ),
					'revisionDone'    => __( 'Restored in the editor. Save to keep these changes.', 'html-templates-lite' ),
					'starterApplied'  => __( 'Starter applied. Review the code before saving.', 'html-templates-lite' ),
					'replaceStarter'  => __( 'Replace the current HTML and CSS with this starter? Your title will be kept.', 'html-templates-lite' ),
					'trashWarning'    => HTL_Admin_List::trash_warning(),
					'invalidFile'     => __( 'Invalid template JSON. Choose a file exported by HTML Templates Lite.', 'html-templates-lite' ),
					'replaceCode'     => __( 'Replace the title, HTML and CSS in this editor? Unsaved edits will be lost.', 'html-templates-lite' ),
					'imported'        => __( 'Imported into the editor. Review the code before saving.', 'html-templates-lite' ),
					'previewBusy'     => __( 'Updating preview…', 'html-templates-lite' ),
					'previewError'    => __( 'Preview unavailable. Check your connection and reopen the preview.', 'html-templates-lite' ),
					'fullScreen'      => __( 'Full screen', 'html-templates-lite' ),
					'exitScreen'      => __( 'Exit full screen', 'html-templates-lite' ),
					'nestedLoop'      => __( 'Nested loops are not supported.', 'html-templates-lite' ),
					'brokenLoop'      => __( 'Check the opening and closing loop tags.', 'html-templates-lite' ),
					'missingInclude'  => __( 'Template unavailable for inclusion', 'html-templates-lite' ),
					'unknownTag'      => __( 'Unrecognized tag', 'html-templates-lite' ),
					'checkPassed'     => __( 'No issues found in the checked tags.', 'html-templates-lite' ),
					'inserted'        => __( 'Inserted into the HTML, at the cursor position.', 'html-templates-lite' ),
					'insertFailed'    => __( 'Could not insert. Reload the page and try again.', 'html-templates-lite' ),
				),
			)
		);

		wp_enqueue_style( 'htl-admin', HTL_PLUGIN_URL . 'assets/admin.css', array(), HTL_VERSION );
	}

	/** Zero or missing means automatic. A negative sentinel explicitly bypasses rules. */
	public function render_picker( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$selected_id = (int) get_post_meta( $post->ID, self::META_TEMPLATE_ID, true );

		$templates = get_posts(
			array(
				'post_type'      => HTL_Post_Type::SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$rule_id   = HTL_Renderer::resolve_rule_template( $post->ID, $position );
		$automatic = __( 'Automatic — use theme', 'html-templates-lite' );
		if ( $position ) {
			$titles    = wp_list_pluck( $templates, 'post_title', 'ID' );
			$automatic = isset( $titles[ $rule_id ] )
				/* translators: 1: Rule number, 2: Template title. */
				? sprintf( __( 'Automatic — rule #%1$d · %2$s', 'html-templates-lite' ), $position, $titles[ $rule_id ] )
				/* translators: %d: Rule number. */
				: sprintf( __( 'Automatic — rule #%d unavailable, use theme', 'html-templates-lite' ), $position );
		}
		?>
		<p>
		<label for="htl_template_id"><strong><?php esc_html_e( 'Template to use instead of the theme', 'html-templates-lite' ); ?></strong></label><br />
		<select id="htl_template_id" name="htl_template_id" style="max-width:100%;width:100%;">
			<option value="0"<?php selected( $selected_id, 0 ); ?>><?php echo esc_html( $automatic ); ?></option>
			<option value="<?php echo esc_attr( self::USE_THEME ); ?>"<?php selected( $selected_id, self::USE_THEME ); ?>><?php esc_html_e( 'Always use theme (ignore rules)', 'html-templates-lite' ); ?></option>
				<?php foreach ( $templates as $template ) : ?>
					<option value="<?php echo esc_attr( $template->ID ); ?>" <?php selected( $selected_id, $template->ID ); ?>>
						<?php echo esc_html( $template->post_title ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>

		<?php if ( empty( $templates ) ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: %s: URL pra criar um novo template */
					wp_kses_post( __( 'No templates published yet. <a href="%s">Create a template</a> first.', 'html-templates-lite' ) ),
					esc_url( admin_url( 'post-new.php?post_type=' . HTL_Post_Type::SLUG ) )
				);
				?>
			</p>
		<?php endif; ?>

		<p class="description">
			<?php esc_html_e( 'The same template can be applied to multiple posts/pages — edit its content under HTML Templates → All Templates.', 'html-templates-lite' ); ?>
			<?php esc_html_e( 'Automatic follows the rules in HTML Templates → Settings after saving.', 'html-templates-lite' ); ?>
		</p>
		<?php
	}

	/** Keep each copy action outside WordPress's edit and list forms. */
	public static function register_copy_form( $template_id, $form_id ) {
		add_action(
			'admin_footer',
			static function () use ( $template_id, $form_id ) {
				?>
				<form id="<?php echo esc_attr( $form_id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="htl_duplicate_template">
					<input type="hidden" name="template_id" value="<?php echo esc_attr( $template_id ); ?>">
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'htl_duplicate_' . $template_id ) ); ?>">
				</form>
				<?php
			}
		);
	}

	private function has_revision_code( $id ) {
		return metadata_exists( 'post', $id, self::META_HTML ) && metadata_exists( 'post', $id, self::META_CSS );
	}

	public function read_revision() {
		$template_id = isset( $_POST['template_id'] ) ? absint( $_POST['template_id'] ) : 0;
		$revision_id = isset( $_POST['revision_id'] ) ? absint( $_POST['revision_id'] ) : 0;
		if ( ! check_ajax_referer( 'htl_revision_' . $template_id, 'nonce', false )
			|| ! $template_id || ! $revision_id || HTL_Post_Type::SLUG !== get_post_type( $template_id )
			|| 'trash' === get_post_status( $template_id ) || ! current_user_can( 'unfiltered_html' )
			|| ! current_user_can( 'edit_post', $template_id ) || wp_is_post_autosave( $revision_id )
			|| wp_is_post_revision( $revision_id ) !== $template_id || ! $this->has_revision_code( $revision_id ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success(
			array(
				'html' => get_post_meta( $revision_id, self::META_HTML, true ),
				'css'  => get_post_meta( $revision_id, self::META_CSS, true ),
			)
		);
	}

	private function render_history( $post ) {
		if ( 'auto-draft' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) || ! function_exists( 'wp_post_revision_meta_keys' ) ) {
			return;
		}
		$revisions = wp_get_post_revisions(
			$post->ID,
			array(
				'posts_per_page' => 20,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$revisions = array_filter(
			$revisions,
			function ( $revision ) {
				return ! wp_is_post_autosave( $revision ) && $this->has_revision_code( $revision->ID );
			}
		);
		if ( ! $revisions ) {
			return;
		}
		?>
		<details class="htl-transfer" id="htl-history">
			<summary><?php esc_html_e( 'Revision history', 'html-templates-lite' ); ?></summary>
			<p class="description"><?php esc_html_e( 'Compare saved code with the editor. Restoring changes only HTML and CSS until you save.', 'html-templates-lite' ); ?></p>
			<label for="htl-revision"><?php esc_html_e( 'Revision', 'html-templates-lite' ); ?></label>
			<select id="htl-revision">
				<option value=""><?php esc_html_e( 'Choose a revision', 'html-templates-lite' ); ?></option>
				<?php foreach ( $revisions as $revision ) : ?>
					<option value="<?php echo esc_attr( $revision->ID ); ?>"><?php echo esc_html( '#' . $revision->ID . ' · ' . get_the_date( '', $revision ) . ' · ' . get_the_time( '', $revision ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button" id="htl-restore" disabled><?php esc_html_e( 'Restore in editor', 'html-templates-lite' ); ?></button>
			<p id="htl-revision-status" role="status"></p>
			<pre id="htl-diff-html" aria-label="HTML" tabindex="0" hidden></pre>
			<pre id="htl-diff-css" aria-label="CSS" tabindex="0" hidden></pre>
		</details>
		<?php
	}

	/**
	 * Metabox 2 — aparece só no CPT htl_template: os campos de HTML e
	 * CSS de verdade, com o mesmo aviso de sanitização condicional da
	 * v0.1.
	 */
	public function render_editor( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$html = get_post_meta( $post->ID, self::META_HTML, true );
		$css  = get_post_meta( $post->ID, self::META_CSS, true );

		$can_use_raw_html = current_user_can( 'unfiltered_html' );
		?>
		<?php if ( 'auto-draft' !== $post->post_status ) : ?>
		<p>
			<a
				href="<?php echo esc_url( add_query_arg( 'htl_preview', $post->ID, home_url( '/' ) ) ); ?>"
				class="button"
				target="_blank"
				rel="noopener noreferrer"
			>
				<?php esc_html_e( 'Open saved version', 'html-templates-lite' ); ?>
			</a>
			<button type="submit" form="htl-copy-form" class="button"><?php esc_html_e( 'Save as copy', 'html-templates-lite' ); ?></button>
			<?php self::register_copy_form( $post->ID, 'htl-copy-form' ); ?>
			<br />
			<span class="description">
				<?php esc_html_e( 'These actions use the last saved version. Use Live preview to see unsaved edits.', 'html-templates-lite' ); ?>
			</span>
		</p>
	<?php endif; ?>

		<?php $htl_assets_dir = '' !== $post->post_name ? $this->assets_dir( $post->post_name ) : ''; ?>
		<?php if ( '' !== $htl_assets_dir ) : ?>
		<p class="description">
			<?php
			printf(
				/* translators: 1: tag {{assets_url}}, 2: caminho da pasta de assets do template */
				esc_html__( 'Asset folder for this template (upload css/js/fonts via FTP and reference them with %1$s in the HTML): %2$s', 'html-templates-lite' ),
				'<code>{{assets_url}}</code>',
				'<code>' . esc_html( $htl_assets_dir ) . '</code>'
			);
			?>
		</p>
	<?php endif; ?>

		<?php if ( ! $can_use_raw_html ) : ?>
			<p class="description">
				<?php esc_html_e( 'Your user does not have the "unfiltered_html" capability — saved HTML will be filtered for security (potentially dangerous tags and attributes are removed automatically).', 'html-templates-lite' ); ?>
			</p>
		<?php endif; ?>

		<div id="htl-workspace">
			<div id="htl-recovery" hidden
				data-scope="<?php echo esc_attr( admin_url() . ':' . get_current_user_id() ); ?>"
				data-template="<?php echo esc_attr( $post->ID ); ?>"
				data-fresh="<?php echo 'auto-draft' === $post->post_status ? '1' : '0'; ?>">
				<span id="htl-recovery-status" role="status"></span>
				<button type="button" class="button" id="htl-recover" hidden><?php esc_html_e( 'Recover local copy', 'html-templates-lite' ); ?></button>
				<button type="button" class="button-link" id="htl-discard" hidden><?php esc_html_e( 'Discard local copy', 'html-templates-lite' ); ?></button>
			</div>
			<?php $this->render_starters(); ?>
			<div id="htl-toolbar" hidden>
				<div role="tablist" aria-label="<?php esc_attr_e( 'Template code', 'html-templates-lite' ); ?>">
					<button type="button" id="htl-tab-html" role="tab" aria-controls="htl-panel-html" aria-selected="true">HTML</button>
					<button type="button" id="htl-tab-css" role="tab" aria-controls="htl-panel-css" aria-selected="false" tabindex="-1">CSS</button>
				</div>
				<span id="htl-dirty" role="status" hidden><?php esc_html_e( 'Unsaved changes', 'html-templates-lite' ); ?></span>
				<div class="htl-actions">
					<button type="button" class="button" id="htl-find-toggle" aria-expanded="false" aria-controls="htl-find-bar" aria-keyshortcuts="Control+f Meta+f"><?php esc_html_e( 'Find and replace', 'html-templates-lite' ); ?></button>
					<button type="button" class="button" id="htl-preview-toggle" aria-controls="htl-preview-panel" aria-expanded="false"><?php esc_html_e( 'Live preview', 'html-templates-lite' ); ?></button>
					<button type="button" class="button" id="htl-expand" aria-pressed="false"><?php esc_html_e( 'Full screen', 'html-templates-lite' ); ?></button>
					<button type="button" class="button button-primary" id="htl-save" aria-keyshortcuts="Control+s Meta+s"><?php esc_html_e( 'Save', 'html-templates-lite' ); ?></button>
				</div>
			</div>
			<div id="htl-find-bar" role="group" aria-label="<?php esc_attr_e( 'Find and replace', 'html-templates-lite' ); ?>" hidden>
				<div class="htl-find-row">
					<label for="htl-find"><?php esc_html_e( 'Find', 'html-templates-lite' ); ?></label>
					<input type="text" id="htl-find" autocomplete="off" spellcheck="false" aria-describedby="htl-find-help">
					<span id="htl-find-count" role="status"></span>
					<button type="button" class="button" id="htl-find-prev"><?php esc_html_e( 'Previous', 'html-templates-lite' ); ?></button>
					<button type="button" class="button" id="htl-find-next"><?php esc_html_e( 'Next', 'html-templates-lite' ); ?></button>
					<button type="button" class="button-link" id="htl-find-close"><?php esc_html_e( 'Close', 'html-templates-lite' ); ?></button>
				</div>
				<div class="htl-find-row">
					<label for="htl-replacement"><?php esc_html_e( 'Replace with', 'html-templates-lite' ); ?></label>
					<input type="text" id="htl-replacement" autocomplete="off" spellcheck="false">
					<button type="button" class="button" id="htl-replace"><?php esc_html_e( 'Replace', 'html-templates-lite' ); ?></button>
					<button type="button" class="button" id="htl-replace-all"><?php esc_html_e( 'Replace all', 'html-templates-lite' ); ?></button>
				</div>
				<p id="htl-find-help" class="description"><?php esc_html_e( 'Case-sensitive search in the active tab. Enter goes forward, Shift + Enter goes back.', 'html-templates-lite' ); ?></p>
				<div class="htl-find-context"><span id="htl-find-before"></span><mark id="htl-find-match"></mark><span id="htl-find-after"></span></div>
			</div>
			<div class="htl-panes">
				<div class="htl-source">
					<div id="htl-suggestions" role="group" aria-label="<?php esc_attr_e( 'Tag suggestions', 'html-templates-lite' ); ?>" hidden></div>
					<div id="htl-panel-html" class="htl-editor htl-editor--html">
						<label for="htl_template_html"><strong>HTML</strong></label>
						<textarea id="htl_template_html" name="htl_template_html" rows="14"><?php echo esc_textarea( $html ); ?></textarea>
					</div>
					<div id="htl-panel-css" class="htl-editor htl-editor--css">
						<label for="htl_template_css"><strong>CSS</strong></label>
						<textarea id="htl_template_css" name="htl_template_css" rows="10"><?php echo esc_textarea( $css ); ?></textarea>
					</div>
					<div class="htl-statusbar">
						<button type="button" class="button" id="htl-check-template"><?php esc_html_e( 'Check template', 'html-templates-lite' ); ?></button>
						<span id="htl-template-report" role="status" aria-live="polite"></span>
						<span class="htl-hint"><?php esc_html_e( 'Type {{ for tags', 'html-templates-lite' ); ?></span>
					</div>
				</div>
				<?php $this->render_preview_panel(); ?>
			</div>

			<details class="htl-loop-helper">
				<summary><?php esc_html_e( 'Insert post list', 'html-templates-lite' ); ?></summary>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Insert post list', 'html-templates-lite' ); ?></legend>
					<p class="description"><?php esc_html_e( 'Builds the {{loop}} block and inserts it into the HTML, at the cursor position.', 'html-templates-lite' ); ?></p>
					<div class="htl-loop-helper__fields">
						<label class="htl-loop-helper__field" for="htl-loop-post-type"><?php esc_html_e( 'Content type', 'html-templates-lite' ); ?>
							<select id="htl-loop-post-type">
								<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $htl_pt ) : ?>
									<option value="<?php echo esc_attr( $htl_pt->name ); ?>"><?php echo esc_html( $htl_pt->label ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label id="htl-loop-category-wrap" class="htl-loop-helper__field" for="htl-loop-category"><?php esc_html_e( 'Category', 'html-templates-lite' ); ?>
							<select id="htl-loop-category">
								<option value=""><?php esc_html_e( '— All —', 'html-templates-lite' ); ?></option>
								<?php foreach ( get_categories( array( 'hide_empty' => false ) ) as $htl_cat ) : ?>
									<option value="<?php echo esc_attr( $htl_cat->slug ); ?>"><?php echo esc_html( $htl_cat->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label class="htl-loop-helper__field" for="htl-loop-count"><?php esc_html_e( 'Count', 'html-templates-lite' ); ?>
							<input type="number" id="htl-loop-count" class="htl-loop-helper__count" value="5" min="1" max="50" />
						</label>
						<label class="htl-loop-helper__field" for="htl-loop-orderby"><?php esc_html_e( 'Order by', 'html-templates-lite' ); ?>
							<select id="htl-loop-orderby">
								<option value="date-desc" data-orderby="date" data-order="DESC"><?php esc_html_e( 'Date (newest first)', 'html-templates-lite' ); ?></option>
								<option value="date-asc" data-orderby="date" data-order="ASC"><?php esc_html_e( 'Date (oldest first)', 'html-templates-lite' ); ?></option>
								<option value="title-asc" data-orderby="title" data-order="ASC"><?php esc_html_e( 'Title (A–Z)', 'html-templates-lite' ); ?></option>
								<option value="title-desc" data-orderby="title" data-order="DESC"><?php esc_html_e( 'Title (Z–A)', 'html-templates-lite' ); ?></option>
								<option value="rand" data-orderby="rand"><?php esc_html_e( 'Random', 'html-templates-lite' ); ?></option>
							</select>
						</label>
						<div class="htl-loop-helper__paged">
							<label class="htl-loop-helper__paged-line">
								<input type="checkbox" id="htl-loop-paged" />
								<?php esc_html_e( 'Paginate this list', 'html-templates-lite' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'For home, category, tag, author, date or search. Inserts {{pagination}} and uses the archive page size (up to 50).', 'html-templates-lite' ); ?></p>
						</div>
					</div>
					<p>
						<button type="button" id="htl-loop-insert" class="button"><?php esc_html_e( 'Insert list into the HTML', 'html-templates-lite' ); ?></button>
					</p>
				</fieldset>
			</details>

			<?php $this->render_tag_reference( $post ); ?>

			<details class="htl-transfer">
				<summary><?php esc_html_e( 'Import and export JSON', 'html-templates-lite' ); ?></summary>
				<p class="description"><?php esc_html_e( 'Only the title, HTML and CSS are transferred. Import trusted files only. Open a new template to keep the original.', 'html-templates-lite' ); ?></p>
				<label for="htl-import"><?php esc_html_e( 'Import JSON', 'html-templates-lite' ); ?></label>
				<input type="file" id="htl-import" accept=".json,application/json">
				<button type="button" class="button" id="htl-export"><?php esc_html_e( 'Export JSON', 'html-templates-lite' ); ?></button>
				<p id="htl-transfer-status" role="status"></p>
			</details>

			<?php $this->render_history( $post ); ?>

			<p id="htl-insert-status" class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true"></p>
		</div>
		<?php
	}

	/** Starter code stays editable and does not create posts or dependencies. */
	private function render_starters() {
		$home     = '<a href="{{home_url}}">{{site_title}}</a>';
		$base     = ".htl-page { box-sizing: border-box; margin: auto; padding: clamp(1rem, 5vw, 5rem); color: #182f32; font: 1.1rem/1.65 system-ui, sans-serif; overflow-wrap: anywhere; }\n"
			. ".htl-page h1 { font: 600 clamp(2.2rem, 6vw, 5rem)/1.06 Georgia, serif; letter-spacing: -.035em; margin: .5em 0; }\n"
			. ".htl-page a { color: #12675e; text-underline-offset: .2em; }\n"
			. ".htl-page img { max-width: 100%; height: auto; }\n";
		$listing  = <<<'HTML'
  <section class="htl-results">
    {{loop paged="true"}}
    <article>
      <small>{{post_date}}</small>
      <h2><a href="{{permalink}}">{{post_title}}</a></h2>
      {{post_excerpt}}
    </article>
    {{/loop}}
  </section>
  {{pagination}}
</main>
HTML;
		$list_css = $base . ".htl-page { max-width: 76rem; }\n"
			. ".htl-results { display: grid; gap: 2rem; margin: 2rem 0; }\n"
			. ".htl-results article { border-top: 2px solid #12675e; padding-top: 1rem; }\n"
			. ".htl-results h2 { margin: .35em 0; line-height: 1.2; }\n";
		$search   = esc_html__( 'Search', 'html-templates-lite' );
		$models   = array(
			'blank'   => array(
				'title' => __( 'Blank page', 'html-templates-lite' ),
				'html'  => '',
				'css'   => '',
			),
			'article' => array(
				'title' => __( 'Blog article', 'html-templates-lite' ),
				'html'  => '<article class="htl-page htl-article">' . "\n  " . $home . "\n"
					. "  <h1>{{post_title}}</h1>\n  <p>{{post_author}} · {{post_date}}</p>\n"
					. "  <div>{{post_content}}</div>\n  {{post_categories}}\n</article>",
				'css'   => $base . ".htl-article { max-width: 54rem; }\n.htl-article > p { color: #536769; border-bottom: 1px solid #cad8d6; padding-bottom: 1.5rem; }",
			),
			'landing' => array(
				'title' => __( 'Landing page', 'html-templates-lite' ),
				'html'  => '<main class="htl-page htl-landing">' . "\n"
					. '  <header>' . "\n    " . $home . "\n    <h1>{{post_title}}</h1>\n    <p>{{site_tagline}}</p>\n"
					. '    <a href="#content">' . esc_html__( 'Learn more', 'html-templates-lite' ) . " ↓</a>\n  </header>\n"
					. '  <section id="content">{{post_content}}</section>' . "\n</main>",
				'css'   => $base . ".htl-landing { padding: 0; }\n.htl-landing header { background: #133f3b; color: white; text-align: center; padding: 12vh 6vw; }\n"
					. ".htl-landing header a { color: #def4ae; }\n.htl-landing header a:last-child { display: inline-block; margin-top: 1rem; padding: .6em 1.3em; border: 1px solid; border-radius: 2em; text-decoration: none; }\n"
					. '.htl-landing section { max-width: 62rem; margin: auto; padding: 3rem 6vw; }',
			),
			'archive' => array(
				'title' => __( 'Post listing', 'html-templates-lite' ),
				'html'  => '<main class="htl-page">' . "\n  " . $home . "\n  <h1>{{archive_title}}</h1>\n  {{archive_description}}\n" . $listing,
				'css'   => $list_css . '.htl-results { grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); }',
			),
			'search'  => array(
				'title' => __( 'Search results', 'html-templates-lite' ),
				'html'  => '<main class="htl-page">' . "\n  " . $home . "\n  <h1>" . esc_html__( 'Search results', 'html-templates-lite' ) . "</h1>\n"
					. '  <form action="{{home_url}}" method="get" role="search">' . "\n"
					. '    <label>' . $search . ' <input type="search" name="s" value="{{search_query}}"></label>' . "\n"
					. '    <button type="submit">' . $search . "</button>\n  </form>\n" . $listing,
				'css'   => $list_css . ".htl-page { max-width: 58rem; }\n.htl-page form { display: flex; flex-wrap: wrap; gap: .5rem; align-items: end; }\n"
					. ".htl-page label { flex: 1 1 15rem; min-width: 0; }\n.htl-page input, .htl-page button { font: inherit; padding: .5rem; border: 1px solid #12675e; }\n"
					. ".htl-page input { width: 100%; box-sizing: border-box; }\n.htl-page button { background: #12675e; color: white; cursor: pointer; }",
			),
			'404'     => array(
				'title' => __( '404 page', 'html-templates-lite' ),
				'html'  => '<main class="htl-page htl-missing">' . "\n  <strong>404</strong>\n  <h1>" . esc_html__( 'Page not found', 'html-templates-lite' ) . "</h1>\n"
					. '  <a href="{{home_url}}">← ' . esc_html__( 'Back to home', 'html-templates-lite' ) . "</a>\n</main>",
				'css'   => $base . ".htl-missing { text-align: center; background: #fcf5e8; min-height: 100vh; display: grid; place-content: center; }\n"
					. '.htl-missing strong { font: bold clamp(5rem, 18vw, 12rem)/1 Georgia, serif; color: #a54021; }',
			),
			'header'  => array(
				'title' => __( 'Site header', 'html-templates-lite' ),
				'html'  => '<header class="htl-masthead">' . "\n  " . $home . "\n  <span>{{site_tagline}}</span>\n</header>",
				'css'   => ".htl-masthead { padding: 1.5rem 5vw; display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; border-bottom: 1px solid #cad8d6; color: #536769; font: 1rem system-ui; }\n"
					. '.htl-masthead a { font: bold 1.6rem Georgia, serif; color: #133f3b; text-decoration: none; }',
			),
			'footer'  => array(
				'title' => __( 'Site footer', 'html-templates-lite' ),
				'html'  => '<footer class="htl-colophon">' . "\n  © {{current_year}} " . $home . "\n</footer>",
				'css'   => ".htl-colophon { padding: 2.5rem 5vw; color: white; background: #133f3b; font: 1rem system-ui; }\n.htl-colophon a { color: inherit; }",
			),
		);
		?>
		<details id="htl-starters" hidden>
			<summary><?php esc_html_e( 'Starter templates', 'html-templates-lite' ); ?></summary>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Choose a starter', 'html-templates-lite' ); ?></legend>
				<div class="htl-models">
					<?php foreach ( $models as $key => $model ) : ?>
						<label>
							<input type="radio" name="htl_starter" value="<?php echo esc_attr( $key ); ?>" data-starter="<?php echo esc_attr( wp_json_encode( $model, JSON_HEX_AMP | JSON_HEX_TAG ) ); ?>" <?php checked( 'article', $key ); ?>>
							<span class="htl-sample htl-sample--<?php echo esc_attr( $key ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $model['title'] ); ?>
						</label>
					<?php endforeach; ?>
				</div>
				<button type="button" class="button button-primary" id="htl-use-starter"><?php esc_html_e( 'Use starter', 'html-templates-lite' ); ?></button>
				<span class="description"><?php esc_html_e( 'Review the HTML and CSS before saving.', 'html-templates-lite' ); ?></span>
			</fieldset>
		</details>
		<span id="htl-starter-status" class="screen-reader-text" role="status"></span>
		<?php
	}

	/** Provide recent public content for the live preview. */
	private function render_preview_panel() {
		$items = get_posts(
			array(
				'post_type'      => $this->get_supported_post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 30,
				'has_password'   => false,
			)
		);
		?>
		<section id="htl-preview-panel" hidden>
			<div class="htl-preview-controls">
				<select id="htl-preview-context" aria-label="<?php esc_attr_e( 'Preview content', 'html-templates-lite' ); ?>">
					<option value="0"><?php esc_html_e( 'Current template', 'html-templates-lite' ); ?></option>
					<option value="archive"><?php esc_html_e( 'Generic archive', 'html-templates-lite' ); ?></option>
					<?php foreach ( $items as $item ) : ?>
						<?php if ( is_post_publicly_viewable( $item ) && current_user_can( 'read_post', $item->ID ) ) : ?>
							<option value="<?php echo esc_attr( $item->ID ); ?>"><?php echo esc_html( get_the_title( $item ) . ' (#' . $item->ID . ')' ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
				<select id="htl-preview-device" aria-label="<?php esc_attr_e( 'Viewport width', 'html-templates-lite' ); ?>">
					<option value="1280"><?php esc_html_e( 'Desktop · 1280 px', 'html-templates-lite' ); ?></option>
					<option value="768"><?php esc_html_e( 'Tablet · 768 px', 'html-templates-lite' ); ?></option>
					<option value="390"><?php esc_html_e( 'Mobile · 390 px', 'html-templates-lite' ); ?></option>
				</select>
			</div>
			<div id="htl-preview-stage">
				<iframe id="htl-preview-frame" title="<?php esc_attr_e( 'Live preview', 'html-templates-lite' ); ?>" sandbox="" referrerpolicy="no-referrer"></iframe>
			</div>
			<div class="htl-preview-note">
				<span id="htl-preview-status" role="status"></span>
				<?php esc_html_e( 'Unsaved preview. Scripts and form submissions are disabled.', 'html-templates-lite' ); ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Click-to-insert tag reference under the HTML editor: groups by
	 * context, chips for simple tags, pickers only where WordPress has
	 * a real choice (include slug, menu location).
	 */
	private function render_tag_reference( $post ) {
		$include_templates = $this->get_includable_templates( (int) $post->ID );
		$menu_locations    = get_registered_nav_menus();
		?>
		<details class="htl-tag-reference">
			<summary><?php esc_html_e( 'Template tags', 'html-templates-lite' ); ?></summary>
			<div class="htl-tag-reference__body">
				<p class="description"><?php esc_html_e( 'Click to insert into the HTML, at the cursor position.', 'html-templates-lite' ); ?></p>

				<div class="htl-tag-reference__group">
					<p class="htl-tag-reference__group-title"><?php esc_html_e( 'Site (any template)', 'html-templates-lite' ); ?></p>
					<ul class="htl-tag-reference__list">
						<?php
						$this->render_tag_chip( '{{home_url}}', __( 'Homepage URL', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{site_title}}', __( 'Site name', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{site_tagline}}', __( 'Site tagline', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{current_year}}', __( 'Current year', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{assets_url}}', __( "URL of this template's file folder", 'html-templates-lite' ) );
						?>
					</ul>
				</div>

				<div class="htl-tag-reference__group">
					<p class="htl-tag-reference__group-title"><?php esc_html_e( 'Post content (the page or a loop item)', 'html-templates-lite' ); ?></p>
					<ul class="htl-tag-reference__list">
						<?php
						$this->render_tag_chip( '{{post_title}}', __( 'Title', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{post_content}}', __( 'Content', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{post_excerpt}}', __( 'Excerpt', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{post_date}}', __( 'Date', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{post_author}}', __( 'Author', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{post_categories}}', __( 'Category links', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{post_tags}}', __( 'Tag links', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{featured_image}}', __( 'Featured image URL (use in an img src)', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{permalink}}', __( 'Permalink URL', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{comment_form}}', __( 'Comment form', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{comments_list}}', __( 'Comments list', 'html-templates-lite' ) );
						?>
					</ul>
				</div>

				<div class="htl-tag-reference__group">
					<p class="htl-tag-reference__group-title"><?php esc_html_e( 'Custom field', 'html-templates-lite' ); ?></p>
					<p class="description"><?php esc_html_e( 'Replace chave with the field name. Keys that start with _ are not output.', 'html-templates-lite' ); ?></p>
					<ul class="htl-tag-reference__list">
						<?php
						$this->render_tag_chip( '{{meta:chave}}', __( 'Field value as text', 'html-templates-lite' ), 'chave' );
						$this->render_tag_chip( '{{meta_url:chave}}', __( 'Field value as a URL', 'html-templates-lite' ), 'chave' );
						?>
					</ul>
				</div>

				<div class="htl-tag-reference__group">
					<p class="htl-tag-reference__group-title"><?php esc_html_e( 'Include template and menu', 'html-templates-lite' ); ?></p>
					<div class="htl-tag-reference__pickers">
						<div class="htl-tag-reference__picker">
							<label<?php echo empty( $include_templates ) ? '' : ' for="htl-include-template"'; ?>><?php esc_html_e( 'Template to include', 'html-templates-lite' ); ?></label>
							<?php if ( empty( $include_templates ) ) : ?>
								<p class="description"><?php esc_html_e( 'No other templates published. Publish a header or footer to include it here.', 'html-templates-lite' ); ?></p>
							<?php else : ?>
								<div class="htl-tag-reference__picker-controls">
									<select id="htl-include-template">
										<?php foreach ( $include_templates as $include_template ) : ?>
											<option value="<?php echo esc_attr( $include_template->post_name ); ?>">
												<?php
												echo esc_html(
													'' !== $include_template->post_title
														? $include_template->post_title . ' (' . $include_template->post_name . ')'
														: $include_template->post_name
												);
												?>
											</option>
										<?php endforeach; ?>
									</select>
									<button type="button" id="htl-include-insert" class="button"><?php esc_html_e( 'Insert include', 'html-templates-lite' ); ?></button>
								</div>
							<?php endif; ?>
						</div>
						<div class="htl-tag-reference__picker">
							<label<?php echo empty( $menu_locations ) ? '' : ' for="htl-menu-location"'; ?>><?php esc_html_e( 'Menu location', 'html-templates-lite' ); ?></label>
							<?php if ( empty( $menu_locations ) ) : ?>
								<p class="description"><?php esc_html_e( 'This theme has not registered menu locations. Create a menu under Appearance → Menus.', 'html-templates-lite' ); ?></p>
							<?php else : ?>
								<div class="htl-tag-reference__picker-controls">
									<select id="htl-menu-location">
										<?php foreach ( $menu_locations as $location_slug => $location_label ) : ?>
											<option value="<?php echo esc_attr( $location_slug ); ?>"><?php echo esc_html( $location_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<button type="button" id="htl-menu-insert" class="button"><?php esc_html_e( 'Insert menu', 'html-templates-lite' ); ?></button>
								</div>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<div class="htl-tag-reference__group">
					<p class="htl-tag-reference__group-title"><?php esc_html_e( 'Archive, home and search', 'html-templates-lite' ); ?></p>
					<ul class="htl-tag-reference__list">
						<?php
						$this->render_tag_chip( '{{archive_title}}', __( 'Archive title', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{archive_description}}', __( 'Archive description', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{search_query}}', __( 'Search term', 'html-templates-lite' ) );
						$this->render_tag_chip( '{{pagination}}', __( 'Page navigation; hidden when there is only one page', 'html-templates-lite' ) );
						?>
					</ul>
				</div>
			</div>
		</details>
		<?php
	}

	/**
	 * One click-to-insert chip plus a one-line meaning. $select is a
	 * substring to highlight after insert (the "chave" placeholder).
	 */
	private function render_tag_chip( $tag, $description, $select = '' ) {
		$insert_label = sprintf(
			/* translators: %s: template tag, e.g. {{post_title}} */
			__( 'Insert %s into the HTML', 'html-templates-lite' ),
			$tag
		);
		?>
		<li class="htl-tag-reference__item">
			<button
				type="button"
				class="htl-tag"
				data-htl-insert="<?php echo esc_attr( $tag ); ?>"
				<?php if ( '' !== $select ) : ?>
					data-htl-select="<?php echo esc_attr( $select ); ?>"
				<?php endif; ?>
				aria-label="<?php echo esc_attr( $insert_label ); ?>"
			><?php echo esc_html( $tag ); ?></button>
			<span class="description"><?php echo esc_html( $description ); ?></span>
		</li>
		<?php
	}

	/**
	 * Published templates that can be {{include}}d from $current_id —
	 * excludes the template being edited and any without a slug.
	 */
	private function get_includable_templates( $current_id ) {
		$templates = get_posts(
			array(
				'post_type'      => HTL_Post_Type::SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'post__not_in'   => array( $current_id ),
			)
		);

		$usable = array();
		foreach ( $templates as $template ) {
			if ( '' !== $template->post_name ) {
				$usable[] = $template;
			}
		}

		return $usable;
	}

	/**
	 * Um único hook de save_post, com as três checagens padrão de
	 * segurança que todo save handler do WP deveria ter — e então
	 * delega pro método certo dependendo de QUAL das duas telas foi
	 * salva.
	 */
	public function save( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// A revisão criada no mesmo request dispara save_post de novo, com
		// o $_POST ainda presente; get_post_type() seria 'revision' e cairia
		// no ramo do seletor, gravando _htl_template_id = 0 no pai (o meta
		// de revisão é copiado pelo core via revisions_enabled).
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( HTL_Post_Type::SLUG === get_post_type( $post_id ) ) {
			$this->save_template_content( $post_id );
		} else {
			$this->save_template_picker( $post_id );
		}
	}

	/**
	 * Salva qual template foi escolhido num post/página comum.
	 */
	private function save_template_picker( $post_id ) {
		$value = isset( $_POST['htl_template_id'] ) ? sanitize_text_field( wp_unslash( $_POST['htl_template_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- save() verifies the nonce before dispatching.
		if ( (string) self::USE_THEME !== $value && ! preg_match( '/^[0-9]+$/', $value ) ) {
			return;
		}
		$template_id = (int) $value;

		if ( $template_id > 0 && HTL_Post_Type::SLUG !== get_post_type( $template_id ) ) {
			$template_id = 0;
		}

		update_post_meta( $post_id, self::META_TEMPLATE_ID, $template_id );
	}

	/**
	 * Salva o HTML/CSS de um template (post do tipo htl_template).
	 */
	private function save_template_content( $post_id ) {
		if ( isset( $_POST['htl_template_html'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- save() verifies the nonce before dispatching.
			$raw_html = wp_unslash( $_POST['htl_template_html'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- HTML is sanitized conditionally below; save() verifies the nonce.

			// Só quem tem a capability unfiltered_html (administradores,
			// por padrão, em instalação single-site) pode salvar HTML
			// 100% livre. Qualquer outro papel tem o conteúdo passado
			// pelo wp_kses_post — a MESMA sanitização que o WordPress já
			// aplica ao conteúdo normal de um post.
			$sanitized_html = current_user_can( 'unfiltered_html' )
				? $raw_html
				: wp_kses_post( $raw_html );

			// WordPress unslashes metadata on write. Preserve literal backslashes.
			update_post_meta( $post_id, self::META_HTML, wp_slash( $sanitized_html ) );
		}

		if ( isset( $_POST['htl_template_css'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- save() verifies the nonce before dispatching.
			$raw_css = wp_unslash( $_POST['htl_template_css'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- CSS is stripped below; save() verifies the nonce.

			// O CSS vai impresso dentro de uma tag <style> — remove TODA
			// marcação HTML (wp_strip_all_tags cobre </style> em qualquer
			// combinação de caixa, além de blocos <style>/<script> inteiros),
			// então ninguém consegue fechar a tag antecipadamente e injetar
			// HTML/script. Mesma abordagem do "CSS Adicional" do
			// Customizador. wp_strip_all_tags() preserva quebras de linha.
			$safe_css = wp_strip_all_tags( $raw_css );

			update_post_meta( $post_id, self::META_CSS, wp_slash( $safe_css ) );
		}

		// Garante que a pasta de assets do template existe (o usuário envia
		// os arquivos por FTP/gerenciador do host — o plugin não faz upload,
		// pra não criar superfície de ataque). Falha silenciosa se uploads
		// não for gravável: a tag {{assets_url}} continua apontando pro
		// lugar certo, só não haverá pasta ainda.
		$slug = (string) get_post_field( 'post_name', $post_id );

		if ( '' !== $slug ) {
			$upload_dir = wp_upload_dir();
			wp_mkdir_p( trailingslashit( $upload_dir['basedir'] ) . 'htl-templates/' . $slug );
		}
	}

	/**
	 * Caminho absoluto da pasta de assets de um template, a partir do
	 * slug — usada pra criar a pasta no salvamento e exibi-la na tela de
	 * edição (quem envia os arquivos por FTP precisa do caminho).
	 */
	private function assets_dir( $slug ) {
		$upload_dir = wp_upload_dir();

		return trailingslashit( $upload_dir['basedir'] ) . 'htl-templates/' . $slug;
	}

	/**
	 * Handler do botão "Salvar como cópia" — cria um novo template
	 * (rascunho) com o mesmo HTML/CSS do original, útil pra partir de
	 * um template parecido em vez de começar do zero.
	 */
	public function handle_duplicate() {
		$template_id = isset( $_REQUEST['template_id'] ) ? absint( $_REQUEST['template_id'] ) : 0;

		check_admin_referer( 'htl_duplicate_' . $template_id );

		if ( ! $template_id || HTL_Post_Type::SLUG !== get_post_type( $template_id ) ) {
			wp_die( esc_html__( 'Invalid template.', 'html-templates-lite' ) );
		}

		if ( ! current_user_can( 'edit_post', $template_id ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this template.', 'html-templates-lite' ) );
		}

		$original = get_post( $template_id );

		// A checagem de get_post_type acima já garante que o post existe,
		// mas entre aquela leitura e esta o post pode ter sido apagado
		// (outra aba, outro usuário) — guard explícito pra não acessar
		// ->post_title num null logo abaixo.
		if ( ! $original ) {
			wp_die( esc_html__( 'Invalid template.', 'html-templates-lite' ) );
		}

		$groups = wp_get_post_terms( $template_id, HTL_Post_Type::GROUP, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $groups ) ) {
			wp_die( esc_html__( 'Could not read template categories.', 'html-templates-lite' ) );
		}
		$new_id = wp_insert_post(
			array(
				'post_type'   => HTL_Post_Type::SLUG,
				'post_status' => 'draft',
				'tax_input'   => array( HTL_Post_Type::GROUP => $groups ),
				/* translators: %s: título do template original */
				'post_title'  => sprintf( __( '%s (copy)', 'html-templates-lite' ), $original->post_title ),
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html__( 'Could not create the template copy.', 'html-templates-lite' ) );
		}

		// Copia o HTML/CSS direto do original — quem chegou até aqui já
		// comprovou ter permissão de editá-lo (checagem acima), então
		// não precisa passar de novo pela sanitização condicional de
		// save_template_content(); é o mesmo conteúdo, só num post novo.
		update_post_meta( $new_id, self::META_HTML, wp_slash( get_post_meta( $template_id, self::META_HTML, true ) ) );
		update_post_meta( $new_id, self::META_CSS, wp_slash( get_post_meta( $template_id, self::META_CSS, true ) ) );

		wp_safe_redirect( get_edit_post_link( $new_id, 'raw' ) );
		exit;
	}
}
