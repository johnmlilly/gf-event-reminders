/**
 * Progressive enhancement: turns the "Event dates" textarea (one Y-m-d per line)
 * into a list of native date pickers with Add/Remove. The textarea stays the
 * single source of truth and is what Gravity Forms saves.
 */
( function () {
	'use strict';

	function init() {
		var ta = document.getElementById( '_gform_setting_gfer_dates' );
		if ( ! ta || ta.dataset.gferEnhanced ) {
			return;
		}
		ta.dataset.gferEnhanced = '1';
		var i18n = window.gferDates || {};

		var wrap = document.createElement( 'div' );
		wrap.className = 'gfer-date-list';
		var list = document.createElement( 'div' );
		var addBtn = document.createElement( 'button' );
		addBtn.type = 'button';
		addBtn.className = 'button';
		addBtn.textContent = i18n.add || 'Add date';
		wrap.appendChild( list );
		wrap.appendChild( addBtn );
		ta.style.display = 'none';
		ta.parentNode.insertBefore( wrap, ta.nextSibling );

		function sync() {
			var values = [];
			var rows = list.querySelectorAll( '.gfer-date-row' );
			rows.forEach( function ( row ) {
				var input = row.querySelector( 'input' );
				var note = row.querySelector( '.gfer-note' );
				var v = input.value;
				var msg = '';
				if ( v ) {
					if ( values.indexOf( v ) !== -1 ) {
						msg = i18n.dup || 'Duplicate';
					} else if ( i18n.today && v < i18n.today ) {
						msg = i18n.past || 'Already passed';
					}
					values.push( v );
				}
				note.textContent = msg;
			} );
			ta.value = values.join( '\n' );
			ta.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		function addRow( value ) {
			var row = document.createElement( 'div' );
			row.className = 'gfer-date-row';
			row.style.cssText = 'display:flex;gap:8px;align-items:center;margin-bottom:6px';

			var input = document.createElement( 'input' );
			input.type = 'date';
			input.value = value || '';
			input.addEventListener( 'change', sync );

			var rm = document.createElement( 'button' );
			rm.type = 'button';
			rm.className = 'button button-link-delete';
			rm.textContent = i18n.remove || 'Remove';
			rm.addEventListener( 'click', function () {
				row.remove();
				sync();
			} );

			var note = document.createElement( 'span' );
			note.className = 'gfer-note';
			note.style.color = '#b32d2e';

			row.appendChild( input );
			row.appendChild( rm );
			row.appendChild( note );
			list.appendChild( row );
			return input;
		}

		ta.value.split( /[\r\n,]+/ ).map( function ( s ) {
			return s.trim();
		} ).filter( Boolean ).forEach( addRow );

		if ( ! list.children.length ) {
			addRow( '' );
		}

		addBtn.addEventListener( 'click', function () {
			addRow( '' ).focus();
		} );

		sync();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
