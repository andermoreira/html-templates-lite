<?php
/**
 * HTL_Settings
 * ---------------------------------------------------------------------
 * Tela de Ajustes onde se escolhe QUAL template usar pra home, arquivos,
 * busca e 404 — situações que não têm um post individual pra guardar
 * essa escolha (ao contrário de post/página, que usam a metabox comum).
 *
 * Guardado como uma única option (array associativo: chave da condição
 * => ID do template). HTL_Renderer::resolve_archive_template() é quem
 * lê essa option na hora de decidir o que mostrar.
 *
 * Nota sobre a home: se o site usa uma Página estática como home
 * (Ajustes → Leitura → "Uma página estática"), a home é tratada como
 * post/página normal — configure o template dela na metabox de sempre,
 * naquela Página. O ajuste "home" aqui só entra em ação quando a home
 * mostra "Seus posts mais recentes" (ou quando existe uma Página de
 * posts separada da Página inicial).
 */

defined( 'ABSPATH' ) || exit;

class HTL_Settings {

	const OPTION_KEY   = 'htl_archive_templates';
	const SETTINGS_KEY = 'htl_archive_settings_group';
	const RULES_KEY    = 'htl_singular_rules';

	/**
	 * Fonte única das condições de arquivo: chave => callback de
	 * verificação do WordPress. A ORDEM importa — do mais específico
	 * (404) pro mais genérico (home), igual à hierarquia de templates do
	 * core. Tanto a tela de Ajustes (labels, sanitize) quanto o renderer
	 * (HTL_Renderer::resolve_archive_template) leem daqui, via
	 * archive_conditions(), pra as chaves nunca saírem de sincronia.
	 */
	const ARCHIVE_CONDITIONS = array(
		'404'      => 'is_404',
		'search'   => 'is_search',
		'author'   => 'is_author',
		'date'     => 'is_date',
		'tag'      => 'is_tag',
		'category' => 'is_category',
		'home'     => 'is_home',
	);

	/**
	 * As condições de arquivo (chave => callback), filtráveis por
	 * htl_archive_conditions. Centralizado aqui e reusado pelo renderer
	 * — antes cada classe declarava a própria cópia do array, e as
	 * chaves precisavam ser mantidas em sincronia na mão.
	 */
	public static function archive_conditions() {
		return apply_filters( 'htl_archive_conditions', self::ARCHIVE_CONDITIONS );
	}

	/** Hook da página de Ajustes — preenchido em register_page(), usado
	 *  pra enfileirar o JS das regras só nesta tela. */
	/** @var string */
	private $page_hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_page() {
		// Como submenu do próprio CPT de templates, em vez de uma nova
		// entrada solta no menu — é aqui que faz sentido a pessoa
		// procurar por isso.
		$this->page_hook = add_submenu_page(
			'edit.php?post_type=' . HTL_Post_Type::SLUG,
			__( 'Settings — Home and archives', 'html-templates-lite' ),
			__( 'Settings', 'html-templates-lite' ),
			'manage_options',
			'htl-archive-settings',
			array( $this, 'render_page' )
		);
	}

