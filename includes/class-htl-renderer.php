<?php
/**
 * HTL_Renderer
 * ---------------------------------------------------------------------
 * É aqui que "ignorar o tema" acontece de verdade, via o filtro
 * `template_include`. Cobre dois cenários bem diferentes:
 *
 *   1. Posts/páginas individuais — template escolhido por post, na
 *      metabox (HTL_Metabox::META_TEMPLATE_ID).
 *   2. Home, arquivos, busca e 404 — não existe um "post" pra pendurar
 *      essa escolha, então ela mora numa tela de Ajustes própria
 *      (HTL_Settings), guardada como uma option só.
 *
 * Ordem de processamento do HTML de um template, de fora pra dentro:
 *   1. {{assets_url}}      — pasta de assets do template raiz (cada
 *                            {{include}} resolve a sua própria depois).
 *   2. resolve_includes()  — compõe {{include:slug}} (outros templates).
 *   3. resolve_menus()     — expande {{menu location="..."}} com o menu
 *                            nativo do WordPress.
 *   4. build_tags()        — build the page or archive tag map.
 *   5. replace_tags()      — replace page tags and metadata in one pass
 *                            outside loops. Each item gets its own map.
 *   6. resolve_loops()     — expande {{loop ...}}...{{/loop}} em listas
 *                            de posts/categorias reais do WordPress,
 *                            já filtrando automaticamente pela
 *                            categoria/tag/autor/busca atual quando o
 *                            template está sendo usado como arquivo.
 *                            Cada corpo recebe tags do item + da página
 *                            numa passada; a saída não é re-escaneada.
 *
 * Shortcodes rodam logo após resolve_includes(), só sobre o HTML
 * autoriado (corpos de {{loop}} rodam por item, com o post da
 * iteração) — texto de post/comentário nunca é executado. Tags {{...}}
 * nos atributos de um shortcode NÃO são resolvidas (chegam literais).
 */

defined( 'ABSPATH' ) || exit;

class HTL_Renderer {

	/** Profundidade máxima de {{include:slug}} aninhados — proteção
	 *  contra loop infinito (A inclui B, B inclui A, e por aí vai). */
	const MAX_INCLUDE_DEPTH = 5;

	public static function include_slugs( $html ) {
		preg_match_all( self::INCLUDE_PATTERN, $html, $matches );
		return array_unique( array_map( 'strtolower', $matches[1] ) );
	}

	/** Teto de posts por {{loop}} — protege contra alguém pedir uma
	 *  quantidade absurda e travar o servidor numa consulta gigante. */
	const MAX_LOOP_POSTS  = 50;
	const INCLUDE_PATTERN = '/\{\{include:([a-z0-9-]+)\}\}/i';

	/** Valores de `orderby` aceitos no {{loop}}. Qualquer coisa fora
	 *  desta lista cai em 'date' — o helper da metabox só oferece
	 *  date/title/rand, mas um {{loop}} escrito à mão pode conter
	 *  qualquer string, então validamos contra uma whitelist em vez de
	 *  repassar valor arbitrário ao WP_Query. */
	const ALLOWED_ORDERBY = array( 'date', 'title', 'rand', 'menu_order', 'modified', 'comment_count', 'ID' );

	public function __construct() {
		// Prioridade 99: garante que rodamos DEPOIS de outros plugins que
		// também mexam em template_include, então nossa decisão é a
		// última palavra quando há um template válido escolhido.
		add_action( 'wp_ajax_htl_live_preview', array( $this, 'live_preview' ) );
		add_filter( 'template_include', array( $this, 'maybe_override_template' ), 99 );
	}

