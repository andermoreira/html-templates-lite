const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const vm = require( 'node:vm' );

test( 'paged snippets follow the archive size and preserve the manual count when toggled off', () => {
	const events = {};
	const fields = {
		'htl-loop-paged': { checked: false, addEventListener( key, fn ) { events[ key ] = fn; } },
		'htl-loop-count': { value: '7' },
		'htl-loop-insert': { addEventListener( key, fn ) { events[ key ] = fn; } },
		htl_template_html: { value: '', focus() {} }
	};
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/admin.js' ), 'utf8' ), {
		window: {},
		document: { getElementById: id => fields[ id ], querySelector: () => null }
	} );
	fields[ 'htl-loop-paged' ].checked = true;
	events.change?.();
	events.click();
	assert.match( fields.htl_template_html.value, /paged="true"/ );
	assert.doesNotMatch( fields.htl_template_html.value, /count=/ );
	assert.match( fields.htl_template_html.value, /{{pagination}}/ );
	assert.equal( fields[ 'htl-loop-count' ].disabled, true );
	fields.htl_template_html.value = '';
	fields[ 'htl-loop-paged' ].checked = false;
	events.change();
	events.click();
	assert.match( fields.htl_template_html.value, /count="7"/ );
	assert.doesNotMatch( fields.htl_template_html.value, /paged=|{{pagination}}/ );
	assert.equal( fields[ 'htl-loop-count' ].disabled, false );
} );

test( 'template diagnostics report structural errors and leave the source untouched', () => {
	const report = { textContent: '' };
	let check;
	const fields = {
		'htl-check-template': { addEventListener( key, handler ) { check = handler; } },
		'htl-template-report': report,
		'htl-include-template': { options: [ { value: 'header' } ] },
		htl_template_html: { value: '{{loop}}{{loop}}{{/loop}}{{include:missing}}{{bad_tag}}' }
	};
	const settings = {
		i18n: { nestedLoop: 'Nested', brokenLoop: 'Unbalanced', missingInclude: 'Missing', unknownTag: 'Unknown', checkPassed: 'OK' }
	};
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/admin.js' ), 'utf8' ), {
		window: { htlEditorSettings: settings },
		document: {
			getElementById: id => fields[ id ],
			querySelector: () => null,
			querySelectorAll: () => [ { getAttribute: () => '{{post_title}}' } ]
		}
	} );
	const source = fields.htl_template_html.value;
	assert.equal( typeof check, 'function' );
	check();
	assert.equal( fields.htl_template_html.value, source );
	for ( const warning of [ 'Nested', 'Unbalanced', 'Missing', 'missing', 'Unknown', 'bad_tag' ] ) {
		assert.ok( report.textContent.includes( warning ) );
	}
	fields.htl_template_html.value = '{{include:header}}{{loop count="2"}}{{post_title}}{{meta:price}}{{/loop}}';
	check();
	assert.equal( report.textContent, 'OK' );
} );

