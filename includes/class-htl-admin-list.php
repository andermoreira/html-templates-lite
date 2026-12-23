<?php
/**
 * HTL_Admin_List
 * ---------------------------------------------------------------------
 * A metabox fica dentro de cada post individual — não dá pra "ver todos
 * de uma vez" sem essa tela. É uma lista de conveniência em
 * Ferramentas → Templates HTML Lite, mostrando quem usa template
 * customizado e QUAL template cada um usa (importante agora que um
 * template pode ser reusado em vários posts/páginas).
 */

defined( 'ABSPATH' ) || exit;

class HTL_Admin_List {

	public function __construct() {
		add_filter( 'manage_htl_template_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_htl_template_posts_custom_column', array( $this, 'render_usage' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_htl_export_template', array( $this, 'export_template' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'editor_usage' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_list' ) );
		add_action( 'admin_menu', array( $this, 'register_page' ) );
	}

	/** @var array<int,array> References for the current list page. */
	private $references = array();

	public static function trash_warning() {
		return __( 'Other content refers to this template. Moving it to the trash can change published pages. Continue?', 'html-templates-lite' );
	}

	public function enqueue_list( $hook ) {
		$screen = get_current_screen();
		if ( 'edit.php' !== $hook || ! $screen || HTL_Post_Type::SLUG !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script( 'htl-admin', HTL_PLUGIN_URL . 'assets/admin.js', array(), HTL_VERSION, true );
		wp_localize_script( 'htl-admin', 'htlEditorSettings', array( 'i18n' => array( 'trashWarning' => self::trash_warning() ) ) );
	}

	public function columns( $columns ) {
		$columns['htl_usage'] = __( 'Used by', 'html-templates-lite' );
		return $columns;
	}

	public function row_actions( $actions, $post ) {
		if ( HTL_Post_Type::SLUG === $post->post_type && 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
			$url                   = add_query_arg(
				array(
					'action'      => 'htl_export_template',
					'template_id' => $post->ID,
					'_wpnonce'    => wp_create_nonce( 'htl_export_' . $post->ID ),
				),
				admin_url( 'admin-post.php' )
			);
			$actions['htl_export'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Export JSON', 'html-templates-lite' )
			);
			$form_id               = 'htl-copy-' . $post->ID;
			HTL_Metabox::register_copy_form( $post->ID, $form_id );
			$actions['htl_copy'] = sprintf(
				'<button type="submit" class="button-link" form="%s">%s</button>',
				esc_attr( $form_id ),
				esc_html__( 'Save as copy', 'html-templates-lite' )
			);
		}
		return $actions;
	}

	/** Download only the fields supported by the editor's JSON importer. */
	public function export_template() {
		$id    = isset( $_REQUEST['template_id'] ) ? absint( $_REQUEST['template_id'] ) : 0;
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! $id || ! wp_verify_nonce( $nonce, 'htl_export_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Invalid template.', 'html-templates-lite' ), '', 403 );
		}

