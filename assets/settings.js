( function () {
	function init() {
		var table = document.getElementById( 'htl-rules-table' );
		var addButton = document.getElementById( 'htl-rule-add' );
		var template = document.getElementById( 'htl-rule-row-template' );
		var status = document.getElementById( 'htl-rule-status' );
		if ( ! table || ! addButton || ! template ) {
			return;
		}

		var tbody = table.tBodies[ 0 ];
		var dragged;
		var target;

		function refresh() {
			var first = new Map();
			Array.from( tbody.rows ).forEach( function ( row, index ) {
				var fields = row.querySelectorAll( 'select' );
				var type = fields[ 0 ].value;
				var category = fields[ 1 ].value;
				var warning = row.querySelector( '.htl-rule-warning' );
				var general = type + ':';
				var key = general + category;
				var covered = first.get( key ) || first.get( general );
				var message = '';

				fields.forEach( function ( field ) {
					field.name = field.name.replace( /^htl_singular_rules\[\d+\]/, 'htl_singular_rules[' + index + ']' );
				} );
				row.querySelector( '.htl-rule-number' ).textContent = index + 1;
				row.querySelector( '.htl-rule-up' ).disabled = index === 0;
				row.querySelector( '.htl-rule-down' ).disabled = index === tbody.rows.length - 1;

				if ( type && category && ( fields[ 0 ].selectedOptions[ 0 ].dataset.categories === '0' || fields[ 1 ].selectedOptions[ 0 ].dataset.missing ) ) {
					message = table.dataset.incompatible;
				} else if ( type && Number( fields[ 2 ].value ) > 0 ) {
					if ( covered ) {
						message = table.dataset.covered.replace( '%d', covered );
					} else {
						first.set( key, index + 1 );
					}
				}
				warning.hidden = ! message;
				warning.textContent = message;
			} );
		}

		function move( row, destination ) {
			var rows = Array.from( tbody.rows );
			if ( destination < 0 || destination >= rows.length ) {
				return;
			}
			var down = rows.indexOf( row ) < destination;
			tbody.insertBefore( row, rows[ destination + ( down ? 1 : 0 ) ] || null );
			refresh();
			var button = row.querySelector( down ? '.htl-rule-down' : '.htl-rule-up' );
			if ( button.disabled ) {
				button = row.querySelector( down ? '.htl-rule-up' : '.htl-rule-down' );
			}
			button.focus();
			status.textContent = table.dataset.moved.replace( '%d', destination + 1 );
		}

		addButton.addEventListener( 'click', function () {
			tbody.insertAdjacentHTML( 'beforeend', template.textContent.trim().replace( /__IDX__/g, tbody.rows.length ) );
			refresh();
			tbody.lastElementChild.querySelector( 'select' ).focus();
		} );

		table.addEventListener( 'change', refresh );
		table.addEventListener( 'click', function ( event ) {
			var row = event.target.closest( 'tr' );
			var up = event.target.closest( '.htl-rule-up' );
			if ( event.target.closest( '.htl-rule-remove' ) ) {
				row.remove();
				refresh();
				addButton.focus();
			} else if ( up || event.target.closest( '.htl-rule-down' ) ) {
				move( row, Array.from( tbody.rows ).indexOf( row ) + ( up ? -1 : 1 ) );
			}
		} );

		function clearDrag() {
			if ( target ) {
				target.classList.remove( 'htl-drop-target' );
			}
			target = dragged = null;
		}

		table.addEventListener( 'dragstart', function ( event ) {
			if ( event.target.closest( '.htl-rule-handle' ) ) {
				dragged = event.target.closest( 'tr' );
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData( 'text/plain', String( dragged.sectionRowIndex ) );
			}
		} );
		table.addEventListener( 'dragover', function ( event ) {
			var row = event.target.closest( 'tbody tr' );
			if ( dragged && row && dragged !== row ) {
				event.preventDefault();
				if ( target && target !== row ) {
					target.classList.remove( 'htl-drop-target' );
				}
				target = row;
				target.classList.add( 'htl-drop-target' );
			}
		} );
		table.addEventListener( 'drop', function ( event ) {
			if ( dragged && target && target === event.target.closest( 'tbody tr' ) ) {
				event.preventDefault();
				move( dragged, target.sectionRowIndex );
			}
			clearDrag();
		} );
		table.addEventListener( 'dragend', clearDrag );
		refresh();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