function workspace( published = false, preview = null, confirm = () => false ) {
	function element( value = '' ) {
		const handlers = {};
		return {
			classList: { toggle( key, state ) { this[ key ] = state; } },
			value, hidden: false, attributes: {}, children: [],
			addEventListener( name, fn ) { ( handlers[ name ] ||= [] ).push( fn ); },
			fire( name, event = {} ) { handlers[ name ]?.forEach( fn => fn( event ) ); },
			click() { this.clicks = ( this.clicks || 0 ) + 1; this.fire( 'click' ); },
			focus() { this.focused = true; }, select() {},
			setSelectionRange( from, to ) { this.selectionStart = from; this.selectionEnd = to; },
			setAttribute( name, val ) { this.attributes[ name ] = String( val ); },
			appendChild( node ) { this.children.push( node ); },
			replaceChildren( ...nodes ) { this.children = nodes; },
			setRangeText( text, from, to ) {
				this.value = this.value.slice( 0, from ) + text + this.value.slice( to );
				this.selectionStart = this.selectionEnd = from + text.length;
			},
			dispatchEvent( event ) { this.fire( event.type ); }
		};
	}
	const els = {};
	for ( const id of [ 'htl-workspace', 'htl-toolbar', 'htl-tab-html', 'htl-tab-css', 'htl-panel-html', 'htl-panel-css',
		'htl_template_html', 'htl_template_css', 'htl-dirty', 'htl-expand', 'htl-save', 'htl-suggestions', 'htl-template-report',
		'htl-find-toggle', 'htl-find-bar', 'htl-find', 'htl-find-count', 'htl-find-prev', 'htl-find-next', 'htl-find-close',
		'htl-replacement', 'htl-replace', 'htl-replace-all', 'htl-find-before', 'htl-find-match', 'htl-find-after',
		'post', 'save-post', 'publish', 'original_post_status' ] ) {
		els[ id ] = element();
	}
	els['htl-find-bar'].hidden = true;
	if ( preview ) {
		for ( const name of [ 'toggle', 'panel', 'context', 'device', 'frame', 'stage', 'status' ] ) {
			els['htl-preview-' + name] = element();
		}
		els['htl-preview-panel'].hidden = true;
		els['htl-preview-context'].value = '22';
		els['htl-preview-device'].value = '1280';
		els['htl-preview-stage'].clientWidth = 640;
		els['htl-preview-stage'].clientHeight = 480;
		els['htl-preview-frame'].style = {};
	}
	els.original_post_status.value = published ? 'publish' : 'draft';
	const doc = Object.assign( element(), {
		body: element(),
		getElementById: id => els[ id ], querySelector: () => null,
		querySelectorAll: () => [ { getAttribute: () => '{{post_title}}' } ],
		createElement: () => element()
	} );
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/admin.js' ), 'utf8' ), {
		document: doc, Event, URLSearchParams, AbortController, fetch: preview,
		ResizeObserver: class { observe() {} },
		setTimeout, clearTimeout,
		window: { confirm, ajaxurl: '/ajax', htlEditorSettings: { previewId: 12, previewNonce: 'test', i18n: { unsaved: 'Modified' } } }
	} );
	return els;
}

test( 'editor switches tabs and tracks changes in both buffers, including undo', () => {
	const ui = workspace();
	assert.equal( ui['htl-panel-css'].hidden, true );
	ui['htl-tab-css'].click();
	assert.equal( ui['htl-panel-css'].hidden, false );
	assert.equal( ui['htl-panel-html'].hidden, true );
	assert.equal( ui['htl-tab-css'].attributes['aria-selected'], 'true' );
	ui.htl_template_css.value = 'body {}';
	ui.htl_template_css.fire( 'input' );
	ui['htl-tab-html'].click();
	assert.equal( ui['htl-dirty'].hidden, false );
	ui.htl_template_css.value = '';
	ui.htl_template_css.fire( 'input' );
	assert.equal( ui['htl-dirty'].hidden, true );
} );

test( 'keyboard save keeps drafts unpublished and updates published templates', () => {
	for ( const published of [ false, true ] ) {
		const ui = workspace( published );
		let prevented = false;
		ui['htl-workspace'].fire( 'keydown', {
			key: 's', ctrlKey: ! published, metaKey: published, stopPropagation() {}, preventDefault() { prevented = true; }
		} );
		assert.ok( prevented );
		assert.equal( ui[ published ? 'publish' : 'save-post' ].clicks, 1 );
		assert.equal( ui[ published ? 'save-post' : 'publish' ].clicks, undefined );
	}
} );

test( 'completion replaces a partial tag at the caret and preserves surrounding text', () => {
	const ui = workspace();
	const field = ui.htl_template_html;
	field.value = '<b>{{post_t}}</b>';
	field.selectionStart = field.selectionEnd = 11;
	field.fire( 'input' );
	assert.equal( ui['htl-suggestions'].children.length, 1 );
	ui['htl-suggestions'].children[0].click();
	assert.equal( field.value, '<b>{{post_title}}</b>' );
} );

test( 'Escape closes suggestions before leaving full screen', () => {
	const ui = workspace();
	const root = ui['htl-workspace'];
	ui['htl-expand'].click();
	assert.equal( root.classList['htl-expanded'], true );
	const field = ui.htl_template_html;
	field.value = '{{';
	field.selectionStart = field.selectionEnd = 2;
	field.fire( 'input' );
	const escape = { key: 'Escape', target: field, preventDefault() {}, stopPropagation() {} };
	root.fire( 'keydown', escape );
	assert.equal( ui['htl-suggestions'].hidden, true );
	assert.equal( root.classList['htl-expanded'], true );
	root.fire( 'keydown', escape );
	assert.equal( root.classList['htl-expanded'], false );
} );

