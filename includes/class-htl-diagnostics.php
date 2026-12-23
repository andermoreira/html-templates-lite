<?php
defined( 'ABSPATH' ) || exit;

/** Read-only report built on demand from saved templates and visible assignments. */
class HTL_Diagnostics {
	/** @var array<int,WP_Post> Visible templates by ID. */
	private $templates = array();
	/** @var array<int,bool> Templates with incoming references. */
	private $used = array();
	/** @var array<int,int[]> Resolved includes per template. */
	private $edges = array();
	/** @var array<string,array> Source and detail pairs by group. */
	private $groups = array(
		'includes'    => array(),
		'cycles'      => array(),
		'unavailable' => array(),
		'unused'      => array(),
	);

	public static function render() {
		if ( ! current_user_can( 'edit_htl_templates' ) ) {
			return;
		}
		$report = new self();
		$report->scan();
		$report->display();
	}

	private function scan() {
		$slugs = array();
		foreach ( HTL_Admin_List::sources( HTL_Post_Type::SLUG ) as $post ) {
			$this->templates[ $post->ID ] = $post;
			if ( '' !== $post->post_name && ( 'publish' === $post->post_status || ! isset( $slugs[ $post->post_name ] ) ) ) {
				$slugs[ $post->post_name ] = $post->ID;
			}
		}
		foreach ( $this->templates as $post ) {
			$html = get_post_meta( $post->ID, HTL_Metabox::META_HTML, true );
			foreach ( HTL_Renderer::include_slugs( $html ) as $slug ) {
				$target = $slugs[ $slug ] ?? 0;
				if ( ! $target || 'publish' !== $this->templates[ $target ]->post_status ) {
					$this->groups['includes'][] = array( $post, '{{include:' . $slug . '}} · ' . $this->reason( $target ) );
				}
				if ( $target ) {
					$this->edges[ $post->ID ][] = $target;
					if ( $target !== $post->ID ) {
						$this->used[ $target ] = true;
					}
				}
			}
		}
		$types  = apply_filters( 'htl_supported_post_types', array( 'post', 'page' ) );
		$filter = array(
			array(
				'key'     => HTL_Metabox::META_TEMPLATE_ID,
				'compare' => '>',
				'value'   => 0,
				'type'    => 'NUMERIC',
			),
		);
		if ( $types ) {
			foreach ( HTL_Admin_List::sources( $types, $filter ) as $post ) {
				$this->assignment( (int) get_post_meta( $post->ID, HTL_Metabox::META_TEMPLATE_ID, true ), $post );
			}
		}
		foreach ( HTL_Admin_List::settings_references() as list( $target, , $label ) ) {
			$this->assignment( $target, $label );
		}
		$visited = array();
		$path    = array();
		foreach ( $this->templates as $id => $post ) {
			if ( ! isset( $visited[ $id ] ) ) {
				$this->visit( $id, $visited, $path );
			}
			if ( ! isset( $this->used[ $id ] ) ) {
				$status                   = get_post_status_object( $post->post_status );
				$this->groups['unused'][] = array( $post, $status ? $status->label : $post->post_status );
			}
		}
	}

	private function assignment( $target, $source ) {
		$this->used[ $target ] = true;
		if ( ! isset( $this->templates[ $target ] ) || 'publish' !== $this->templates[ $target ]->post_status ) {
			$this->groups['unavailable'][] = array( $source, '#' . $target . ' · ' . $this->reason( $target ) );
		}
	}

	private function reason( $target ) {
		return isset( $this->templates[ $target ] )
			? __( 'Not published', 'html-templates-lite' )
			: __( 'Missing or inaccessible', 'html-templates-lite' );
	}

	/** Only edges back to the active path are cycles. Shared includes are valid. */
	private function visit( $id, &$visited, &$path ) {
		$visited[ $id ] = true;
		$path[ $id ]    = $this->templates[ $id ]->post_name;
		foreach ( $this->edges[ $id ] ?? array() as $next ) {
			if ( isset( $path[ $next ] ) ) {
				$cycle                    = array_slice( $path, array_search( $next, array_keys( $path ), true ) );
				$cycle[]                  = $path[ $next ];
				$this->groups['cycles'][] = array( $this->templates[ $id ], implode( ' → ', $cycle ) );
			} elseif ( ! isset( $visited[ $next ] ) ) {
				$this->visit( $next, $visited, $path );
			}
		}
		unset( $path[ $id ] );
	}

	private function display() {
		$labels   = array(
			'includes'    => __( 'Broken includes', 'html-templates-lite' ),
			'cycles'      => __( 'Circular dependencies', 'html-templates-lite' ),
			'unavailable' => __( 'Unavailable template assignments', 'html-templates-lite' ),
			'unused'      => __( 'No references found', 'html-templates-lite' ),
		);
		$settings = current_user_can( 'manage_options' ) ? admin_url( 'edit.php?post_type=' . HTL_Post_Type::SLUG . '&page=htl-archive-settings' ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Template diagnostics', 'html-templates-lite' ); ?></h1>
			<p>
				<?php
				/* translators: %d: Number of templates scanned. */
				printf( esc_html__( 'Templates checked: %d. Reload after saving your corrections.', 'html-templates-lite' ), count( $this->templates ) );
				?>
			</p>
			<p><?php esc_html_e( 'Only saved references you can access are checked. Verify external uses before deleting a template.', 'html-templates-lite' ); ?></p>
			<?php foreach ( $this->groups as $key => $rows ) : ?>
				<details class="postbox" id="htl-diagnostics-<?php echo esc_attr( $key ); ?>" <?php echo $rows && 'unused' !== $key ? 'open' : ''; ?>>
					<summary style="cursor:pointer;padding:12px"><strong><?php echo esc_html( $labels[ $key ] ); ?> (<?php echo count( $rows ); ?>)</strong></summary>
					<?php if ( $rows ) : ?>
						<table class="widefat striped">
							<thead><tr>
								<th scope="col"><?php esc_html_e( 'Source', 'html-templates-lite' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Details', 'html-templates-lite' ); ?></th>
							</tr></thead>
							<tbody>
							<?php foreach ( $rows as list( $source, $detail ) ) : ?>
								<?php
								if ( $source instanceof WP_Post ) {
									$label = $source->post_title . ' (#' . $source->ID . ')';
									$url   = current_user_can( 'edit_post', $source->ID ) ? get_edit_post_link( $source->ID, 'raw' ) : '';
								} else {
									$label = $source;
									$url   = $settings;
								}
								?>
								<tr>
									<td>
										<?php if ( $url ) : ?>
											<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $label ); ?>
										<?php endif; ?>
									</td>
									<td style="overflow-wrap:anywhere"><?php echo esc_html( $detail ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php else : ?>
						<p class="inside"><?php esc_html_e( 'No entries in this group.', 'html-templates-lite' ); ?></p>
					<?php endif; ?>
				</details>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
