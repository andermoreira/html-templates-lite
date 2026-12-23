<?php
defined( 'ABSPATH' ) || exit;

/** Transfer saved templates and their include graph without applying them to the site. */
class HTL_Bundle {
	const FORMAT = 'html-templates-lite/bundle/1';
	const LIMIT  = 100;

	public function __construct() {
		add_filter( 'bulk_actions-edit-htl_template', array( $this, 'actions' ) );
		add_filter( 'handle_bulk_actions-edit-htl_template', array( $this, 'download' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'form' ) );
		add_action( 'admin_post_htl_import_bundle', array( $this, 'upload' ) );
	}

	public function actions( $actions ) {
		if ( current_user_can( 'edit_htl_templates' ) ) {
			$actions['htl_export_bundle'] = __( 'Export JSON with dependencies', 'html-templates-lite' );
		}
		return $actions;
	}

	private function invalid() {
		return new WP_Error( 'htl_invalid_bundle', __( 'Invalid or incomplete bundle. Check the format, template slugs and included templates.', 'html-templates-lite' ) );
	}

	private function dependencies( $html ) {
		preg_match_all( HTL_Renderer::INCLUDE_PATTERN, $html, $matches );
		return array_unique( array_map( 'strtolower', $matches[1] ) );
	}

	private function too_large() {
		return new WP_Error( 'htl_bundle_limit', __( 'Choose a smaller bundle. The limit is 100 templates and 2 MiB per file.', 'html-templates-lite' ) );
	}