test( 'completion inside an existing tag does not duplicate the suffix', () => {
	const ui = workspace();
	const field = ui.htl_template_html;
	field.value = '{{post_title}}<hr>';
	field.selectionStart = field.selectionEnd = 8;
	field.fire( 'input' );
	ui['htl-suggestions'].children[0].click();
	assert.equal( field.value, '{{post_title}}<hr>' );
} );

test( 'an open suggestion does not intercept Enter on the save button', () => {
	const ui = workspace();
	const field = ui.htl_template_html;
	field.value = '{{';
	field.selectionStart = field.selectionEnd = 2;
	field.fire( 'input' );
	ui['htl-workspace'].fire( 'keydown', {
		key: 'Enter', target: ui['htl-save'], preventDefault() { assert.fail( 'Intercepted Save' ); }, stopPropagation() {}
	} );
	assert.equal( field.value, '{{' );
} );

test( 'live preview uses unsaved values, resizes locally and ignores stale responses', async () => {
	const pending = [];
	const ui = workspace( false, ( url, options ) => new Promise( resolve => {
		pending.push( { options, respond: data => resolve( { ok: true, json: async () => ( { success: true, data } ) } ) } );
	} ) );
	const tick = () => new Promise( resolve => setImmediate( resolve ) );
	const panel = ui['htl-preview-panel'];
	const frame = ui['htl-preview-frame'];
	ui.htl_template_html.value = 'Unsaved';
	ui.htl_template_css.value = 'main {}';
	assert.equal( pending.length, 0 );
	ui['htl-preview-toggle'].click();
	assert.equal( panel.hidden, false );
	assert.equal( pending[0].options.body.get( 'html' ), 'Unsaved' );
	assert.equal( pending[0].options.body.get( 'css' ), 'main {}' );
	assert.equal( pending[0].options.body.get( 'context_id' ), '22' );
	ui['htl-preview-device'].value = '390';
	ui['htl-preview-device'].fire( 'change' );
	assert.equal( frame.style.width, '390px' );
	assert.equal( pending.length, 1 );
	ui['htl-preview-context'].value = '33';
	ui['htl-preview-context'].fire( 'change' );
	assert.equal( pending[0].options.signal.aborted, true );
	pending[1].respond( 'Current' );
	await tick();
	pending[0].respond( 'Stale' );
	await tick();
	assert.equal( frame.srcdoc, 'Current' );
	ui['htl-preview-toggle'].click();
	assert.equal( panel.hidden, true );
} );

test( 'JSON import validates the format and never saves or replaces existing work silently', async () => {
	const listeners = {};
	const fields = {
		'htl-import': { addEventListener( key, fn ) { listeners.import = fn; } },
		'htl-export': { addEventListener( key, fn ) { listeners.export = fn; } },
		'htl-transfer-status': {},
		title: { value: '', dispatchEvent() {} },
		htl_template_html: { value: '', dispatchEvent() {} },
		htl_template_css: { value: '', dispatchEvent() {} }
	};
	let blob;
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/admin.js' ), 'utf8' ), {
		document: {
			getElementById: id => fields[ id ], querySelector: () => null,
			createElement: () => ( { click() {} } )
		},
		Event, Blob, setTimeout,
		URL: { createObjectURL( value ) { blob = value; return 'blob:test'; }, revokeObjectURL() {} },
		window: { confirm: () => false, htlEditorSettings: { i18n: { invalidFile: 'Invalid' } } }
	} );
	const load = async data => {
		fields['htl-import'].files = [ { text: async () => JSON.stringify( data ) } ];
		await listeners.import();
	};
	const data = { format: 'html-templates-lite/1', title: 'Example', html: '<input pattern="\\d+">', css: 'body {}' };
	assert.equal( typeof listeners.import, 'function' );
	await load( { ...data, format: 'other' } );
	assert.equal( fields.htl_template_html.value, '' );
	assert.equal( fields['htl-transfer-status'].textContent, 'Invalid' );
	let finish;
	fields['htl-import'].files = [ { text: () => new Promise( resolve => { finish = resolve; } ) } ];
	const pending = listeners.import();
	await load( { format: 'invalid' } );
	finish( JSON.stringify( data ) );
	await pending;
	assert.equal( fields.htl_template_html.value, '' );
	assert.equal( fields['htl-transfer-status'].textContent, 'Invalid' );
	await load( data );
	assert.equal( fields.htl_template_html.value, data.html );
	assert.equal( fields.htl_template_css.value, data.css );
	assert.equal( fields.title.value, data.title );
	await load( { ...data, html: 'Overwrite' } );
	listeners.export();
	assert.deepEqual( JSON.parse( await blob.text() ), data );
} );

