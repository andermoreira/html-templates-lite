/** Enhance the native WordPress template editor, with a plain textarea fallback. */
( function () {
	var htmlEditorInstance = null;
	var cssEditorInstance = null;

	function initEditors() {
		if ( typeof window.wp === 'undefined' || ! window.wp.codeEditor || ! window.htlEditorSettings ) {
			return;
		}

		var htmlField = document.getElementById( 'htl_template_html' );
		var cssField = document.getElementById( 'htl_template_css' );

		if ( htmlField && window.htlEditorSettings.html ) {
			htmlEditorInstance = window.wp.codeEditor.initialize( htmlField, window.htlEditorSettings.html );
		}

		if ( cssField && window.htlEditorSettings.css ) {
			cssEditorInstance = window.wp.codeEditor.initialize( cssField, window.htlEditorSettings.css );
		}
	}

	function fieldValue( id ) {
		var el = document.getElementById( id );
		return el ? el.value : '';
	}

	function checkboxIsChecked( id ) {
		var el = document.getElementById( id );
		return !!( el && el.checked );
	}

	function i18nString( key ) {
		var i18n = window.htlEditorSettings && window.htlEditorSettings.i18n;
		return ( i18n && i18n[ key ] ) ? i18n[ key ] : '';
	}

	function announceInsert( success ) {
		var live = document.getElementById( 'htl-insert-status' );
		if ( ! live ) {
			return;
		}

		var message = success ? i18nString( 'inserted' ) : i18nString( 'insertFailed' );
		live.textContent = '';
		window.setTimeout( function () {
			live.textContent = message;
		}, 20 );
	}

	function insertAtCursor( text, selectToken ) {
		var tab = document.getElementById( 'htl-tab-html' );
		if ( tab ) {
			tab.click();
		}
		if ( htmlEditorInstance && htmlEditorInstance.codemirror ) {
			var cm = htmlEditorInstance.codemirror;
			var from = cm.getCursor( 'from' );
			cm.replaceSelection( text );
			if ( selectToken ) {
				var tokenIndex = text.indexOf( selectToken );
				if ( tokenIndex !== -1 && text.indexOf( '\n' ) === -1 ) {
					cm.setSelection(
						{ line: from.line, ch: from.ch + tokenIndex },
						{ line: from.line, ch: from.ch + tokenIndex + selectToken.length }
					);
				}
			}
			cm.focus();
			announceInsert( true );
			return;
		}

		var field = document.getElementById( 'htl_template_html' );
		if ( ! field ) {
			announceInsert( false );
			return;
		}

		if ( field.setRangeText ) {
			var start = field.selectionStart;
			field.setRangeText( text, start, field.selectionEnd, 'end' );
			if ( selectToken && text.includes( selectToken ) ) {
				var offset = start + text.indexOf( selectToken );
				field.setSelectionRange( offset, offset + selectToken.length );
			}
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} else {
			field.value += ( field.value ? '\n' : '' ) + text;
		}
		field.focus();
		announceInsert( true );
	}

	/**
	 * Monta o texto do bloco {{loop}} a partir dos campos do helper.
	 * Os atributos usam a mesma sintaxe de um shortcode do WordPress
	 * (key="value") — é isso que HTL_Renderer::resolve_loops() espera.
	 */
	function categoryFieldIsVisible() {
		var wrap = document.getElementById( 'htl-loop-category-wrap' );
		// Sem o wrap (tema/admin customizado removeu o campo) ou com
		// display diferente de 'none', consideramos visível.
		return ! wrap || wrap.style.display !== 'none';
	}

	function selectedLoopOrder() {
		var select = document.getElementById( 'htl-loop-orderby' );
		if ( ! select || select.selectedIndex < 0 ) {
			return { orderby: 'date', order: 'DESC' };
		}

		var option = select.options[ select.selectedIndex ];
		return {
			orderby: option.getAttribute( 'data-orderby' ) || 'date',
			order: option.getAttribute( 'data-order' ) || ''
		};
	}

	function buildLoopSnippet() {
		var postType = fieldValue( 'htl-loop-post-type' ) || 'post';
		// Se o campo está escondido (post type sem a taxonomia
		// "category"), nunca inclui o atributo no bloco gerado — mesmo
		// que tenha sobrado um valor selecionado de antes de trocar o
		// tipo de conteúdo.
		var category = categoryFieldIsVisible() ? fieldValue( 'htl-loop-category' ) : '';
		var count = parseInt( fieldValue( 'htl-loop-count' ), 10 ) || 5;
		var sort = selectedLoopOrder();
		var paged = checkboxIsChecked( 'htl-loop-paged' );

		var attrs = 'post_type="' + postType + '"';
		if ( ! paged ) {
			attrs += ' count="' + count + '"';
		}
		attrs += ' orderby="' + sort.orderby + '"';
		if ( sort.order ) {
			attrs += ' order="' + sort.order + '"';
		}
		if ( category ) {
			attrs += ' category="' + category + '"';
		}
		if ( paged ) {
			attrs += ' paged="true"';
		}

		// Dentro do {{loop}}, {{post_title}}/{{post_excerpt}}/{{permalink}}
		// passam a se referir ao post daquela iteração — as mesmas tags
		// usadas fora do loop, só que com significado diferente ali dentro.
		var block = (
			'{{loop ' + attrs + '}}\n' +
			'  <article>\n' +
			'    <h2><a href="{{permalink}}">{{post_title}}</a></h2>\n' +
			'    <p>{{post_excerpt}}</p>\n' +
			'  </article>\n' +
			'{{/loop}}\n'
		);

		// Com paginação marcada, insere também a tag que imprime a
		// navegação (links "página 2, 3...") logo abaixo da lista.
		return paged ? block + '{{pagination}}\n' : block;
	}

	/**
	 * Esconde o campo "Categoria" quando o post type escolhido não tem
	 * essa taxonomia (páginas, a maioria dos CPTs customizados) — em
	 * vez de deixar visível sem fazer efeito nenhum, o que fazia o loop
	 * "falhar silenciosamente" sem pista do motivo.
	 */
	function updateCategoryVisibility() {
		var select = document.getElementById( 'htl-loop-post-type' );
		var wrap = document.getElementById( 'htl-loop-category-wrap' );

		if ( ! select || ! wrap || ! window.htlEditorSettings ) {
			return;
		}

		var supported = window.htlEditorSettings.postTypesWithCategory || [];
		wrap.style.display = supported.indexOf( select.value ) !== -1 ? '' : 'none';
	}

	function initLoopHelper() {
		var paged = document.getElementById( 'htl-loop-paged' );
		var count = document.getElementById( 'htl-loop-count' );
		function syncCount() {
			count.disabled = paged.checked;
		}
		if ( paged && count ) {
			paged.addEventListener( 'change', syncCount );
			syncCount();
		}

		var button = document.getElementById( 'htl-loop-insert' );
		if ( button ) {
			button.addEventListener( 'click', function () {
				insertAtCursor( buildLoopSnippet() );
			} );
		}

		var postTypeSelect = document.getElementById( 'htl-loop-post-type' );
		if ( postTypeSelect ) {
			postTypeSelect.addEventListener( 'change', updateCategoryVisibility );
			updateCategoryVisibility(); // Estado inicial, já ao carregar a tela.
		}
	}

	function initTagInsert() {
		var reference = document.querySelector( '.htl-tag-reference' );
		if ( ! reference ) {
			return;
		}

		reference.addEventListener( 'click', function ( event ) {
			var button = event.target.closest ? event.target.closest( '.htl-tag' ) : null;
			if ( ! button || ! reference.contains( button ) ) {
				return;
			}

			var text = button.getAttribute( 'data-htl-insert' );
			if ( ! text ) {
				return;
			}

			insertAtCursor( text, button.getAttribute( 'data-htl-select' ) || '' );
		} );
	}

	function initPickers() {
		var includeButton = document.getElementById( 'htl-include-insert' );
		if ( includeButton ) {
			includeButton.addEventListener( 'click', function () {
				var select = document.getElementById( 'htl-include-template' );
				if ( ! select || ! select.value ) {
					announceInsert( false );
					return;
				}
				insertAtCursor( '{{include:' + select.value + '}}' );
			} );
		}

		var menuButton = document.getElementById( 'htl-menu-insert' );
		if ( menuButton ) {
			menuButton.addEventListener( 'click', function () {
				var select = document.getElementById( 'htl-menu-location' );
				if ( ! select || ! select.value ) {
					announceInsert( false );
					return;
				}
				insertAtCursor( '{{menu location="' + select.value + '"}}' );
			} );
		}
	}

	function initDiagnostics() {
		var button = document.getElementById( 'htl-check-template' );
		var report = document.getElementById( 'htl-template-report' );
		var field = document.getElementById( 'htl_template_html' );
		if ( ! button || ! report || ! field ) {
			return;
		}

		button.addEventListener( 'click', function () {
			var cm = htmlEditorInstance && htmlEditorInstance.codemirror;
			var html = cm ? cm.getValue() : field.value;
			var known = new Set();
			var warnings = new Set();
			var depth = 0;
			var includes = document.getElementById( 'htl-include-template' );
			document.querySelectorAll( '.htl-tag[data-htl-insert]' ).forEach( function ( chip ) {
				known.add( chip.getAttribute( 'data-htl-insert' ) );
			} );
			if ( includes ) {
				Array.from( includes.options ).forEach( function ( option ) {
					known.add( '{{include:' + option.value + '}}' );
				} );
			}

			( html.match( /\{\{[^{}]+\}\}/g ) || [] ).forEach( function ( tag ) {
				if ( /^\{\{loop(?:\s|\})/i.test( tag ) ) {
					if ( ++depth > 1 ) {
						warnings.add( i18nString( 'nestedLoop' ) );
					}
				} else if ( tag.toLowerCase() === '{{/loop}}' ) {
					if ( depth ) {
						depth--;
					} else {
						warnings.add( i18nString( 'brokenLoop' ) );
					}
				} else if ( known.has( tag ) || /^\{\{(?:meta(?:_url)?:[\w-]+\}\}|menu\s)/i.test( tag ) ) {
					return;
				} else if ( /^\{\{include:/i.test( tag ) ) {
					warnings.add( i18nString( 'missingInclude' ) + ' ' + tag );
				} else if ( ! window.htlEditorSettings.customTags ) {
					warnings.add( i18nString( 'unknownTag' ) + ' ' + tag );
				}
			} );
			if ( depth ) {
				warnings.add( i18nString( 'brokenLoop' ) );
			}
			report.textContent = warnings.size ? Array.from( warnings ).join( ' · ' ) : i18nString( 'checkPassed' );
		} );
	}

	function initPreview( root, htmlCM, cssCM, refresh ) {
		var toggle = document.getElementById( 'htl-preview-toggle' );
		if ( ! toggle ) {
			return null;
		}
		var panel = document.getElementById( 'htl-preview-panel' );
		var context = document.getElementById( 'htl-preview-context' );
		var device = document.getElementById( 'htl-preview-device' );
		var stage = document.getElementById( 'htl-preview-stage' );
		var frame = document.getElementById( 'htl-preview-frame' );
		var status = document.getElementById( 'htl-preview-status' );
		var settings = window.htlEditorSettings;
		var request;
		var timer;

		// Scale the whole viewport so media queries see the chosen CSS width.
		function resize() {
			if ( panel.hidden || ! stage.clientWidth ) {
				return;
			}
			var width = Number( device.value );
			var scale = Math.min( 1, stage.clientWidth / width );
			frame.style.width = width + 'px';
			frame.style.height = Math.ceil( stage.clientHeight / scale ) + 'px';
			frame.style.transform = 'translateX(-50%) scale(' + scale + ')';
		}

		function cancel() {
			clearTimeout( timer );
			if ( request ) {
				request.abort();
				request = null;
			}
		}

		async function render() {
			cancel();
			var current = new AbortController();
			request = current;
			status.textContent = i18nString( 'previewBusy' );
			try {
				var response = await fetch( window.ajaxurl, {
					method: 'POST',
					signal: current.signal,
					body: new URLSearchParams( {
						action: 'htl_live_preview',
						nonce: settings.previewNonce,
						template_id: settings.previewId,
						context_id: context.value,
						html: htmlCM ? htmlCM.getValue() : fieldValue( 'htl_template_html' ),
						css: cssCM ? cssCM.getValue() : fieldValue( 'htl_template_css' )
					} )
				} );
				var result = await response.json();
				if ( ! response.ok || ! result.success || typeof result.data !== 'string' ) {
					throw new Error( 'Preview unavailable' );
				}
				if ( request === current ) {
					frame.srcdoc = result.data;
					status.textContent = '';
				}
			} catch ( error ) {
				if ( request === current ) {
					status.textContent = i18nString( 'previewError' );
				}
			} finally {
				if ( request === current ) {
					request = null;
				}
			}
		}

		toggle.addEventListener( 'click', function () {
			panel.hidden = ! panel.hidden;
			root.classList.toggle( 'htl-previewing', ! panel.hidden );
			toggle.setAttribute( 'aria-expanded', ! panel.hidden );
			refresh();
			if ( panel.hidden ) {
				cancel();
				frame.srcdoc = '';
			} else {
				resize();
				render();
			}
		} );
		device.addEventListener( 'change', resize );
		context.addEventListener( 'change', render );
		new ResizeObserver( resize ).observe( stage );

		return function () {
			if ( ! panel.hidden ) {
				cancel();
				timer = setTimeout( render, 550 );
			}
		};
	}

	function initFind( getEditor ) {
		var toggle = document.getElementById( 'htl-find-toggle' );
		var bar = document.getElementById( 'htl-find-bar' );
		var query = document.getElementById( 'htl-find' );
		var replacement = document.getElementById( 'htl-replacement' );
		var prev = document.getElementById( 'htl-find-prev' );
		var next = document.getElementById( 'htl-find-next' );
		var replace = document.getElementById( 'htl-replace' );
		var all = document.getElementById( 'htl-replace-all' );
		var matches = [];
		var index = 0;
		var source = '';

		function show( select ) {
			var start = matches[ index ];
			var end = start + query.value.length;
			var found = matches.length > 0;
			document.getElementById( 'htl-find-count' ).textContent = ( found ? index + 1 : 0 ) + ' / ' + matches.length;
			document.getElementById( 'htl-find-before' ).textContent = found ? source.slice( Math.max( 0, start - 35 ), start ) : '';
			document.getElementById( 'htl-find-match' ).textContent = found ? query.value : '';
			document.getElementById( 'htl-find-after' ).textContent = found ? source.slice( end, end + 35 ) : '';
			prev.disabled = next.disabled = replace.disabled = all.disabled = ! found;
			if ( found && select ) {
				var editor = getEditor();
				if ( editor.cm ) {
					editor.cm.setSelection( editor.cm.posFromIndex( start ), editor.cm.posFromIndex( end ) );
				} else {
					editor.field.setSelectionRange( start, end );
				}
			}
		}

		function scan( select, offset ) {
			if ( bar.hidden ) {
				return;
			}
			var editor = getEditor();
			source = editor.cm ? editor.cm.getValue() : editor.field.value;
			matches = [];
			var term = query.value;
			if ( term ) {
				for ( var at = source.indexOf( term ); at !== -1; at = source.indexOf( term, at + term.length ) ) {
					matches.push( at );
				}
			}
			index = offset ? matches.findIndex( function ( pos ) { return pos >= offset; } ) : 0;
			if ( index < 0 ) {
				index = 0;
			}
			show( select );
		}

		function open() {
			var editor = getEditor();
			var start = editor.cm ? editor.cm.indexFromPos( editor.cm.getCursor( 'from' ) ) : editor.field.selectionStart;
			var selected = editor.cm ? editor.cm.getSelection() : editor.field.value.slice( start, editor.field.selectionEnd );
			if ( selected && ! /[\r\n]/.test( selected ) ) {
				query.value = selected;
			}
			bar.hidden = false;
			toggle.setAttribute( 'aria-expanded', 'true' );
			scan( true, start );
			query.focus();
			query.select();
		}

		function close() {
			bar.hidden = true;
			toggle.setAttribute( 'aria-expanded', 'false' );
			var editor = getEditor();
			( editor.cm || editor.field ).focus();
		}

		function move( delta ) {
			if ( matches.length ) {
				index = ( index + delta + matches.length ) % matches.length;
				show( true );
			}
		}

		function apply( every ) {
			if ( ! matches.length ) {
				return;
			}
			var editor = getEditor();
			if ( every && ! window.confirm( i18nString( 'replaceMatches' ).replace( '%1$d', matches.length ).replace( '%2$s', editor.name.toUpperCase() ) ) ) {
				return;
			}
			var start = every ? 0 : matches[ index ];
			var end = every ? source.length : start + query.value.length;
			var text = every ? source.split( query.value ).join( replacement.value ) : replacement.value;
			if ( editor.cm ) {
				editor.cm.replaceRange( text, editor.cm.posFromIndex( start ), editor.cm.posFromIndex( end ), 'htl-replace' );
				editor.cm.save();
			} else {
				editor.field.setRangeText( text, start, end, 'end' );
				editor.field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}
			scan( true, every ? 0 : start + text.length );
			if ( ! matches.length ) {
				// Disabling the last clicked button otherwise drops focus outside the workspace.
				replacement.focus();
			}
		}

		toggle.addEventListener( 'click', function () { bar.hidden ? open() : close(); } );
		document.getElementById( 'htl-find-close' ).addEventListener( 'click', close );
		query.addEventListener( 'input', function () { scan( true ); } );
		prev.addEventListener( 'click', function () { move( -1 ); } );
		next.addEventListener( 'click', function () { move( 1 ); } );
		replace.addEventListener( 'click', function () { apply( false ); } );
		all.addEventListener( 'click', function () { apply( true ); } );

		function shortcut( event ) {
			var editor = getEditor();
			var inCode = event.target === editor.field || ( editor.cm && editor.cm.getWrapperElement().contains( event.target ) );
			var inBar = event.target === query || event.target === replacement;
			if ( ( inCode || inBar ) && ( event.ctrlKey || event.metaKey ) && ! event.altKey && ! event.shiftKey && event.key.toLowerCase() === 'f' ) {
				open();
			} else if ( ! bar.hidden && event.key === 'Escape' ) {
				close();
			} else if ( ! bar.hidden && inBar && event.key === 'Enter' ) {
				if ( event.target === query ) {
					move( event.shiftKey ? -1 : 1 );
				} else {
					apply( false );
				}
			} else {
				return false;
			}
			event.preventDefault();
			event.stopPropagation();
			return true;
		}
		return { scan: scan, shortcut: shortcut };
	}

	function initWorkspace() {
		var root = document.getElementById( 'htl-workspace' );
		if ( ! root ) {
			return;
		}
		var html = document.getElementById( 'htl_template_html' );
		var css = document.getElementById( 'htl_template_css' );
		var htmlCM = htmlEditorInstance && htmlEditorInstance.codemirror;
		var cssCM = cssEditorInstance && cssEditorInstance.codemirror;
		var dirty = document.getElementById( 'htl-dirty' );
		var expand = document.getElementById( 'htl-expand' );
		var save = document.getElementById( 'htl-save' );
		var suggestions = document.getElementById( 'htl-suggestions' );
		var original = [ htmlCM ? htmlCM.getValue() : html.value, cssCM ? cssCM.getValue() : css.value ];
		var active = 'html';
		var expanded = false;
		var selected = 0;
		var tags = [];
		document.querySelectorAll( '.htl-tag[data-htl-insert]' ).forEach( function ( chip ) {
			tags.push( chip.getAttribute( 'data-htl-insert' ) );
		} );

		function refresh() {
			var cm = active === 'html' ? htmlCM : cssCM;
			if ( cm ) {
				cm.refresh();
			}
		}

		var find = initFind( function () {
			return { name: active, cm: active === 'html' ? htmlCM : cssCM, field: active === 'html' ? html : css };
		} );

		function switchTab( name ) {
			active = name;
			suggestions.hidden = true;
			[ 'html', 'css' ].forEach( function ( key ) {
				var tab = document.getElementById( 'htl-tab-' + key );
				tab.tabIndex = key === active ? 0 : -1;
				tab.setAttribute( 'aria-selected', key === active );
				document.getElementById( 'htl-panel-' + key ).hidden = key !== active;
			} );
			refresh();
			find.scan( true );
		}
		[ 'html', 'css' ].forEach( function ( key ) {
			var tab = document.getElementById( 'htl-tab-' + key );
			var panel = document.getElementById( 'htl-panel-' + key );
			panel.setAttribute( 'role', 'tabpanel' );
			panel.setAttribute( 'aria-labelledby', tab.id );
			tab.addEventListener( 'click', function () { switchTab( key ); } );
			tab.addEventListener( 'keydown', function ( event ) {
				if ( [ 'ArrowLeft', 'ArrowRight', 'Home', 'End' ].includes( event.key ) ) {
					event.preventDefault();
					var next = event.key === 'Home' || ( event.key !== 'End' && key === 'css' ) ? 'html' : 'css';
					document.getElementById( 'htl-tab-' + next ).focus();
					switchTab( next );
				}
			} );
		} );

		function selectSuggestion( index ) {
			selected = index;
			Array.from( suggestions.children ).forEach( function ( button, i ) {
				button.setAttribute( 'aria-pressed', i === selected );
			} );
		}

		function suggest() {
			suggestions.hidden = true;
			if ( active !== 'html' || ( htmlCM ? htmlCM.somethingSelected() : html.selectionStart !== html.selectionEnd ) ) {
				return;
			}
			var cursor = htmlCM && htmlCM.getCursor();
			var line = htmlCM ? htmlCM.getLine( cursor.line ) : html.value;
			var end = htmlCM ? cursor.ch : html.selectionStart;
			var match = line.slice( 0, end ).match( /\{\{[\w:]*$/ );
			if ( ! match ) {
				return;
			}
			var start = end - match[0].length;
			var suffix = line.slice( end ).match( /^(?:[\w:-]*\}\}|\}?)/ )[0];
			var to = end + suffix.length;
			var matches = tags.filter( function ( tag ) { return tag.startsWith( match[0] ); } ).slice( 0, 5 );
			suggestions.replaceChildren();
			matches.forEach( function ( tag ) {
				var button = document.createElement( 'button' );
				button.type = 'button';
				button.textContent = tag;
				button.addEventListener( 'mousedown', function ( event ) { event.preventDefault(); } );
				button.addEventListener( 'click', function () {
					suggestions.hidden = true;
					if ( htmlCM ) {
						htmlCM.setSelection( { line: cursor.line, ch: start }, { line: cursor.line, ch: to } );
					} else {
						html.selectionStart = start;
						html.selectionEnd = to;
					}
					insertAtCursor( tag, tag.includes( ':chave' ) ? 'chave' : '' );
				} );
				suggestions.appendChild( button );
			} );
			selectSuggestion( 0 );
			suggestions.hidden = ! matches.length;
		}

		var updatePreview = initPreview( root, htmlCM, cssCM, refresh );
		function changed() {
			find.scan( false );
			if ( updatePreview ) {
				updatePreview();
			}
			dirty.hidden = original[0] === ( htmlCM ? htmlCM.getValue() : html.value ) &&
				original[1] === ( cssCM ? cssCM.getValue() : css.value );
			document.getElementById( 'htl-template-report' ).textContent = '';
		}
		if ( htmlCM ) {
			htmlCM.on( 'change', changed );
			htmlCM.on( 'cursorActivity', suggest );
		} else {
			html.addEventListener( 'input', changed );
			html.addEventListener( 'input', suggest );
			html.addEventListener( 'click', suggest );
			html.addEventListener( 'keyup', function ( event ) {
				if ( [ 'ArrowLeft', 'ArrowRight', 'Home', 'End' ].includes( event.key ) ) {
					suggest();
				}
			} );
		}
		if ( cssCM ) {
			cssCM.on( 'change', changed );
		} else {
			css.addEventListener( 'input', changed );
		}

		root.addEventListener( 'focusin', function ( event ) {
			var panel = document.getElementById( 'htl-panel-html' );
			if ( ! panel.contains( event.target ) && ! suggestions.contains( event.target ) ) {
				suggestions.hidden = true;
			}
		} );

		function toggleScreen() {
			expanded = ! expanded;
			root.classList.toggle( 'htl-expanded', expanded );
			document.body.classList.toggle( 'htl-editing', expanded );
			expand.textContent = i18nString( expanded ? 'exitScreen' : 'fullScreen' );
			expand.setAttribute( 'aria-pressed', expanded );
			refresh();
			expand.focus();
		}
		expand.addEventListener( 'click', toggleScreen );
		document.addEventListener( 'focusin', function ( event ) {
			if ( expanded && ! root.contains( event.target ) && ! event.target.closest( '.CodeMirror-hints' ) ) {
				expand.focus();
			}
		} );

		// Use WordPress's own submit controls. Never fall back to publishing a draft.
		var updating = [ 'publish', 'private', 'future' ].includes( fieldValue( 'original_post_status' ) );
		var submit = document.getElementById( updating ? 'publish' : 'save-post' );
		save.disabled = ! submit;
		function saveTemplate() {
			if ( submit && ! submit.disabled ) {
				if ( htmlCM ) {
					htmlCM.save();
				}
				if ( cssCM ) {
					cssCM.save();
				}
				submit.click();
			}
		}
		save.addEventListener( 'click', saveTemplate );
		root.addEventListener( 'keydown', function ( event ) {
			if ( event.isComposing || ! event.key ) {
				return;
			}
			if ( ( event.ctrlKey || event.metaKey ) && ! event.altKey && ! event.shiftKey && event.key.toLowerCase() === 's' ) {
				event.preventDefault();
				event.stopPropagation();
				if ( ! event.repeat ) {
					saveTemplate();
				}
			} else if ( ! suggestions.hidden && ( event.target === html || ( htmlCM && htmlCM.getWrapperElement().contains( event.target ) ) ) &&
				[ 'ArrowDown', 'ArrowUp', 'Enter', 'Escape' ].includes( event.key ) ) {
				event.preventDefault();
				event.stopPropagation();
				if ( event.key === 'Escape' ) {
					suggestions.hidden = true;
				} else if ( event.key === 'Enter' ) {
					suggestions.children[ selected ].click();
				} else {
					var count = suggestions.children.length;
					selectSuggestion( ( selected + count + ( event.key === 'ArrowDown' ? 1 : -1 ) ) % count );
				}
			} else if ( ! find.shortcut( event ) && expanded && event.key === 'Escape' ) {
				event.preventDefault();
				toggleScreen();
			}
		}, true );
		document.getElementById( 'htl-toolbar' ).hidden = false;
		switchTab( 'html' );
		changed();
	}

	function initRemovalWarning() {
		var list = document.getElementById( 'posts-filter' );
		var editor = document.getElementById( 'delete-action' );
		function confirmRemoval( event ) {
			if ( ! window.confirm( i18nString( 'trashWarning' ) ) ) {
				event.preventDefault();
				event.stopImmediatePropagation();
			}
		}
		if ( editor && document.querySelector( '[data-htl-referenced]' ) ) {
			editor.addEventListener( 'click', function ( event ) {
				if ( event.target.closest( 'a.submitdelete' ) ) {
					confirmRemoval( event );
				}
			}, true );
		}
		if ( ! list ) {
			return;
		}
		list.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( 'a.submitdelete' );
			var row = link && link.closest( 'tr' );
			if ( row && row.querySelector( '[data-htl-referenced]' ) ) {
				confirmRemoval( event );
			}
		}, true );
		list.addEventListener( 'submit', function ( event ) {
			var action = list.elements.action.value;
			if ( action === '-1' && list.elements.action2 ) {
				action = list.elements.action2.value;
			}
			if ( ( action === 'trash' || action === 'delete' ) &&
				list.querySelector( 'tr:has(input[name="post[]"]:checked) [data-htl-referenced]' ) ) {
				confirmRemoval( event );
			}
		}, true );
	}

	// Anchor changed blocks on unique matching lines without a quadratic diff matrix.
	function showDiff( key, current, saved ) {
		var panel = document.getElementById( 'htl-diff-' + key );
		panel.hidden = current === saved;
		panel.textContent = '';
		if ( panel.hidden ) {
			return;
		}
		var before = current.split( '\n' );
		var after = saved.split( '\n' );
		var positions = new Map();
		after.forEach( function ( line, index ) {
			positions.set( line, positions.has( line ) ? -1 : index );
		} );
		var i = 0;
		var j = 0;
		panel.textContent = key.toUpperCase() + '\n';

		function block( tag, prefix, lines ) {
			if ( lines.length ) {
				var part = document.createElement( tag );
				part.textContent = prefix + lines.join( '\n' + prefix ) + '\n';
				panel.appendChild( part );
			}
		}

		while ( i < before.length || j < after.length ) {
			if ( before[ i ] === after[ j ] ) {
				i++;
				j++;
				continue;
			}
			var start = i;
			while ( i < before.length && ! ( positions.get( before[ i ] ) >= j ) ) {
				i++;
			}
			var end = i === before.length ? after.length : positions.get( before[ i ] );
			// Keep repeated unchanged lines at the end of the block out of the diff.
			var left = i;
			var right = end;
			while ( left > start && right > j && before[ left - 1 ] === after[ right - 1 ] ) {
				left--;
				right--;
			}
			block( 'strong', '@@ ', [ '-' + ( start + 1 ) + ' +' + ( j + 1 ) + ' @@' ] );
			block( 'del', '- ', before.slice( start, left ) );
			block( 'ins', '+ ', after.slice( j, right ) );
			j = end;
		}
	}

	function onCodeChange( changed ) {
		[ [ 'htl_template_html', htmlEditorInstance ], [ 'htl_template_css', cssEditorInstance ] ].forEach( function ( pair ) {
			if ( pair[ 1 ] ) {
				pair[ 1 ].codemirror.on( 'change', changed );
			} else {
				document.getElementById( pair[ 0 ] ).addEventListener( 'input', changed );
			}
		} );
	}

	function initHistory( currentTemplate, restoreCode ) {
		var select = document.getElementById( 'htl-revision' );
		if ( ! select ) {
			return;
		}
		var settings = window.htlEditorSettings;
		var restore = document.getElementById( 'htl-restore' );
		var status = document.getElementById( 'htl-revision-status' );
		var revision;
		var latest = 0;

		function compare() {
			var current = currentTemplate();
			var saved = revision || current;
			showDiff( 'html', current.html, saved.html );
			showDiff( 'css', current.css, saved.css );
			restore.disabled = current.html === saved.html && current.css === saved.css;
			if ( revision ) {
				status.textContent = i18nString( restore.disabled ? 'revisionSame' : 'revisionDiff' );
			}
		}

		select.addEventListener( 'change', async function () {
			var request = ++latest;
			revision = null;
			compare();
			status.textContent = '';
			if ( ! select.value ) {
				return;
			}
			status.textContent = i18nString( 'revisionBusy' );
			try {
				var response = await fetch( window.ajaxurl, {
					method: 'POST',
					body: new URLSearchParams( {
						action: 'htl_revision', template_id: settings.previewId,
						nonce: settings.revisionNonce, revision_id: select.value
					} )
				} );
				var result = await response.json();
				if ( request !== latest ) {
					return;
				}
				if ( ! response.ok || ! result.success || typeof result.data.html !== 'string' || typeof result.data.css !== 'string' ) {
					throw new Error( 'Revision unavailable' );
				}
				revision = {
					html: result.data.html.replace( /\r\n?/g, '\n' ),
					css: result.data.css.replace( /\r\n?/g, '\n' )
				};
				compare();
			} catch ( error ) {
				if ( request === latest ) {
					status.textContent = i18nString( 'revisionFailed' );
				}
			}
		} );

		restore.addEventListener( 'click', function () {
			if ( ! revision || restore.disabled || ! window.confirm( i18nString( 'revisionConfirm' ) ) ) {
				return;
			}
			restoreCode( revision );
			clearTimeout( timer );
			compare();
			status.textContent = i18nString( 'revisionDone' );
		} );

		var timer;
		function changed() {
			if ( revision ) {
				clearTimeout( timer );
				timer = setTimeout( compare, 200 );
			}
		}
		onCodeChange( changed );
	}

	function initRecovery( currentTemplate, restore ) {
		var panel = document.getElementById( 'htl-recovery' );
		if ( ! panel ) {
			return;
		}
		var status = document.getElementById( 'htl-recovery-status' );
		var recover = document.getElementById( 'htl-recover' );
		var discard = document.getElementById( 'htl-discard' );
		var initial = currentTemplate();
		var id = panel.dataset.template;
		var prefix = 'htl:recovery:1:' + panel.dataset.scope + ':';
		var fresh = panel.dataset.fresh === '1';
		var key = prefix + ( fresh ? 'new' : id );
		var last = null;
		var pending = null;
		var timer;
		var dirty = false;

		function same( a, b ) {
			return a.title === b.title && a.html === b.html && a.css === b.css;
		}

		function notice( message, canDiscard ) {
			panel.hidden = ! message;
			recover.hidden = ! pending;
			discard.hidden = ! canDiscard;
			if ( status.textContent !== message ) {
				status.textContent = message;
			}
		}

		function read( name ) {
			var raw = window.localStorage.getItem( name );
			if ( raw === null ) {
				return null;
			}
			var data;
			try {
				data = JSON.parse( raw );
			} catch ( error ) {
				window.localStorage.removeItem( name );
				return null;
			}
			if ( ! data || data.format !== initial.format || typeof data.title !== 'string' ||
				typeof data.html !== 'string' || typeof data.css !== 'string' ||
				! Number.isFinite( data.time ) || Date.now() - data.time > 7 * 86400000 ) {
				window.localStorage.removeItem( name );
				return null;
			}
			return data;
		}

		function offer( data ) {
			last = JSON.stringify( data );
			pending = data;
			notice( i18nString( 'recoveryPending' ).replace( '%s', new Date( data.time ).toLocaleString() ), true );
		}

		function fail() {
			pending = null;
			notice( i18nString( 'recoveryError' ), false );
		}

		// A save redirects to the editor. Only matching server content confirms success.
		try {
			var draft = read( key );
			if ( ! fresh && ! draft ) {
				var previous = read( prefix + 'new' );
				if ( previous && previous.id === id ) {
					key = prefix + 'new';
					draft = previous;
				}
			}
			if ( draft && same( draft, initial ) ) {
				window.localStorage.removeItem( key );
				key = prefix + ( fresh ? 'new' : id );
			} else if ( draft ) {
				offer( draft );
			}
		} catch ( error ) {
			fail();
			return;
		}

		function unchanged() {
			var raw = window.localStorage.getItem( key );
			if ( raw === last ) {
				return true;
			}
			var other = read( key );
			if ( other ) {
				offer( other );
				return false;
			}
			last = null;
			pending = null;
			notice( '', false );
			return raw === null;
		}

		function flush() {
			clearTimeout( timer );
			if ( ! dirty || pending ) {
				return;
			}
			try {
				if ( ! unchanged() ) {
					return;
				}
				var data = currentTemplate();
				if ( same( data, initial ) ) {
					window.localStorage.removeItem( key );
					last = null;
					notice( '', false );
				} else {
					data.time = Date.now();
					data.id = id;
					var raw = JSON.stringify( data );
					window.localStorage.setItem( key, raw );
					last = raw;
					notice( i18nString( 'recoverySaved' ), true );
				}
				dirty = false;
			} catch ( error ) {
				fail();
			}
		}

		function changed() {
			dirty = true;
			clearTimeout( timer );
			timer = setTimeout( flush, 600 );
		}
		recover.addEventListener( 'click', function () {
			if ( ! pending || ! window.confirm( i18nString( 'recoveryConfirm' ) ) ) {
				return;
			}
			try {
				if ( ! unchanged() || ! pending ) {
					return;
				}
			} catch ( error ) {
				fail();
				return;
			}
			var data = pending;
			pending = null;
			restore( data );
			changed();
			flush();
		} );
		discard.addEventListener( 'click', function () {
			if ( ! window.confirm( i18nString( 'recoveryDiscard' ) ) ) {
				return;
			}
			try {
				if ( ! unchanged() ) {
					return;
				}
				window.localStorage.removeItem( key );
				last = null;
				var resume = pending && dirty;
				pending = null;
				dirty = false;
				notice( '', false );
				if ( resume ) {
					changed();
				}
			} catch ( error ) {
				fail();
			}
		} );

		document.getElementById( 'title' ).addEventListener( 'input', changed );
		onCodeChange( changed );
		window.addEventListener( 'pagehide', flush );
		document.addEventListener( 'visibilitychange', function () {
			if ( document.hidden ) {
				flush();
			}
		} );
	}

	function initTransfer() {
		var input = document.getElementById( 'htl-import' );
		var download = document.getElementById( 'htl-export' );
		var title = document.getElementById( 'title' );
		if ( ! input || ! download || ! title ) {
			return;
		}
		var status = document.getElementById( 'htl-transfer-status' );
		var html = document.getElementById( 'htl_template_html' );
		var css = document.getElementById( 'htl_template_css' );
		var htmlCM = htmlEditorInstance && htmlEditorInstance.codemirror;
		var cssCM = cssEditorInstance && cssEditorInstance.codemirror;
		var format = 'html-templates-lite/1';
		var latestImport = 0;

		function currentTemplate() {
			return {
				format: format,
				title: title.value,
				html: htmlCM ? htmlCM.getValue() : html.value,
				css: cssCM ? cssCM.getValue() : css.value
			};
		}

		function update( field, cm, value ) {
			if ( cm ) {
				cm.setValue( value );
				cm.save();
			} else {
				field.value = value;
				field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}
		}

		function fillCode( data ) {
			update( html, htmlCM, data.html );
			update( css, cssCM, data.css );
		}

		function fillEditor( data ) {
			update( title, null, data.title );
			fillCode( data );
			var prompt = document.getElementById( 'title-prompt-text' );
			if ( prompt ) {
				prompt.style.visibility = data.title ? 'hidden' : 'visible';
			}
		}

		function closePreview() {
			var preview = document.getElementById( 'htl-preview-panel' );
			if ( preview && ! preview.hidden ) {
				document.getElementById( 'htl-preview-toggle' ).click();
			}
		}

		initRecovery( currentTemplate, function ( draft ) {
			closePreview();
			fillEditor( draft );
		} );

		initHistory( currentTemplate, function ( revision ) {
			closePreview();
			fillCode( revision );
		} );

		var library = document.getElementById( 'htl-starters' );
		if ( library ) {
			library.hidden = false;
			var initial = currentTemplate();
			library.open = ! initial.html && ! initial.css;
			document.getElementById( 'htl-use-starter' ).addEventListener( 'click', function () {
				var choice = library.querySelector( 'input:checked' );
				if ( ! choice ) {
					return;
				}
				var current = currentTemplate();
				if ( ( current.html || current.css ) && ! window.confirm( i18nString( 'replaceStarter' ) ) ) {
					return;
				}

				var model = JSON.parse( choice.dataset.starter );
				var context = document.getElementById( 'htl-preview-context' );
				if ( [ 'archive', 'search', '404' ].includes( choice.value ) ) {
					context.value = 'archive';
				} else if ( context.value === 'archive' ) {
					context.value = '0';
				}
				model.title = current.title || ( choice.value === 'blank' ? '' : model.title );
				fillEditor( model );
				library.open = false;
				var tab = document.getElementById( 'htl-tab-html' );
				if ( tab ) {
					tab.click();
					tab.focus();
				}
				status.textContent = '';
				document.getElementById( 'htl-starter-status' ).textContent = i18nString( 'starterApplied' );
			} );
		}

		download.addEventListener( 'click', function () {
			var data = currentTemplate();
			var blob = new Blob( [ JSON.stringify( data, null, 2 ) ], { type: 'application/json' } );
			var link = document.createElement( 'a' );
			link.download = ( data.title.replace( /[^a-z0-9_-]+/gi, '-' ).slice( 0, 80 ) || 'template' ) + '.json';
			link.href = URL.createObjectURL( blob );
			link.click();
			setTimeout( function () { URL.revokeObjectURL( link.href ); }, 0 );
		} );

		input.addEventListener( 'change', async function () {
			var request = ++latestImport;
			var file = input.files[0];
			if ( ! file ) {
				return;
			}
			input.value = '';
			status.textContent = '';
			var data;
			try {
				var source = await file.text();
				if ( request !== latestImport ) {
					return;
				}
				data = JSON.parse( source );
			} catch ( error ) {
				if ( request === latestImport ) {
					status.textContent = i18nString( 'invalidFile' );
				}
				return;
			}
			if ( ! data || data.format !== format || typeof data.title !== 'string' ||
				typeof data.html !== 'string' || typeof data.css !== 'string' ) {
				status.textContent = i18nString( 'invalidFile' );
				return;
			}
			var current = currentTemplate();
			if ( ( current.title || current.html || current.css ) && ! window.confirm( i18nString( 'replaceCode' ) ) ) {
				return;
			}

			closePreview();
			fillEditor( data );
			status.textContent = i18nString( 'imported' );
		} );
	}

	function init() {
		initRemovalWarning();
		if ( document.getElementById( 'posts-filter' ) ) {
			return;
		}
		initEditors();
		initTransfer();
		initWorkspace();
		initDiagnostics();
		initLoopHelper();
		initTagInsert();
		initPickers();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