	public function maybe_override_template( $template ) {
		// Pré-visualização de um template (ver HTL_Metabox::render_editor()
		// -> botão "Pré-visualizar template"). Roda ANTES de tudo porque a
		// URL de preview não precisa corresponder a nenhum post/página
		// real — ela usa a home como âncora só pra ter uma URL válida.
		if ( isset( $_GET['htl_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- preview is protected by authentication and capability checks.
			$this->maybe_render_preview();
			// Se chegou até aqui, a pré-visualização foi recusada (sem
			// permissão, ID inválido) — segue o fluxo normal abaixo.
		}

		// Caso 1: post/página individual — template escolhido na
		// metabox daquele post específico. A escolha manual vence; sem
		// escolha, valem as regras globais (Ajustes → "Posts e páginas
		// por regra").
		if ( is_singular() ) {
			$post_id = get_queried_object_id();

			$template_id = $this->resolve_singular_template( $post_id );

			if ( ! $template_id ) {
				return $template; // Nada escolhido e nenhuma regra casa: tema normal cuida da página.
			}

			$this->render_page( $post_id, $template_id );
			exit; // Já imprimimos a página inteira — não deixa o WP continuar o fluxo normal.
		}

		// Caso 2: home, arquivo, busca ou 404 — template escolhido
		// globalmente na tela de Ajustes (HTL_Settings), não por post.
		$template_id = $this->resolve_archive_template();

		if ( $this->template_is_valid( $template_id ) ) {
			// $post_id = 0: não existe UM post específico sendo
			// visitado — build_tags() trata esse caso com tags de
			// arquivo ({{archive_title}}, etc.) em vez das tags de post.
			$this->render_page( 0, $template_id );
			exit;
		}

		return $template;
	}

	/**
	 * Confere se um ID de template ainda é válido pra usar — existe,
	 * é do tipo certo, e está publicado. Usado no front-end (post
	 * individual e arquivo); o preview tem regra própria, que aceita
	 * rascunhos (ver maybe_render_preview()).
	 */
	private function template_is_valid( $template_id ) {
		return $template_id
			&& HTL_Post_Type::SLUG === get_post_type( $template_id )
			&& 'publish' === get_post_status( $template_id );
	}

	private function resolve_singular_template( $post_id ) {
		$manual = (int) get_post_meta( $post_id, HTL_Metabox::META_TEMPLATE_ID, true );
		if ( HTL_Metabox::USE_THEME === $manual ) {
			return 0;
		}
		if ( $this->template_is_valid( $manual ) ) {
			return $manual;
		}

		$automatic = self::resolve_rule_template( $post_id );
		return $this->template_is_valid( $automatic ) ? $automatic : 0;
	}

	/** Return the first matching ID and its one-based position for the editor. */
	public static function resolve_rule_template( $post_id, &$position = null ) {
		$rules    = get_option( HTL_Settings::RULES_KEY, array() );
		$position = 0;
		$index    = 0;

		if ( empty( $rules ) || ! is_array( $rules ) ) {
			return 0;
		}

		$post_type = get_post_type( $post_id );

		foreach ( $rules as $rule ) {
			++$index;
			if ( empty( $rule['post_type'] ) || $rule['post_type'] !== $post_type ) {
				continue;
			}

			if ( ! empty( $rule['category'] ) ) {
				if ( ! is_object_in_taxonomy( $post_type, 'category' ) || ! has_category( $rule['category'], $post_id ) ) {
					continue;
				}
			}

			$position = $index;
			return (int) $rule['template_id'];
		}

		return 0;
	}

	/**
	 * Olha a option salva por HTL_Settings e decide se a URL atual
	 * (home, categoria, tag, autor, data, busca, 404) tem um template
	 * configurado. A ordem do array importa: do mais específico pro
	 * mais genérico — mesmo espírito da hierarquia de templates nativa
	 * do WordPress (um 404 é checado antes de "home", por exemplo,
	 * mesmo que tecnicamente as duas condições nunca sejam
	 * simultaneamente verdadeiras na prática).
	 */
	private function resolve_archive_template() {
		$option = get_option( HTL_Settings::OPTION_KEY, array() );

		if ( empty( $option ) || ! is_array( $option ) ) {
			return 0;
		}

		// Fonte única das chaves/callbacks (e do filtro htl_archive_conditions),
		// compartilhada com a tela de Ajustes — ver HTL_Settings::archive_conditions().
		$conditions = HTL_Settings::archive_conditions();

		foreach ( $conditions as $key => $condition ) {
			if ( empty( $option[ $key ] ) || ! is_callable( $condition ) ) {
				continue;
			}

			if ( call_user_func( $condition ) ) {
				return (int) $option[ $key ];
			}
		}

		return 0;
	}

	/**
	 * URL da pasta de assets de um template — uploads/htl-templates/{slug}/.
	 * Os arquivos são enviados por FTP/gerenciador de arquivos do host (o
	 * plugin não faz upload, mantendo a superfície mínima); a pasta é
	 * criada no salvamento do template. Filtrável via htl_assets_url.
	 */
	private function assets_url( $template_id ) {
		$slug = (string) get_post_field( 'post_name', $template_id );

		if ( '' === $slug ) {
			return '';
		}

		$upload_dir = wp_upload_dir();
		$url        = trailingslashit( $upload_dir['baseurl'] ) . 'htl-templates/' . $slug;

		return esc_url_raw( apply_filters( 'htl_assets_url', $url, $template_id ) );
	}

	/**
	 * Pré-visualização de um template — não exige uma página real
	 * associada. `?htl_preview=<id>` mostra o template usando ele mesmo
	 * como contexto (então {{post_title}} mostra o título do template);
	 * `&htl_preview_context=<post_id>` deixa ver com dado de um post
	 * real, se quiser.
	 */
	private function maybe_render_preview() {
		// Preview é ferramenta de admin: sem usuário logado não faz sentido
		// processar (a checagem de capability abaixo já cobriria, mas o
		// guard explícito impede que plugins de cache agressivos sirvam
		// `/?htl_preview=N` a visitantes anônimos).
		if ( ! is_user_logged_in() ) {
			return;
		}

		$template_id = absint( wp_unslash( $_GET['htl_preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- preview is protected by authentication and capability checks.

		// Diferente do front-end, o preview aceita rascunho/pendente/privado:
		// é justamente onde se testa um template antes de publicar (o botão
		// aparece em qualquer status salvo, e "Salvar como cópia" cria um
		// rascunho). Lixeira e auto-draft continuam fora.
		if ( ! $template_id
			|| HTL_Post_Type::SLUG !== get_post_type( $template_id )
			|| in_array( get_post_status( $template_id ), array( 'trash', 'auto-draft' ), true ) ) {
			return;
		}

		// Mesma checagem de permissão que protege a tela de edição do
		// template — só quem já pode editá-lo pode pré-visualizá-lo.
		if ( ! current_user_can( 'edit_post', $template_id ) ) {
			return;
		}

		$context_id = isset( $_GET['htl_preview_context'] ) ? absint( wp_unslash( $_GET['htl_preview_context'] ) ) : $template_id; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- preview is protected by authentication and capability checks.

		// O post de contexto é renderizado por inteiro (título, conteúdo,
		// meta): exige acesso de LEITURA a ele. Sem esse guard, um usuário
		// com unfiltered_html mas sem read_private_posts (papel
		// customizado) renderizaria rascunhos/privados de terceiros numa
		// URL pública. Recai no próprio template se o acesso faltar.
		if ( ! $context_id || ! current_user_can( 'read_post', $context_id ) ) {
			$context_id = $template_id;
		}

		// Reforça no-cache: a resposta contém conteúdo de rascunho e não
		// deve parar em nenhum cache de página (Varnish, plugin, CDN).
		nocache_headers();

		$this->render_page( $context_id, $template_id );
		exit;
	}

	/** Render unsaved buffers without writing template metadata or revisions. */
	public function live_preview() {
		$template_id = isset( $_POST['template_id'] ) ? absint( $_POST['template_id'] ) : 0;
		if ( ! check_ajax_referer( 'htl_live_preview_' . $template_id, 'nonce', false )
			|| ! $template_id || HTL_Post_Type::SLUG !== get_post_type( $template_id )
			|| 'trash' === get_post_status( $template_id )
			|| ! current_user_can( 'edit_post', $template_id ) || ! current_user_can( 'unfiltered_html' ) ) {
			wp_send_json_error( null, 403 );
		}

		$archive    = isset( $_POST['context_id'] ) && 'archive' === $_POST['context_id'];
		$context_id = isset( $_POST['context_id'] ) ? absint( $_POST['context_id'] ) : 0;
		if ( $context_id && ( ! is_post_publicly_viewable( $context_id ) || ! current_user_can( 'read_post', $context_id ) ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( ! isset( $_POST['html'], $_POST['css'] ) || ! is_string( $_POST['html'] ) || ! is_string( $_POST['css'] ) ) {
			wp_send_json_error( null, 400 );
		}

		$html = wp_unslash( $_POST['html'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Requires unfiltered_html and returns JSON for an isolated frame.
		$css  = wp_strip_all_tags( wp_unslash( $_POST['css'] ) );
		if ( ! $archive && ! $context_id ) {
			$context_id = $template_id;
		}
		nocache_headers();
		ob_start();
		try {
			$this->with_post_context(
				$context_id ? get_post( $context_id ) : null,
				function () use ( $context_id, $template_id, $html, $css ) {
					$this->render_page( $context_id, $template_id, $html, $css );
				}
			);
			$document = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		wp_send_json_success( $document );
	}

	private function render_page( $post_id, $template_id, $html = null, $own_css = null ) {
		// Só faz sentido checar senha quando existe UM post real sendo
		// visitado — em home/arquivo/busca ($post_id === 0) não há post
		// nenhum pra proteger aqui.
		if ( $post_id && post_password_required( $post_id ) ) {
			$this->render_password_form( $post_id );
			return;
		}

		$css_bucket = array();
		$own_css    = $own_css ?? get_post_meta( $template_id, HTL_Metabox::META_CSS, true );

		if ( ! empty( $own_css ) ) {
			$css_bucket[] = $own_css;
		}

		// Cada template tem a própria pasta de assets
		// (uploads/htl-templates/{slug}/): o template raiz é resolvido
		// aqui; o de cada {{include}} é resolvido dentro do próprio
		// include — é o que faz um header/footer reusável apontar pros
		// SEUS arquivos, não pros do template pai.
		$html = strtr(
			$html ?? get_post_meta( $template_id, HTL_Metabox::META_HTML, true ),
			array( '{{assets_url}}' => $this->assets_url( $template_id ) )
		);

		$html = $this->resolve_includes( $html, $css_bucket );

		// Escape hatch pra formulários e componentes de plugins: shortcodes
		// colados no HTML do template são processados como num post normal
		// (Contact Form 7, Gravity Forms, etc.). Roda SÓ sobre o HTML
		// autoriado (template + includes), antes de qualquer expansão:
		// título, conteúdo, comentários e meta de posts entram depois e
		// nunca passam por do_shortcode() aqui — senão um visitante que
		// comentasse "[algum_shortcode]" o executaria no template.
		$html = $this->run_shortcodes_outside_loops( $html );

		$html = $this->resolve_menus( $html );

		// Split authored loops before inserting any post or metadata values.
		$parts     = $this->split_loops( $html );
		$page_html = implode(
			'
',
			array_filter( $parts, static fn( $index ) => 0 === $index % 2, ARRAY_FILTER_USE_KEY )
		);
		$page_tags = $this->build_tags( $post_id, $page_html );

		foreach ( $parts as $index => $part ) {
			$parts[ $index ] = ( 1 === $index % 2 )
				? $this->resolve_loops( $part, $page_tags )
				: $this->replace_tags( $part, $page_tags, $post_id );
		}

		$html = implode( '', $parts );

		$this->print_shell( $html, implode( "\n", $css_bucket ) );
	}

	private function render_password_form( $post_id ) {
		$this->print_shell( get_the_password_form( $post_id ) );
	}

	/**
	 * Divide o HTML em trechos alternados: índices pares = fora de loop,
	 * ímpares = um bloco {{loop}}...{{/loop}} inteiro. preg_split com
	 * delimitador capturado (em vez de um regex que casa o texto "fora"
	 * caractere a caractere) não estoura o limite de backtracking do PCRE
	 * em templates grandes; se mesmo assim falhar, trata tudo como um
	 * trecho só em vez de devolver página em branco.
	 */
	private function split_loops( $html ) {
		$parts = preg_split( '/(\{\{loop\b.*?\{\{\/loop\}\})/is', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );

		return is_array( $parts ) ? $parts : array( (string) $html );
	}

	/**
	 * Aplica $callback só aos trechos FORA de blocos {{loop}}...{{/loop}};
	 * os blocos voltam intocados (cada corpo é tratado por item em
	 * resolve_loops()).
	 */
	private function map_outside_loops( $html, callable $callback ) {
		$parts = $this->split_loops( $html );

		foreach ( $parts as $index => $part ) {
			if ( 0 === $index % 2 ) {
				$parts[ $index ] = $callback( $part );
			}
		}

		return implode( '', $parts );
	}

	/**
	 * do_shortcode() sobre o HTML autoriado, PULANDO corpos de {{loop}} —
	 * cada corpo roda os próprios shortcodes por item, com o post da
	 * iteração no global (ver resolve_loops()).
	 */
	private function run_shortcodes_outside_loops( $html ) {
		return $this->map_outside_loops(
			$html,
			function ( $segment ) {
				return $this->run_shortcodes( $segment );
			}
		);
	}

	/** Keep shortcode and menu output literal during subsequent template parsing. */
	private static function neutralize_tags( $output ) {
		return is_string( $output ) ? str_replace( '{{', '&#123;&#123;', $output ) : $output;
	}

	/**
	 * Roda shortcodes numa string autoriada. $context_post, quando
	 * informado, vira o global $post durante a chamada (shortcodes de
	 * loop costumam ler get_the_ID()). A saída de cada shortcode tem
	 * "{{" neutralizado: ela pode ecoar dado de usuário (comentário,
	 * formulário) e ainda vai passar pelos parsers de tag — sem isso, um
	 * "{{meta:x}}" digitado por visitante seria resolvido. Teto conhecido:
	 * "{{" dentro de <script> gerado por shortcode também vira entidade;
	 * se isso importar, trocar por marcadores reinseridos após resolve_loops().
	 */
	private function run_shortcodes( $html, $context_post = null ) {
		return $this->with_post_context(
			$context_post,
			static function () use ( $html ) {
				$neutralize = static function ( $output ) {
					return self::neutralize_tags( $output );
				};
				add_filter( 'do_shortcode_tag', $neutralize, PHP_INT_MAX );
				try {
					return do_shortcode( $html );
				} finally {
					remove_filter( 'do_shortcode_tag', $neutralize, PHP_INT_MAX );
				}
			}
		);
	}

	/** Restore the caller's post even if a plugin hook throws. */
	private function with_post_context( $context_post, callable $callback ) {
		if ( ! ( $context_post instanceof WP_Post ) ) {
			return $callback();
		}

		global $post;
		$original_post = $post;
		try {
			$post = $context_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			setup_postdata( $context_post );
			return $callback();
		} finally {
			$post = $original_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			if ( $original_post instanceof WP_Post ) {
				setup_postdata( $original_post );
			}
		}
	}

	/**
	 * Troca {{include:slug}} pelo HTML de outro post "htl_template",
	 * recursivamente, acumulando o CSS de cada um em $css_bucket (por
	 * referência) pra ser impresso uma única vez no <head>.
	 */
	private function resolve_includes( $html, array &$css_bucket, array $visited = array(), $depth = 0 ) {
		if ( $depth > self::MAX_INCLUDE_DEPTH ) {
			return $html;
		}

		return preg_replace_callback(
			self::INCLUDE_PATTERN,
			function ( $matches ) use ( &$css_bucket, $visited, $depth ) {
				$slug = $matches[1];

				if ( in_array( $slug, $visited, true ) ) {
					/* translators: %s: included template slug. */
					return sprintf( __( '<!-- htl: inclusion loop detected in "%s" -->', 'html-templates-lite' ), esc_html( $slug ) );
				}

				$included = get_page_by_path( $slug, OBJECT, HTL_Post_Type::SLUG );

				if ( ! $included || 'publish' !== $included->post_status ) {
					/* translators: %s: included template slug. */
					return sprintf( __( '<!-- htl: template "%s" not found or not published -->', 'html-templates-lite' ), esc_html( $slug ) );
				}

				$included_css = get_post_meta( $included->ID, HTL_Metabox::META_CSS, true );
				if ( ! empty( $included_css ) ) {
					$css_bucket[] = $included_css;
				}

				$included_html = get_post_meta( $included->ID, HTL_Metabox::META_HTML, true );

				// Assets do template incluído apontam pra pasta DELE, não
				// pra do template raiz — é isso que torna um header/footer
				// reusável autossuficiente.
				$included_html = strtr(
					$included_html,
					array( '{{assets_url}}' => $this->assets_url( $included->ID ) )
				);

				return $this->resolve_includes(
					$included_html,
					$css_bucket,
					array_merge( $visited, array( $slug ) ),
					$depth + 1
				);
			},
			$html
		);
	}

	/**
	 * Expande {{menu location="primary"}} pelo menu nativo do WordPress.
	 * Sem wrapper: devolve o <ul> com as classes nativas (menu,
	 * menu-item, current-menu-item...) pra encaixar na marcação do
	 * template — a <nav> e o CSS ficam por conta do autor do template.
	 */
	private function resolve_menus( $html ) {
		return preg_replace_callback(
			'/\{\{menu\b\s*(.*?)\}\}/i',
			function ( $matches ) {
				$atts     = shortcode_parse_atts( trim( $matches[1] ) );
				$location = ( is_array( $atts ) && ! empty( $atts['location'] ) ) ? sanitize_key( $atts['location'] ) : '';

				if ( '' === $location ) {
					return __( '<!-- htl: missing menu location, e.g. {{menu location="primary"}} -->', 'html-templates-lite' );
				}

				if ( ! has_nav_menu( $location ) ) {
					/* translators: %s: menu location slug. */
					return sprintf(
						/* translators: %s: menu location slug. */
						__( '<!-- htl: menu "%s" has no menu assigned (Appearance → Menus) -->', 'html-templates-lite' ),
						esc_html( $location )
					);
				}

				$menu = wp_nav_menu(
					array(
						'theme_location' => $location,
						'echo'           => false,
						'container'      => false,
					)
				);

				return is_string( $menu ) ? self::neutralize_tags( $menu ) : '';
			},
			$html
		);
	}

	/**
	 * Expande {{loop attrs...}}...{{/loop}} numa lista real de posts do
	 * WordPress. Os atributos usam a MESMA sintaxe de um shortcode
	 * (key="value"), reaproveitando shortcode_parse_atts() do core em
	 * vez de escrever um parser próprio.
	 *
	 * Atributos aceitos: post_type, category, tag, author, s (busca),
	 * count, orderby, order, paged.
	 *
	 * Auto-detecção pra templates de arquivo: se o template estiver
	 * sendo usado como template de categoria/tag/autor/busca (via
	 * HTL_Settings) e o atributo correspondente não for informado no
	 * {{loop}}, ele é preenchido sozinho com a categoria/tag/autor/busca
	 * ATUAL da URL. Um valor explícito no {{loop}} sempre tem prioridade
	 * sobre esse auto-preenchimento.
	 */
	private function resolve_loops( $html, array $page_tags = array() ) {
		return preg_replace_callback(
			'/\{\{loop\b\s*(.*?)\}\}(.*?)\{\{\/loop\}\}/is',
			function ( $matches ) use ( $page_tags ) {
				$attr_string    = trim( $matches[1] );
				$inner_template = $matches[2];

				$atts = shortcode_parse_atts( $attr_string );
				if ( ! is_array( $atts ) ) {
					$atts = array();
				}

				$paged = in_array( $atts['paged'] ?? '', array( 'true', '1' ), true );
				if ( $paged && ! isset( $atts['count'] ) ) {
					$size          = (int) get_query_var( 'posts_per_page' );
					$atts['count'] = $size > 0 ? $size : get_option( 'posts_per_page', 5 );
				}

				$atts = wp_parse_args(
					$atts,
					array(
						'post_type' => 'post',
						'category'  => '',
						'tag'       => '',
						'author'    => '',
						's'         => '',
						'count'     => 5,
						'orderby'   => 'date',
						'order'     => 'DESC',
						'paged'     => false,
					)
				);

				// Preenche sozinho a partir do arquivo atual, só quando o
				// autor do template não especificou o atributo — é isso
				// que deixa usar o MESMO template de categoria pra
				// qualquer categoria, sem repetir o slug na mão.
				if ( '' === $atts['category'] && is_category() ) {
					$atts['category'] = get_queried_object()->slug;
				}
				if ( '' === $atts['tag'] && is_tag() ) {
					$atts['tag'] = get_queried_object()->slug;
				}
				if ( '' === $atts['author'] && is_author() ) {
					$atts['author'] = get_queried_object_id();
				}
				if ( '' === $atts['s'] && is_search() ) {
					$atts['s'] = get_search_query( false );
				}

				// orderby só é aceito se estiver na whitelist — caso
				// contrário cai em 'date', em vez de repassar uma string
				// arbitrária ao WP_Query. sanitize_key normaliza a caixa
				// antes da comparação (o WP espera minúsculas, exceto ID).
				$requested_orderby = sanitize_key( $atts['orderby'] );
				if ( 'id' === $requested_orderby ) {
					$requested_orderby = 'ID';
				}
				$orderby = in_array( $requested_orderby, self::ALLOWED_ORDERBY, true ) ? $requested_orderby : 'date';

				$query_args = array(
					'post_type'      => sanitize_key( $atts['post_type'] ),
					'posts_per_page' => min( self::MAX_LOOP_POSTS, max( 1, absint( $atts['count'] ) ) ),
					'orderby'        => $orderby,
					'order'          => ( 'ASC' === strtoupper( $atts['order'] ) ) ? 'ASC' : 'DESC',
					// Não precisamos do total de posts pra paginação
					// aqui — pular essa contagem evita uma consulta
					// SQL extra desnecessária.
					'no_found_rows'  => true,
				);

				if ( '' !== $atts['category'] ) {
					$query_args['category_name'] = sanitize_title( $atts['category'] );
				}

				if ( '' !== $atts['tag'] ) {
					$query_args['tag'] = sanitize_title( $atts['tag'] );
				}

				if ( '' !== $atts['author'] ) {
					$query_args['author'] = absint( $atts['author'] );
				}

				if ( '' !== $atts['s'] ) {
					$query_args['s'] = sanitize_text_field( $atts['s'] );
				}

				if ( is_date() ) {
					foreach ( array( 'year', 'monthnum', 'day', 'm' ) as $part ) {
						$value = get_query_var( $part );
						if ( ! empty( $value ) ) {
							$query_args[ $part ] = $value;
						}
					}
				}

				if ( $paged ) {
					$query_args['paged']         = max( 1, (int) get_query_var( 'paged' ) );
					$query_args['no_found_rows'] = false;
				}

				// Extensions can override inherited archive constraints.
				$query_args = apply_filters( 'htl_loop_query_args', $query_args, $atts );

				// Templates não podem ser listados em loop — exporia os
				// títulos de outros templates em páginas públicas. Checado
				// DEPOIS do filtro acima, pra nenhum caminho furar a regra.
				if ( ! empty( $query_args['post_type'] ) && in_array( HTL_Post_Type::SLUG, (array) $query_args['post_type'], true ) ) {
					return __( '<!-- htl: templates cannot be listed in a {{loop}} -->', 'html-templates-lite' );
				}

				$query  = new WP_Query( $query_args );
				$output = '';

				foreach ( $query->posts as $looped_post ) {
					$inner   = $this->run_shortcodes( $inner_template, $looped_post );
					$tags    = array_merge( $page_tags, $this->build_tags( $looped_post->ID, $inner ) );
					$output .= $this->replace_tags( $inner, $tags, $looped_post->ID );
				}

				if ( '' === $output ) {
					// Nenhum post encontrado — comentário visível em vez
					// de o bloco simplesmente desaparecer sem explicação.
					/* translators: %s: serialized loop attributes. */
					$output = sprintf( __( '<!-- htl: no posts found for this loop (%s) -->', 'html-templates-lite' ), esc_html( $attr_string ) );
				}

				return $output;
			},
			$html
		);
	}

	/**
	 * Renderiza a tag {{pagination}} — a navegação entre páginas da URL
	 * atual (página 2, 3... de home/categoria/tag/autor/data/busca), com
	 * base na consulta principal do WordPress. Combina com
	 * {{loop ... paged="true"}}: na página 2, o loop passa a listar os
	 * posts seguintes em vez de repetir os primeiros.
	 *
	 * Em contextos com uma página só, retorna string vazia — a tag some
	 * em vez de imprimir uma navegação órfã.
	 */
	private function render_pagination() {
		global $wp_query;

		if ( ! $wp_query || (int) $wp_query->max_num_pages <= 1 ) {
			return '';
		}

		$links = paginate_links(
			array(
				'total'     => (int) $wp_query->max_num_pages,
				'current'   => max( 1, (int) get_query_var( 'paged' ) ),
				'mid_size'  => 2,
				'prev_text' => __( '&laquo; Previous', 'html-templates-lite' ),
				'next_text' => __( 'Next &raquo;', 'html-templates-lite' ),
				'type'      => 'list',
			)
		);

		if ( ! is_string( $links ) || '' === $links ) {
			return '';
		}

		return '<nav class="htl-pagination" aria-label="' . esc_attr( __( 'Posts pagination', 'html-templates-lite' ) ) . '">' . $links . '</nav>';
	}

	/**
	 * Collect metadata placeholders from the template itself. A single
	 * strtr pass keeps braces in every replacement literal.
	 */
	private function replace_tags( $html, array $tags, $post_id ) {
		if ( $post_id && preg_match_all( '/\{\{(meta(?:_url)?):([a-zA-Z0-9_-]+)\}\}/i', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$tags[ $match[0] ] = $this->resolve_meta_tag( strtolower( $match[1] ), $match[2], $post_id );
			}
		}

		return strtr( $html, $tags );
	}

	/**
	 * Resolve UMA tag de meta. Guards em ordem: senha > chave protegida >
	 * escape do valor.
	 */
	private function resolve_meta_tag( $type, $key, $post_id ) {
		// Meta é conteúdo do post: em posts protegidos por senha, nada
		// sai — nem dentro de {{loop}} (o singular com senha nem chega
		// aqui: render_password_form() intercepta antes).
		if ( post_password_required( $post_id ) ) {
			return __( '<!-- htl: meta of a password-protected post is not exposed -->', 'html-templates-lite' );
		}

		// is_protected_meta cobre o prefixo "_" nativo E as chaves que
		// plugins marcarem como protegidas — mais completo que checar só
		// o prefixo.
		if ( is_protected_meta( $key, 'post' ) ) {
			return __( '<!-- htl: protected meta keys are not exposed -->', 'html-templates-lite' );
		}

		$value = get_post_meta( $post_id, $key, true );

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return 'meta_url' === $type
			? esc_url( (string) $value )
			: esc_html( (string) $value );
	}

	/**
	 * {{comment_form}} — formulário de comentários nativo do WordPress.
	 * Some quando comentários estão fechados ou o tipo de conteúdo não
	 * os suporta.
	 */
	private function render_comment_form( $post_id ) {
		if ( ! post_type_supports( get_post_type( $post_id ), 'comments' ) || ! comments_open( $post_id ) ) {
			return '';
		}

		ob_start();
		comment_form( array(), $post_id );

		return ob_get_clean();
	}

	/**
	 * {{comments_list}} — comentários aprovados do post, com a marcação
	 * e as classes nativas do WordPress (cada comentário num <div>).
	 */
	private function render_comments_list( $post_id ) {
		if ( ! post_type_supports( get_post_type( $post_id ), 'comments' ) ) {
			return '';
		}

		$comments = get_comments(
			array(
				'post_id' => $post_id,
				'status'  => 'approve',
				'order'   => 'ASC',
			)
		);

		if ( empty( $comments ) ) {
			return '';
		}

		ob_start();
		wp_list_comments(
			array(
				'style'       => 'div',
				'short_ping'  => true,
				'avatar_size' => 48,
			),
			$comments
		);

		return ob_get_clean();
	}

	/**
	 * Mapa {{tag}} => valor pra um contexto (quem aplica é o chamador,
	 * via strtr, só sobre HTML autoriado). Dois modos:
	 *
	 *   - $post_id truthy: contexto de UM post (a página visitada, ou
	 *     cada iteração de um {{loop}}) — {{post_title}}, {{permalink}}, etc.
	 *   - $post_id === 0: contexto de arquivo/home/busca/404, sem um
	 *     post específico — {{archive_title}}, {{search_query}}, etc.
	 *
	 * Filtrável (htl_template_tags) pra quem quiser adicionar tags
	 * próprias sem editar o plugin:
	 *
	 *     add_filter( 'htl_template_tags', function ( $tags, $post_id ) {
	 *         if ( $post_id ) {
	 *             $tags['{{preco}}'] = get_post_meta( $post_id, 'preco', true );
	 *         }
	 *         return $tags;
	 *     }, 10, 2 );
	 */
	private function build_tags( $post_id, $html = null ) {
		if ( ! $post_id ) {
			$tags = apply_filters(
				'htl_template_tags',
				array(
					'{{archive_title}}'       => get_the_archive_title(),
					'{{archive_description}}' => get_the_archive_description(),
					'{{search_query}}'        => get_search_query(),
					'{{pagination}}'          => $this->render_pagination(),
					'{{home_url}}'            => esc_url( home_url( '/' ) ),
					'{{site_title}}'          => get_bloginfo( 'name' ),
					'{{site_tagline}}'        => get_bloginfo( 'description' ),
					'{{current_year}}'        => wp_date( 'Y' ),
				),
				$post_id
			);

			return is_array( $tags ) ? $tags : array();
		}

		return $this->with_post_context(
			get_post( $post_id ),
			function () use ( $post_id, $html ) {
				$locked    = post_password_required( $post_id );
				$resolvers = array(
					'{{post_title}}'      => fn() => get_the_title( $post_id ),
					'{{post_content}}'    => fn() => $locked
						? get_the_password_form( $post_id )
						: apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) ),
					'{{post_excerpt}}'    => fn() => get_the_excerpt( $post_id ),
					'{{post_date}}'       => fn() => get_the_date( '', $post_id ),
					'{{post_author}}'     => fn() => get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $post_id ) ),
					'{{post_categories}}' => fn() => get_the_category_list( ', ', '', $post_id ),
					'{{post_tags}}'       => fn() => get_the_tag_list( '', ', ', '', $post_id ),
					'{{featured_image}}'  => fn() => (string) get_the_post_thumbnail_url( $post_id, 'full' ),
					'{{permalink}}'       => fn() => get_permalink( $post_id ),
					'{{comment_form}}'    => fn() => $locked ? '' : $this->render_comment_form( $post_id ),
					'{{comments_list}}'   => fn() => $locked ? '' : $this->render_comments_list( $post_id ),
					'{{home_url}}'        => fn() => esc_url( home_url( '/' ) ),
					'{{site_title}}'      => fn() => get_bloginfo( 'name' ),
					'{{site_tagline}}'    => fn() => get_bloginfo( 'description' ),
					'{{current_year}}'    => fn() => wp_date( 'Y' ),
				);

				// Extensions can derive custom tags from any built-in value.
				$all  = null === $html || has_filter( 'htl_template_tags' );
				$tags = array();
				foreach ( $resolvers as $key => $resolve ) {
					if ( $all || false !== strpos( $html, $key ) ) {
						$tags[ $key ] = $resolve();
					}
				}

				$tags = apply_filters( 'htl_template_tags', $tags, $post_id );
				return is_array( $tags ) ? $tags : array();
			}
		);
	}

	/**
	 * Monta o HTML final da página — usado tanto pro template normal
	 * quanto pro formulário de senha, então o <head>/<body> ficam
	 * consistentes nos dois casos.
	 */
	private function print_shell( $body_html, $css = '' ) {
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		}
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo esc_html( wp_get_document_title() ); ?></title>
		<?php
		// wp_head() é o gancho que outros plugins esperam encontrar em
		// QUALQUER página do WordPress — SEO, analytics, pixels de
		// conversão, etc. Chamando ele aqui, esses plugins continuam
		// funcionando mesmo sem o tema estar envolvido.
		wp_head();
		?>
		<?php if ( ! empty( $css ) ) : ?>
	<style id="htl-inline-css"><?php echo $css; // phpcs:ignore WordPress.Security.EscapeOutput -- ver nota de segurança logo abaixo. ?></style>
	<?php endif; ?>
</head>
<body <?php body_class( 'htl-template' ); ?>>
		<?php
		// wp_body_open() é o hook que a admin bar, skip links de
		// acessibilidade e alguns plugins de analytics esperam encontrar
		// logo após a abertura do <body>.
		wp_body_open();

		/*
		* ---------------------------------------------------------------
		* Nota para quem revisar este plugin na fila do WordPress.org: a
		* linha abaixo, e a linha do <style> acima, fazem `echo` de HTML e
		* CSS SEM esc_html/wp_kses no momento da IMPRESSÃO. Isso é
		* intencional — é a funcionalidade central do plugin, no mesmo
		* espírito do bloco nativo "HTML personalizado" do WordPress e do
		* painel "CSS Adicional" do Customizador, que também imprimem o
		* conteúdo do autor sem escapar.
		*
		* A garantia de segurança não fica aqui — fica no momento da
		* GRAVAÇÃO, em HTL_Metabox::save_template_content(). Lá, o HTML só
		* é salvo 100% livre se o usuário logado tiver a capability
		* `unfiltered_html` (administradores, por padrão, em instalação
		* single-site); qualquer outro papel tem o conteúdo passado por
		* wp_kses_post antes de ser salvo — a mesma sanitização que o
		* próprio WordPress usa no conteúdo normal de um post.
		* ---------------------------------------------------------------
		*/
		echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitizado na gravação, ver nota acima.
		wp_footer();
		?>
</body>
</html>
		<?php
	}
}