test( 'trash warning covers referenced rows and bulk selections only', () => {
	const handlers = {};
	const reference = { querySelector: () => ( {} ) };
	const ordinary = { querySelector: () => null };
	const list = { addEventListener( key, fn ) { handlers[ key ] = fn; } };
	let prompts = 0;
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/admin.js' ), 'utf8' ), {
		document: {
			getElementById: id => id === 'posts-filter' ? list : null, querySelector: () => null
		},
		window: { confirm() { prompts++; return false; }, htlEditorSettings: { i18n: { trashWarning: 'In use' } } }
	} );
	assert.equal( typeof handlers.click, 'function' );
	function remove( row ) {
		let cancelled = false;
		const link = { closest: () => row };
		handlers.click( { target: { closest: () => link }, preventDefault() { cancelled = true; }, stopImmediatePropagation() {} } );
		return cancelled;
	}
	assert.equal( remove( ordinary ), false );
	assert.equal( remove( reference ), true );
	list.querySelector = () => ( {} );
	list.elements = { action: { value: 'trash' }, action2: { value: '-1' } };
	handlers.submit( { preventDefault() {}, stopImmediatePropagation() {} } );
	assert.equal( prompts, 2 );
} );

test( 'starters preserve the title, confirm replacement and never save automatically', () => {
	let apply;
	let allow = false;
	const choice = { value: 'article', dataset: { starter: JSON.stringify( { title: 'Article', html: '<article>{{post_content}}</article>', css: 'article {}' } ) } };
	const fields = {
		'htl-import': { addEventListener() {} },
		'htl-export': { addEventListener() {} },
		'htl-starters': { open: true, querySelector: () => choice },
		'htl-use-starter': { addEventListener( key, fn ) { apply = fn; } },
		'htl-starter-status': {},
		'htl-transfer-status': {},
		'htl-preview-context': { value: '13' },
		'htl-preview-panel': { hidden: true },
		title: { value: 'My title', dispatchEvent() {} },
		htl_template_html: { value: '', dispatchEvent() {} },
		htl_template_css: { value: '', dispatchEvent() {} }
	};
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/admin.js' ), 'utf8' ), {
		document: { getElementById: id => fields[ id ], querySelector: () => null },
		Event, window: { confirm: () => allow, htlEditorSettings: { i18n: { starterApplied: 'Applied' } } }
	} );
	assert.equal( typeof apply, 'function' );
	apply();
	assert.equal( fields.title.value, 'My title' );
	assert.equal( fields.htl_template_html.value, '<article>{{post_content}}</article>' );
	assert.equal( fields.htl_template_css.value, 'article {}' );
	assert.equal( fields['htl-starters'].open, false );
	assert.equal( fields['htl-preview-context'].value, '13' );
	choice.value = 'archive';
	choice.dataset.starter = JSON.stringify( { title: 'Archive', html: '{{archive_title}}', css: '' } );
	apply();
	assert.equal( fields.htl_template_css.value, 'article {}' );
	allow = true;
	apply();
	assert.equal( fields.htl_template_css.value, '' );
	assert.equal( fields['htl-preview-context'].value, 'archive' );
	assert.equal( fields['htl-starter-status'].textContent, 'Applied' );
} );