		$post = get_post( $id );
		if ( ! $post || HTL_Post_Type::SLUG !== $post->post_type || 'trash' === $post->post_status ) {
			wp_die( esc_html__( 'Invalid template.', 'html-templates-lite' ), '', 404 );
		}

		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'Content-Disposition: attachment; filename="htl-template-' . $id . '.json"' );
		}
		wp_send_json( array_merge( array( 'format' => 'html-templates-lite/1' ), self::template_fields( $post ) ) );
	}

	public static function template_fields( $post ) {
		return array(
			'title' => $post->post_title,
			'html'  => get_post_meta( $post->ID, HTL_Metabox::META_HTML, true ),
			'css'   => get_post_meta( $post->ID, HTL_Metabox::META_CSS, true ),
		);
	}

	/** Limit each query to a batch while retaining counts across all batches. */
	public static function sources( $types, $filters = array() ) {
		$page = 1;
		do {
			$items = get_posts(
				array(
					'post_type'              => $types,
					'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
					'orderby'                => 'ID',
					'posts_per_page'         => 100,
					'paged'                  => $page++,
					'update_post_term_cache' => false,
					'meta_query'             => $filters, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only reverse lookup for visible templates.
				)
			);
			foreach ( $items as $item ) {
				if ( current_user_can( 'read_post', $item->ID ) ) {
					yield $item;
				}
			}
			$batch_size = count( $items );
		} while ( 100 === $batch_size );
	}

	private function collect_references( $id ) {
		global $wp_query;
		$ids = array( $id );
		if ( isset( $wp_query->posts ) ) {
			foreach ( $wp_query->posts as $row ) {
				if ( $row instanceof WP_Post && HTL_Post_Type::SLUG === $row->post_type ) {
					$ids[] = $row->ID;
				}
			}
		}
		$ids      = array_unique( $ids );
		$slugs    = array();
		$includes = array( 'relation' => 'OR' );
		foreach ( $ids as $target ) {
			$this->references[ $target ] = array();
			$slug                        = get_post_field( 'post_name', $target );
			if ( 'trash' === get_post_status( $target ) ) {
				$slug = get_post_meta( $target, '_wp_desired_post_slug', true );
			}
			if ( '' !== $slug ) {
				$slugs[ $slug ] = $target;
				$includes[]     = array(
					'key'     => HTL_Metabox::META_HTML,
					'compare' => 'LIKE',
					'value'   => '{{include:' . $slug . '}}',
				);
			}
		}

		$manual = array(
			array(
				'key'     => HTL_Metabox::META_TEMPLATE_ID,
				'compare' => 'IN',
				'value'   => $ids,
			),
		);
		$types  = apply_filters( 'htl_supported_post_types', array( 'post', 'page' ) );
		foreach ( self::sources( $types, $manual ) as $item ) {
			$target = (int) get_post_meta( $item->ID, HTL_Metabox::META_TEMPLATE_ID, true );
			$this->references[ $target ]['manual'][ $item->ID ] = $item->ID;
		}
		if ( $slugs ) {
			foreach ( self::sources( HTL_Post_Type::SLUG, $includes ) as $item ) {
				$html = get_post_meta( $item->ID, HTL_Metabox::META_HTML, true );
				foreach ( HTL_Renderer::include_slugs( $html ) as $slug ) {
					$target = $slugs[ $slug ] ?? 0;
					if ( $target && $target !== $item->ID ) {
						$this->references[ $target ]['includes'][ $item->ID ] = $item->ID;
					}
				}
			}
		}
		foreach ( self::settings_references() as list( $target, $group, $label ) ) {
			if ( isset( $this->references[ $target ] ) ) {
				$this->references[ $target ][ $group ][] = $label;
			}
		}
	}

	public static function settings_references() {
		$labels = HTL_Settings::get_conditions();
		foreach ( (array) get_option( HTL_Settings::OPTION_KEY, array() ) as $condition => $target ) {
			if ( isset( $labels[ $condition ] ) && (int) $target > 0 ) {
				yield array( (int) $target, 'archives', $labels[ $condition ] );
			}
		}
		$position = 0;
		foreach ( (array) get_option( HTL_Settings::RULES_KEY, array() ) as $rule ) {
			++$position;
			if ( isset( $rule['template_id'], $rule['post_type'] ) && (int) $rule['template_id'] > 0 ) {
				$type  = get_post_type_object( $rule['post_type'] );
				$label = $type ? $type->labels->name : $rule['post_type'];
				/* translators: %d: Rule number. */
				$prefix = sprintf( __( 'Rule #%d', 'html-templates-lite' ), $position );
				yield array( (int) $rule['template_id'], 'rules', $prefix . ' · ' . $label . ( empty( $rule['category'] ) ? '' : ' · ' . $rule['category'] ) );
			}
		}
	}

	public function editor_usage( $post ) {
		if ( HTL_Post_Type::SLUG === $post->post_type && 'auto-draft' !== $post->post_status ) {
			echo '<div class="misc-pub-section"><strong>' . esc_html__( 'Used by', 'html-templates-lite' ) . '</strong>';
			$this->render_usage( 'htl_usage', $post->ID );
			echo '</div>';
		}
	}

	public function render_usage( $column, $id ) {
		if ( 'htl_usage' !== $column || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		if ( ! isset( $this->references[ $id ] ) ) {
			$this->collect_references( $id );
		}
		if ( empty( $this->references[ $id ] ) ) {
			echo '<div>' . esc_html__( 'No references found', 'html-templates-lite' ) . '</div>';
			return;
		}
		$labels = array(
			'manual'   => __( 'Direct assignments', 'html-templates-lite' ),
			'includes' => __( 'Included by', 'html-templates-lite' ),
			'archives' => __( 'Archives', 'html-templates-lite' ),
			'rules'    => __( 'Display rules', 'html-templates-lite' ),
		);
		echo '<div data-htl-referenced>';
		foreach ( $this->references[ $id ] as $group => $values ) {
			echo '<details><summary style="cursor:pointer">' . esc_html( $labels[ $group ] ) . ' (' . count( $values ) . ')</summary><ul>';
			foreach ( $values as $value ) {
				if ( 'manual' === $group || 'includes' === $group ) {
					$label = get_the_title( $value ) . ' (#' . $value . ')';
					$url   = current_user_can( 'edit_post', $value ) ? get_edit_post_link( $value, 'raw' ) : get_permalink( $value );
				} else {
					$label = $value;
					$url   = current_user_can( 'manage_options' ) ? admin_url( 'edit.php?post_type=' . HTL_Post_Type::SLUG . '&page=htl-archive-settings' ) : '';
				}
				echo '<li>';
				if ( $url ) {
					echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
				} else {
					echo esc_html( $label );
				}
				echo '</li>';
			}
			echo '</ul></details>';
		}
		echo '</div>';
	}

	public function register_page() {
		add_submenu_page(
			'edit.php?post_type=' . HTL_Post_Type::SLUG,
			__( 'Template diagnostics', 'html-templates-lite' ),
			__( 'Diagnostics', 'html-templates-lite' ),
			'edit_htl_templates',
			'htl-diagnostics',
			array( HTL_Diagnostics::class, 'render' )
		);
		add_management_page(
			__( 'Templates HTML Lite', 'html-templates-lite' ),
			__( 'Templates HTML Lite', 'html-templates-lite' ),
			'edit_posts',
			'htl-templates',
			array( $this, 'render_page' )
		);
	}

	/** Teto de linhas exibidas nesta tela de conveniência. Acima disso,
	 *  mostramos um aviso de truncamento em vez de omitir itens em
	 *  silêncio — a gestão real é feita nas telas nativas de cada tipo. */
	const LIST_LIMIT = 200;

	public function render_page() {
		// meta_query com compare '>' + type NUMERIC filtra só quem tem
		// um template de verdade escolhido (id > 0) — um select deixado
		// em "Nenhum" grava 0 e não deve aparecer aqui.
		$posts = get_posts(
			array(
				'post_type'      => apply_filters( 'htl_supported_post_types', array( 'post', 'page' ) ),
				'posts_per_page' => self::LIST_LIMIT,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => HTL_Metabox::META_TEMPLATE_ID,
						'value'   => '0',
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'HTML Templates Lite', 'html-templates-lite' ); ?></h1>
			<p><?php esc_html_e( 'The posts and pages below are using a custom HTML/CSS template instead of the theme.', 'html-templates-lite' ); ?></p>

			<?php if ( empty( $posts ) ) : ?>
				<p><?php esc_html_e( 'No page is using a template yet.', 'html-templates-lite' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Title', 'html-templates-lite' ); ?></th>
							<th><?php esc_html_e( 'Type', 'html-templates-lite' ); ?></th>
							<th><?php esc_html_e( 'Template in use', 'html-templates-lite' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'html-templates-lite' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $posts as $post ) :
							$template_id = (int) get_post_meta( $post->ID, HTL_Metabox::META_TEMPLATE_ID, true );
							?>
							<tr>
								<td><?php echo esc_html( get_the_title( $post ) ); ?></td>
								<td><?php echo esc_html( $post->post_type ); ?></td>
							<td>
								<?php if ( $template_id ) : ?>
									<?php if ( current_user_can( 'edit_post', $template_id ) ) : ?>
										<a href="<?php echo esc_url( (string) get_edit_post_link( $template_id ) ); ?>">
											<?php echo esc_html( get_the_title( $template_id ) ); ?>
										</a>
									<?php else : ?>
										<?php echo esc_html( get_the_title( $template_id ) ); ?>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( current_user_can( 'edit_post', $post->ID ) ) : ?>
									<a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>">
										<?php esc_html_e( 'Edit', 'html-templates-lite' ); ?>
									</a>
									|
								<?php endif; ?>
								<a href="<?php echo esc_url( (string) get_permalink( $post->ID ) ); ?>" target="_blank" rel="noopener noreferrer">
									<?php esc_html_e( 'View', 'html-templates-lite' ); ?>
								</a>
							</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( count( $posts ) >= self::LIST_LIMIT ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: %d: número máximo de itens listados nesta tela */
							esc_html__( 'Showing the first %d items. Manage the rest from the Posts and Pages screens.', 'html-templates-lite' ),
							(int) self::LIST_LIMIT
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>

			<?php
			// Esta tela abre pra edit_posts, mas as telas de destino exigem
			// mais (templates: unfiltered_html; Ajustes: manage_options) —
			// sem esse filtro, um Autor/Editor clicava e caía em "sem permissão".
			$can_manage_templates = current_user_can( 'edit_htl_templates' );
			$can_manage_settings  = current_user_can( 'manage_options' );
			?>
			<?php if ( $can_manage_templates || $can_manage_settings ) : ?>
			<p>
				<?php if ( $can_manage_templates ) : ?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . HTL_Post_Type::SLUG ) ); ?>" class="button">
					<?php esc_html_e( 'Manage templates', 'html-templates-lite' ); ?>
				</a>
				<?php endif; ?>
				<?php if ( $can_manage_settings ) : ?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . HTL_Post_Type::SLUG . '&page=htl-archive-settings' ) ); ?>" class="button">
					<?php esc_html_e( 'Home and archive settings', 'html-templates-lite' ); ?>
				</a>
				<?php endif; ?>
			</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