	/**
	 * O JS das regras (adicionar/remover linhas) só faz sentido na tela
	 * de Ajustes — nenhum asset extra nas demais telas.
	 */
	public function enqueue_assets( $hook ) {
		if ( '' === $this->page_hook || $hook !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style( 'htl-admin', HTL_PLUGIN_URL . 'assets/admin.css', array(), HTL_VERSION );
		wp_enqueue_script(
			'htl-settings',
			HTL_PLUGIN_URL . 'assets/settings.js',
			array(),
			HTL_VERSION,
			true
		);
	}

	public function register_setting() {
		register_setting(
			self::SETTINGS_KEY,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);

		register_setting(
			self::SETTINGS_KEY,
			self::RULES_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_rules' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Cada condição vira uma linha na tela (chave => label). A ORDEM
	 * aqui é de UI (do mais genérico pro mais específico) e é
	 * independente da ordem de RESOLUÇÃO em archive_conditions() — só o
	 * conjunto de chaves precisa coincidir. Filtrável pra rótulos
	 * customizados via htl_archive_condition_labels; quem adicionar uma
	 * condição nova precisa registrá-la TAMBÉM em htl_archive_conditions
	 * (callback), senão a linha é descartada aqui, pra não oferecer na
	 * tela uma condição que o renderer nunca vai saber resolver.
	 */
	public static function get_conditions() {
		$labels = apply_filters(
			'htl_archive_condition_labels',
			array(
				'home'     => __( 'Homepage / blog posts listing', 'html-templates-lite' ),
				'category' => __( 'Category archive (any category)', 'html-templates-lite' ),
				'tag'      => __( 'Tag archive (any tag)', 'html-templates-lite' ),
				'author'   => __( 'Author archive', 'html-templates-lite' ),
				'date'     => __( 'Date archive', 'html-templates-lite' ),
				'search'   => __( 'Search results', 'html-templates-lite' ),
				'404'      => __( '404 page (not found)', 'html-templates-lite' ),
			)
		);

		// Descarta qualquer chave sem callback de resolução correspondente
		// — mantém labels e condições em sincronia mesmo com os filtros.
		$resolvable = self::archive_conditions();

		return array_intersect_key( $labels, $resolvable );
	}

	/**
	 * Só aceita um ID se ele de fato apontar pra um template existente —
	 * mesmo cuidado de HTL_Metabox::save_template_picker(), pra não
	 * guardar uma referência "órfã" caso o formulário seja manipulado.
	 */
	public function sanitize( $value ) {
		$clean = array();

		if ( ! is_array( $value ) ) {
			return $clean;
		}

		foreach ( array_keys( self::get_conditions() ) as $key ) {
			$template_id = isset( $value[ $key ] ) ? absint( $value[ $key ] ) : 0;

			if ( $template_id && HTL_Post_Type::SLUG === get_post_type( $template_id ) ) {
				$clean[ $key ] = $template_id;
			}
		}

		return $clean;
	}

	/**
	 * Regras "template por tipo de conteúdo" — só aceita linhas completas
	 * e válidas: post type existente, template publicado do tipo certo e
	 * categoria saneada (vazia = todas).
	 */
	public function sanitize_rules( $value ) {
		$clean = array();

		if ( ! is_array( $value ) ) {
			return $clean;
		}

		foreach ( $value as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$post_type   = isset( $rule['post_type'] ) ? sanitize_key( wp_unslash( $rule['post_type'] ) ) : '';
			$category    = isset( $rule['category'] ) ? sanitize_title( wp_unslash( $rule['category'] ) ) : '';
			$template_id = isset( $rule['template_id'] ) ? absint( $rule['template_id'] ) : 0;

			if ( ! $post_type || ! post_type_exists( $post_type ) ) {
				continue;
			}

			if ( ! $template_id || HTL_Post_Type::SLUG !== get_post_type( $template_id ) ) {
				continue;
			}

			$clean[] = array(
				'post_type'   => $post_type,
				'category'    => $category,
				'template_id' => $template_id,
			);
		}

		return $clean;
	}

	/**
	 * Tipos de conteúdo disponíveis pra regras — os públicos, exceto o
	 * próprio CPT de templates (uma regra que casa com templates não tem
	 * sentido: eles já só são editáveis por quem tem unfiltered_html).
	 */
	private function get_rule_post_types() {
		$types = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $post_type ) {
			if ( HTL_Post_Type::SLUG === $post_type->name ) {
				continue;
			}

			$types[ $post_type->name ] = array(
				'label'      => $post_type->label,
				'categories' => is_object_in_taxonomy( $post_type->name, 'category' ),
			);
		}

		return $types;
	}

	/**
	 * As células de UMA linha de regra. $index pode ser '__IDX__' quando
	 * a linha é o molde clonado pelo JS (assets/settings.js substitui o
	 * placeholder pelo próximo índice livre).
	 */
	private function rule_row_fields( $index, $rule, $templates, $types, $categories ) {
		$post_type   = isset( $rule['post_type'] ) ? $rule['post_type'] : '';
		$category    = isset( $rule['category'] ) ? $rule['category'] : '';
		$template_id = isset( $rule['template_id'] ) ? (int) $rule['template_id'] : 0;

		ob_start();
		?>
		<td class="htl-rule-order">
			<span class="htl-rule-handle dashicons dashicons-menu" draggable="true" title="<?php esc_attr_e( 'Drag to reorder', 'html-templates-lite' ); ?>"></span>
			<strong class="htl-rule-number"></strong>
			<button type="button" class="button htl-rule-up" aria-label="<?php esc_attr_e( 'Move rule up', 'html-templates-lite' ); ?>"><span class="dashicons dashicons-arrow-up-alt2"></span></button>
			<button type="button" class="button htl-rule-down" aria-label="<?php esc_attr_e( 'Move rule down', 'html-templates-lite' ); ?>"><span class="dashicons dashicons-arrow-down-alt2"></span></button>
		</td>
		<td>
			<select name="<?php echo esc_attr( self::RULES_KEY ); ?>[<?php echo esc_attr( $index ); ?>][post_type]">
				<option value=""><?php esc_html_e( '— Choose —', 'html-templates-lite' ); ?></option>
				<?php foreach ( $types as $rule_pt => $details ) : ?>
					<option value="<?php echo esc_attr( $rule_pt ); ?>" data-categories="<?php echo $details['categories'] ? '1' : '0'; ?>" <?php selected( $post_type, $rule_pt ); ?>><?php echo esc_html( $details['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</td>
		<td>
			<select name="<?php echo esc_attr( self::RULES_KEY ); ?>[<?php echo esc_attr( $index ); ?>][category]">
				<option value=""><?php esc_html_e( '— All —', 'html-templates-lite' ); ?></option>
				<?php if ( '' !== $category && ! isset( $categories[ $category ] ) ) : ?>
					<option value="<?php echo esc_attr( $category ); ?>" selected data-missing="1"><?php echo esc_html( $category ); ?></option>
				<?php endif; ?>
				<?php foreach ( $categories as $slug => $name ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $category, $slug ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</td>
		<td>
			<select name="<?php echo esc_attr( self::RULES_KEY ); ?>[<?php echo esc_attr( $index ); ?>][template_id]">
				<option value="0"><?php esc_html_e( '— None —', 'html-templates-lite' ); ?></option>
				<?php foreach ( $templates as $rule_template ) : ?>
					<option value="<?php echo esc_attr( $rule_template->ID ); ?>" <?php selected( $template_id, $rule_template->ID ); ?>><?php echo esc_html( $rule_template->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
			<div class="htl-rule-warning" role="status" hidden></div>
		</td>
		<td>
			<button type="button" class="button-link htl-rule-remove" aria-label="<?php esc_attr_e( 'Remove rule', 'html-templates-lite' ); ?>"><?php esc_html_e( 'Remove', 'html-templates-lite' ); ?></button>
		</td>
		<?php
		return ob_get_clean();
	}

	public function render_page() {
		$option = get_option( self::OPTION_KEY, array() );
		$rules  = get_option( self::RULES_KEY, array() );

		if ( ! is_array( $rules ) ) {
			$rules = array();
		}

		// Reuse the same choices for saved rows and the client-side row template.
		$types      = $this->get_rule_post_types();
		$categories = wp_list_pluck( get_categories( array( 'hide_empty' => false ) ), 'name', 'slug' );
		$templates  = get_posts(
			array(
				'post_type'      => HTL_Post_Type::SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'HTML Templates Lite — Home and archives', 'html-templates-lite' ); ?></h1>
			<p>
				<?php esc_html_e( 'Choose a template for each situation below. Leave it as "None" to keep the normal theme in that case.', 'html-templates-lite' ); ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'If the homepage is a static Page (Settings → Reading), set its template directly on that Page, in the usual box — the "Homepage" setting here only applies when the home shows the latest posts.', 'html-templates-lite' ); ?>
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

			<form method="post" action="options.php">
				<?php settings_fields( self::SETTINGS_KEY ); ?>
				<table class="form-table" role="presentation">
					<?php foreach ( self::get_conditions() as $key => $label ) : ?>
						<tr>
							<th scope="row">
								<label for="htl-archive-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
							</th>
							<td>
								<select id="htl-archive-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]">
									<option value="0"><?php esc_html_e( '— None (use the theme) —', 'html-templates-lite' ); ?></option>
									<?php foreach ( $templates as $template ) : ?>
										<option value="<?php echo esc_attr( $template->ID ); ?>" <?php selected( isset( $option[ $key ] ) ? (int) $option[ $key ] : 0, $template->ID ); ?>>
											<?php echo esc_html( $template->post_title ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<h2><?php esc_html_e( 'Posts and pages by rule', 'html-templates-lite' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Applies a template to all posts of the chosen type (or of one category) without editing page by page. The manual choice in each post\'s metabox wins over the rule; if no rule matches, the theme is used.', 'html-templates-lite' ); ?>
				</p>

				<p><?php esc_html_e( 'The first matching rule wins. Drag or use the arrows to put specific categories first, then save changes.', 'html-templates-lite' ); ?></p>
				<div class="htl-rules-scroll">
				<table class="widefat striped" id="htl-rules-table"
					data-covered="<?php /* translators: %d: Earlier rule number. */ esc_attr_e( 'Rule #%d already covers this selection.', 'html-templates-lite' ); ?>"
					data-incompatible="<?php esc_attr_e( 'This category is unavailable for the selected content type.', 'html-templates-lite' ); ?>"
					data-moved="<?php /* translators: %d: New rule position. */ esc_attr_e( 'Rule moved to position %d.', 'html-templates-lite' ); ?>">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Priority', 'html-templates-lite' ); ?></th>
							<th><?php esc_html_e( 'Content type', 'html-templates-lite' ); ?></th>
							<th><?php esc_html_e( 'Category (optional)', 'html-templates-lite' ); ?></th>
							<th><?php esc_html_e( 'Template', 'html-templates-lite' ); ?></th>
							<th style="width:80px;"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'html-templates-lite' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rules as $rule_index => $rule ) : ?>
							<tr><?php echo $this->rule_row_fields( $rule_index, $rule, $templates, $types, $categories ); // phpcs:ignore WordPress.Security.EscapeOutput -- campos escapados dentro do método. ?></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<span class="screen-reader-text" id="htl-rule-status" aria-live="polite"></span>

				<p>
					<button type="button" class="button" id="htl-rule-add"><?php esc_html_e( 'Add rule', 'html-templates-lite' ); ?></button>
				</p>

				<script type="text/template" id="htl-rule-row-template">
					<tr><?php echo $this->rule_row_fields( '__IDX__', array(), $templates, $types, $categories ); // phpcs:ignore WordPress.Security.EscapeOutput -- campos escapados dentro do método. ?></tr>
				</script>

				<?php submit_button(); ?>
			</form>

			<p class="description">
				<?php esc_html_e( 'Tip: inside the template, use {{loop post_type="post" paged="true"}}...{{/loop}} to list posts — in category/tag/author/date/search archives, the loop automatically filters by the current item, no need to specify it. The {{pagination}} tag prints the page navigation.', 'html-templates-lite' ); ?>
			</p>
		</div>
		<?php
	}
}