test( 'rule priority updates conflicts and submitted indexes', () => {
	const events = {};
	function rule( type, category ) {
		const fields = [ type, category, '20' ].map( ( value, index ) => ( {
			value, name: 'htl_singular_rules[9][' + [ 'post_type', 'category', 'template_id' ][ index ] + ']',
			selectedOptions: [ { dataset: { categories: '1' } } ]
		} ) );
		const nodes = {};
		return {
			querySelectorAll: () => fields,
			querySelector: key => nodes[ key ] ||= { focus() {} }
		};
	}
	const general = rule( 'post', '' );
	const news = rule( 'post', 'news' );
	const page = rule( 'page', '' );
	const rows = [ general, news, page ];
	const table = {
		dataset: { covered: 'Covered by #%d', moved: 'Moved to %d' },
		tBodies: [ { rows, insertBefore( row, ref ) {
			rows.splice( rows.indexOf( row ), 1 );
			rows.splice( ref ? rows.indexOf( ref ) : rows.length, 0, row );
		} } ],
		addEventListener( name, fn ) { events[ name ] = fn; }
	};
	const elements = { 'htl-rules-table': table, 'htl-rule-add': { addEventListener() {} }, 'htl-rule-row-template': {}, 'htl-rule-status': {} };
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/settings.js' ), 'utf8' ), {
		document: { getElementById: id => elements[ id ] }
	} );
	const warning = news.querySelector( '.htl-rule-warning' );
	assert.equal( warning.textContent, 'Covered by #1' );
	assert.equal( page.querySelector( '.htl-rule-warning' ).hidden, true );
	events.click( { target: { closest: key => key === 'tr' ? news : key === '.htl-rule-up' } } );
	assert.equal( rows[ 0 ], news );
	assert.equal( warning.hidden, true );
	assert.equal( news.querySelectorAll()[ 0 ].name, 'htl_singular_rules[0][post_type]' );
	const duplicate = rule( 'post', 'news' );
	rows.push( duplicate );
	events.change();
	assert.equal( duplicate.querySelector( '.htl-rule-warning' ).textContent, 'Covered by #1' );
	news.querySelectorAll()[ 1 ].value = '';
	events.change();
	assert.equal( general.querySelector( '.htl-rule-warning' ).textContent, 'Covered by #1' );
} );

test( 'template history compares unsaved code and restores only after confirmation', async () => {
	const fields = {};
	function field( id, value = '' ) {
		fields[ id ] = { value, appendChild( node ) { this.textContent += node.textContent; }, addEventListener( key, fn ) { this[ key ] = fn; }, dispatchEvent( event ) { this[ event.type ]?.(); } };
	}
	[ 'htl-import', 'htl-export', 'htl-revision', 'htl-revision-status', 'htl-restore', 'htl-diff-html', 'htl-diff-css' ].forEach( id => field( id ) );
	field( 'title', 'Keep me' );
	field( 'htl_template_html', 'same\nunsaved\nend' );
	field( 'htl_template_css', 'main {}' );
	const revision = { html: 'same\n<script>old()</script>\nend', css: 'main {}' };
	let timer;
	let confirm = false;
	let result = { success: true, data: revision };
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/admin.js' ), 'utf8' ), {
		document: { createElement: () => ( {} ), getElementById: id => fields[ id ], querySelector: () => null },
		window: { confirm: () => confirm, htlEditorSettings: { previewId: 7, revisionNonce: 'test', i18n: { revisionSame: 'Same', revisionDone: 'Restored' } } },
		Event, URLSearchParams, setTimeout( fn ) { timer = fn; return 1; }, clearTimeout() { timer = null; },
		fetch: async ( url, request ) => {
			assert.equal( request.body.get( 'revision_id' ), '5' );
			assert.equal( request.body.has( 'html' ), false );
			return { ok: true, json: async () => result };
		}
	} );
	const select = fields['htl-revision'];
	const restore = fields['htl-restore'];
	select.value = '5';
	await select.change();
	assert.match( fields['htl-diff-html'].textContent, /- unsaved\n\+ <script>old\(\)<\/script>/ );
	assert.equal( fields['htl-diff-css'].hidden, true );
	restore.click();
	assert.equal( fields.htl_template_html.value, 'same\nunsaved\nend' );
	confirm = true;
	restore.click();
	assert.equal( fields.htl_template_html.value, revision.html );
	assert.equal( fields.title.value, 'Keep me' );
	timer?.();
	assert.equal( fields['htl-revision-status'].textContent, 'Restored' );
	assert.equal( restore.disabled, true );
	result = { success: false };
	await select.change();
	assert.equal( restore.disabled, true );
	assert.equal( fields['htl-diff-html'].hidden, true );
} );