	public function build( $ids ) {
		if ( ! $ids || ! current_user_can( 'edit_htl_templates' ) ) {
			return $this->invalid();
		}
		$queue = array_fill_keys( array_map( 'absint', $ids ), true );
		$items = array();
		$seen  = array();
		$size  = 0;
		while ( $queue ) {
			$id = array_key_first( $queue );
			unset( $queue[ $id ] );
			if ( count( $items ) >= self::LIMIT ) {
				return $this->too_large();
			}
			$post = $id ? get_post( $id ) : null;
			if ( ! $post || HTL_Post_Type::SLUG !== $post->post_type || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $id ) ) {
				return $this->invalid();
			}
			$seen[ $id ] = true;
			$slug        = $post->post_name;
			if ( ! preg_match( '/^[a-z0-9-]{1,200}$/D', $slug ) ) {
				$slug = 'htl-draft-' . $id;
			}
			$item  = array_merge( array( 'slug' => $slug ), HTL_Admin_List::template_fields( $post ) );
			$size += strlen( $item['html'] ) + strlen( $item['css'] ) + strlen( $item['title'] );
			if ( $size > 2 * MB_IN_BYTES ) {
				return $this->too_large();
			}
			if ( isset( $items[ $slug ] ) ) {
				return $this->invalid();
			}
			$items[ $slug ] = $item;
			foreach ( $this->dependencies( $item['html'] ) as $dependency ) {
				$child = get_page_by_path( $dependency, OBJECT, HTL_Post_Type::SLUG );
				if ( ! $child || HTL_Post_Type::SLUG !== $child->post_type || 'publish' !== $child->post_status ) {
					return $this->invalid();
				}
				if ( ! isset( $seen[ $child->ID ] ) ) {
					$queue[ $child->ID ] = true;
				}
				if ( count( $queue ) + count( $items ) > self::LIMIT ) {
					return $this->too_large();
				}
			}
		}
		return array(
			'format'    => self::FORMAT,
			'templates' => array_values( $items ),
		);
	}

	public function download( $redirect, $action, $ids ) {
		if ( 'htl_export_bundle' !== $action ) {
			return $redirect;
		}
		check_admin_referer( 'bulk-posts' );
		$bundle = $this->build( $ids );
		if ( is_wp_error( $bundle ) ) {
			wp_die( esc_html( $bundle->get_error_message() ) );
		}
		if ( strlen( wp_json_encode( $bundle ) ) > 2 * MB_IN_BYTES ) {
			wp_die( esc_html( $this->too_large()->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Disposition: attachment; filename="htl-bundle.json"' );
		wp_send_json( $bundle );
	}

	public function form() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-htl_template' !== $screen->id || ! current_user_can( 'edit_htl_templates' ) ) {
			return;
		}
		?>
		<details class="notice notice-info">
			<summary style="cursor:pointer;padding:10px 0"><strong><?php esc_html_e( 'Import template bundle', 'html-templates-lite' ); ?></strong></summary>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="htl_import_bundle">
				<?php wp_nonce_field( 'htl_import_bundle' ); ?>
				<p><?php esc_html_e( 'Use only trusted JSON bundles (up to 100 templates and 2 MiB). New drafts keep their dependencies. Review the code before publishing.', 'html-templates-lite' ); ?></p>
				<p>
					<label for="htl-bundle"><?php esc_html_e( 'JSON bundle', 'html-templates-lite' ); ?></label>
					<input type="file" id="htl-bundle" name="htl_bundle" accept=".json,application/json" required>
					<button type="submit" class="button"><?php esc_html_e( 'Import as drafts', 'html-templates-lite' ); ?></button>
				</p>
			</form>
		</details>
		<?php
	}

	public function upload() {
		check_admin_referer( 'htl_import_bundle' );
		if ( ! current_user_can( 'edit_htl_templates' ) || ! current_user_can( 'unfiltered_html' ) ) {
			wp_die( esc_html__( 'Invalid template.', 'html-templates-lite' ), '', 403 );
		}
		$tmp = isset( $_FILES['htl_bundle']['tmp_name'] ) ? sanitize_text_field( $_FILES['htl_bundle']['tmp_name'] ) : '';
		if ( ! isset( $_FILES['htl_bundle']['error'] ) || UPLOAD_ERR_OK !== $_FILES['htl_bundle']['error'] || ! is_uploaded_file( $tmp ) ) {
			wp_die( esc_html( $this->invalid()->get_error_message() ) );
		}
		// Read only PHP's temporary upload. Never store the JSON in the media library.
		try {
			$file = new SplFileObject( $tmp, 'rb' );
			$json = $file->fread( 2 * MB_IN_BYTES + 1 );
		} catch ( RuntimeException $error ) {
			wp_die( esc_html( $this->invalid()->get_error_message() ) );
		}
		$result = $this->import_json( $json );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . HTL_Post_Type::SLUG . '&post_status=draft' ) );
		exit;
	}

	public function import_json( $json ) {
		if ( ! current_user_can( 'edit_htl_templates' ) || ! current_user_can( 'unfiltered_html' ) || ! is_string( $json ) ) {
			return $this->invalid();
		}
		if ( strlen( $json ) > 2 * MB_IN_BYTES ) {
			return $this->too_large();
		}
		$data = json_decode( $json, false, 8 );
		if ( self::FORMAT !== ( $data->format ?? '' ) || empty( $data->templates ) || ! is_array( $data->templates ) ) {
			return $this->invalid();
		}
		if ( count( $data->templates ) > self::LIMIT ) {
			return $this->too_large();
		}
		$items = array();
		foreach ( $data->templates as $item ) {
			foreach ( array( 'slug', 'title', 'html', 'css' ) as $field ) {
				if ( ! isset( $item->$field ) || ! is_string( $item->$field ) ) {
					return $this->invalid();
				}
			}
			if ( ! preg_match( '/^[a-z0-9-]{1,200}$/D', $item->slug ) || isset( $items[ $item->slug ] ) ) {
				return $this->invalid();
			}
			$items[ $item->slug ] = $item;
		}
		foreach ( $items as $item ) {
			if ( array_diff( $this->dependencies( $item->html ), array_keys( $items ) ) ) {
				return $this->invalid();
			}
		}
		return $this->insert_drafts( $items );
	}

	private function insert_drafts( $items ) {
		$ids   = array();
		$names = array();
		foreach ( $items as $item ) {
			// WordPress skips slug uniqueness checks for drafts. Reserve the published name now.
			$name = wp_unique_post_slug( $item->slug, 0, 'publish', HTL_Post_Type::SLUG, 0 );
			$id   = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => HTL_Post_Type::SLUG,
						'post_status' => 'draft',
						'post_name'   => $name,
						'post_title'  => $item->title,
					)
				),
				true
			);
			if ( is_wp_error( $id ) || ! $id ) {
				return $this->rollback( $ids );
			}
			$ids[ $item->slug ]   = $id;
			$names[ $item->slug ] = get_post_field( 'post_name', $id, 'raw' );
			if ( $name !== $names[ $item->slug ] ) {
				return $this->rollback( $ids );
			}
		}

		foreach ( $items as $item ) {
			$id   = $ids[ $item->slug ];
			$html = preg_replace_callback(
				HTL_Renderer::INCLUDE_PATTERN,
				static function ( $parts ) use ( $names ) {
					return '{{include:' . $names[ strtolower( $parts[1] ) ] . '}}';
				},
				$item->html
			);
			$css  = wp_strip_all_tags( $item->css );
			update_post_meta( $id, HTL_Metabox::META_HTML, wp_slash( $html ) );
			update_post_meta( $id, HTL_Metabox::META_CSS, wp_slash( $css ) );
			if ( get_post_meta( $id, HTL_Metabox::META_HTML, true ) !== $html || get_post_meta( $id, HTL_Metabox::META_CSS, true ) !== $css ) {
				return $this->rollback( $ids );
			}
		}
		return $ids;
	}

	private function rollback( $ids ) {
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		return new WP_Error( 'htl_bundle_write', __( 'Could not save the imported templates.', 'html-templates-lite' ) );
	}
}