test( 'literal find wraps, replaces in the active tab and confirms replace all', () => {
	let accept = false;
	let prompts = 0;
	const ui = workspace( false, null, () => { prompts++; return accept; } );
	const html = ui.htl_template_html;
	const css = ui.htl_template_css;
	const find = ui['htl-find'];
	const count = ui['htl-find-count'];
	html.value = 'A.b a.b a.b';
	css.value = 'a.b a.b';
	html.setSelectionRange( 4, 7 );
	const press = ( key, target, flags = {} ) => {
		let handled = false;
		ui['htl-workspace'].fire( 'keydown', { key, target, ...flags, preventDefault() { handled = true; }, stopPropagation() {} } );
		return handled;
	};
	assert.ok( press( 'f', html, { ctrlKey: true } ) );
	assert.equal( find.value, 'a.b' );
	assert.equal( count.textContent, '1 / 2' );
	assert.ok( press( 'Enter', find, { shiftKey: true } ) );
	assert.equal( html.selectionStart, 8 );
	assert.equal( count.textContent, '2 / 2' );
	assert.ok( press( 'Enter', find ) );
	assert.equal( html.selectionStart, 4 );
	ui['htl-replacement'].value = '$&';
	ui['htl-replace'].click();
	assert.equal( html.value, 'A.b $& a.b' );
	assert.equal( count.textContent, '1 / 1' );
	assert.equal( ui['htl-dirty'].hidden, false );
	ui['htl-tab-css'].click();
	assert.equal( count.textContent, '1 / 2' );
	ui['htl-replace-all'].click();
	assert.equal( css.value, 'a.b a.b' );
	accept = true;
	ui['htl-replace-all'].click();
	assert.equal( prompts, 2 );
	assert.equal( css.value, '$& $&' );
	assert.equal( html.value, 'A.b $& a.b' );
	assert.equal( ui['htl-replace'].disabled, true );
	assert.equal( ui['htl-replacement'].focused, true );
	assert.equal( ui['save-post'].clicks, undefined );
	find.value = '';
	find.fire( 'input' );
	assert.equal( ui['htl-replace-all'].disabled, true );
	assert.ok( press( 'Escape', find ) );
	assert.equal( ui['htl-find-bar'].hidden, true );
} );

test( 'find refreshes on edits without moving the caret or replacing stale text', () => {
	const ui = workspace();
	const html = ui.htl_template_html;
	html.value = 'xx xx';
	ui['htl-find-toggle'].click();
	ui['htl-find'].value = 'xx';
	ui['htl-find'].fire( 'input' );
	ui['htl-find-next'].click();
	assert.equal( html.selectionStart, 3 );
	html.value = 'xx';
	html.setSelectionRange( 1, 1 );
	html.fire( 'input' );
	assert.equal( html.selectionStart, 1 );
	assert.equal( ui['htl-find-count'].textContent, '1 / 1' );
	ui['htl-replacement'].value = '';
	ui['htl-replace'].click();
	assert.equal( html.value, '' );
	assert.equal( ui['htl-find-next'].disabled, true );
} );

function recoveryEditor( records, options = {} ) {
	const fields = {};
	const events = {};
	for ( const name of [ 'title', 'htl_template_html', 'htl_template_css', 'htl-import', 'htl-export', 'htl-recovery', 'htl-recovery-status', 'htl-recover', 'htl-discard' ] ) {
		fields[ name ] = {
			value: '', hidden: true,
			addEventListener( key, fn ) { this[ key ] = fn; },
			dispatchEvent( event ) { this[ event.type ]?.(); }
		};
	}
	fields.title.value = options.title ?? 'Original';
	fields.htl_template_html.value = options.html ?? '<main/>';
	fields.htl_template_css.value = options.css ?? '';
	fields['htl-recovery'].dataset = { scope: options.scope || 'site:1', template: options.id || '7', fresh: options.fresh ? '1' : '0' };
	const window = {
		addEventListener( key, fn ) { events[ key ] = fn; },
		confirm: () => options.confirm !== false,
		htlEditorSettings: { i18n: { recoveryError: 'Unavailable', recoveryPending: 'Recover %s', recoverySaved: 'Saved' } },
		localStorage: {
			getItem: key => records.get( key ) ?? null,
			setItem( key, value ) {
				if ( options.full ) { throw new Error( 'quota' ); }
				records.set( key, value );
			},
			removeItem: key => records.delete( key )
		}
	};
	let task;
	vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/admin.js' ), 'utf8' ), {
		window, Event,
		document: { getElementById: id => fields[ id ], querySelector: () => null, addEventListener() {} },
		setTimeout( fn ) { task = fn; return 1; }, clearTimeout() { task = null; }
	} );
	return { fields, flush: () => events.pagehide?.(), tick: () => task?.() };
}

test( 'local recovery protects work until explicit recovery or a matching saved version', () => {
	const records = new Map();
	const first = recoveryEditor( records );
	first.fields.title.value = 'Changed';
	first.fields.htl_template_html.value = '<p>unsaved</p>';
	first.fields.htl_template_css.value = 'p {}';
	first.fields.htl_template_css.input();
	first.tick();
	assert.equal( records.size, 1 );
	first.fields.htl_template_html.value = '<p>latest</p>';
	first.fields.htl_template_html.input();
	first.flush();
	for ( const options of [ { id: '8' }, { scope: 'site:2' } ] ) {
		assert.equal( recoveryEditor( records, options ).fields['htl-recover'].hidden, true );
	}
	const cancelled = recoveryEditor( records, { confirm: false } );
	cancelled.fields['htl-recover'].click();
	cancelled.fields['htl-discard'].click();
	assert.equal( cancelled.fields.title.value, 'Original' );
	assert.equal( records.size, 1 );
	const reopened = recoveryEditor( records, { html: 'server change' } );
	assert.equal( reopened.fields.htl_template_html.value, 'server change' );
	assert.equal( reopened.fields['htl-recover'].hidden, false );
	reopened.fields['htl-recover'].click();
	assert.equal( reopened.fields.title.value, 'Changed' );
	assert.equal( reopened.fields.htl_template_html.value, '<p>latest</p>' );
	assert.equal( reopened.fields.htl_template_css.value, 'p {}' );
	reopened.flush();
	assert.equal( records.size, 1 );
	recoveryEditor( records, { html: '<p>latest</p>', css: 'p {}', title: 'Changed' } );
	assert.equal( records.size, 0 );
} );

test( 'local recovery handles new templates, undo, discard, other tabs and storage failure', () => {
	const records = new Map();
	const write = ( editor, title ) => {
		editor.fields.title.value = title;
		editor.fields.title.input();
		editor.flush();
	};
	const a = recoveryEditor( records );
	const b = recoveryEditor( records );
	write( a, 'A' );
	write( b, 'B' );
	assert.equal( b.fields['htl-recover'].hidden, false );
	assert.equal( JSON.parse( Array.from( records.values() )[0] ).title, 'A' );
	write( a, 'Original' );
	assert.equal( records.size, 0 );
	const fresh = recoveryEditor( records, { fresh: true } );
	write( fresh, 'New title' );
	const again = recoveryEditor( records, { fresh: true, id: '99' } );
	again.fields['htl-recover'].click();
	assert.equal( again.fields.title.value, 'New title' );
	again.flush();
	recoveryEditor( records, { id: '99', title: 'New title' } );
	assert.equal( records.size, 0 );
	write( recoveryEditor( records ), 'Discard me' );
	const discard = recoveryEditor( records );
	discard.fields['htl-discard'].click();
	discard.flush();
	assert.equal( records.size, 0 );
	const failed = recoveryEditor( records, { full: true } );
	write( failed, 'Still typing' );
	assert.equal( failed.fields['htl-recovery-status'].textContent, 'Unavailable' );
	assert.equal( failed.fields.title.value, 'Still typing' );
} );

test( 'expired and malformed local drafts never reach the editor', () => {
	const records = new Map();
	const editor = recoveryEditor( records );
	editor.fields.title.value = 'Old';
	editor.fields.title.input();
	editor.flush();
	const [ [ key, raw ] ] = records;
	for ( const value of [ '{bad', JSON.stringify( { ...JSON.parse( raw ), time: Date.now() - 8 * 86400000 } ), JSON.stringify( { ...JSON.parse( raw ), html: 123 } ) ] ) {
		records.set( key, value );
		const reopened = recoveryEditor( records );
		assert.equal( reopened.fields.title.value, 'Original' );
		assert.equal( reopened.fields['htl-recover'].hidden, true );
		assert.equal( records.size, 0 );
	}
} );
