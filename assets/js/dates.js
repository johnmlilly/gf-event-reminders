/**
 * Replaces the "Event dates" textarea (one Y-m-d per line, what Gravity Forms saves)
 * with a list of date pickers, each showing exactly when its reminder will go out.
 */
( function () {
	'use strict';

	var i18n = window.gferDates || {};

	function byName( name ) {
		return document.querySelector( '[name="_gform_setting_' + name + '"]' ) || document.getElementById( name ) || document.getElementById( '_gform_setting_' + name );
	}

	function el( tag, props, style ) {
		var e = document.createElement( tag );
		Object.keys( props || {} ).forEach( function ( k ) { e[ k ] = props[ k ]; } );
		if ( style ) { e.style.cssText = style; }
		return e;
	}

	/** Y-m-d minus N days, as a Date at UTC noon (avoids timezone drift). */
	function sendDate( ymd, days ) {
		var p = ymd.split( '-' );
		var d = new Date( Date.UTC( +p[0], +p[1] - 1, +p[2], 12 ) );
		d.setUTCDate( d.getUTCDate() - days );
		return d;
	}

	function fmt( d ) {
		return d.toLocaleDateString( undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' } );
	}

	function init() {
		var ta = byName( 'gfer_dates' );
		if ( ! ta || ta.dataset.gferEnhanced ) {
			return;
		}
		ta.dataset.gferEnhanced = '1';

		var daysInput = byName( 'gfer_days_before' );
		var hourSelect = byName( 'gfer_send_hour' );
		if ( hourSelect ) { hourSelect.style.maxWidth = '200px'; }
		if ( daysInput ) { daysInput.style.maxWidth = '100px'; }

		var wrap = el( 'div', { className: 'gfer-date-list' } );
		var list = el( 'div' );
		var empty = el( 'p', { textContent: i18n.empty || 'No dates yet.' }, 'margin:0 0 10px;color:#646970;font-style:italic' );
		var addBtn = el( 'button', { type: 'button', className: 'button', textContent: '+ ' + ( i18n.add || 'Add a date' ) } );
		wrap.appendChild( empty );
		wrap.appendChild( list );
		wrap.appendChild( addBtn );
		ta.style.display = 'none';
		ta.parentNode.insertBefore( wrap, ta.nextSibling );

		function days() {
			var n = daysInput ? parseInt( daysInput.value, 10 ) : 1;
			return isNaN( n ) || n < 0 ? 0 : n;
		}

		function timeLabel() {
			return hourSelect && hourSelect.selectedIndex >= 0 ? hourSelect.options[ hourSelect.selectedIndex ].text : '';
		}

		function sync() {
			var values = [];
			var rows = list.querySelectorAll( '.gfer-date-row' );
			empty.style.display = rows.length ? 'none' : '';

			rows.forEach( function ( row ) {
				var v = row.querySelector( 'input' ).value;
				var note = row.querySelector( '.gfer-note' );
				var color = '#646970';
				var msg = '';

				if ( ! v ) {
					msg = i18n.pick || 'Pick a date';
				} else if ( values.indexOf( v ) !== -1 ) {
					msg = i18n.dup || 'This date is already in the list';
					color = '#b32d2e';
				} else if ( i18n.today && v < i18n.today ) {
					msg = i18n.past || 'This date has passed, so no reminder will be sent';
					color = '#996800';
				} else {
					msg = ( i18n.sends || 'Reminder sends %s' ).replace( '%s', fmt( sendDate( v, days() ) ) + ( timeLabel() ? ' · ' + timeLabel() : '' ) );
					color = '#007017';
				}
				if ( v ) { values.push( v ); }
				note.textContent = msg;
				note.style.color = color;
			} );

			ta.value = values.join( '\n' );
			ta.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		function addRow( value ) {
			var row = el( 'div', { className: 'gfer-date-row' }, 'display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:8px' );
			var input = el( 'input', { type: 'date', value: value || '' }, 'max-width:180px' );
			input.setAttribute( 'aria-label', i18n.dateLabel || 'Event date' );
			input.addEventListener( 'change', sync );
			input.addEventListener( 'input', sync );

			var rm = el( 'button', { type: 'button', className: 'button-link button-link-delete', textContent: i18n.remove || 'Remove' } );
			rm.addEventListener( 'click', function () {
				row.remove();
				sync();
			} );

			var note = el( 'span', { className: 'gfer-note' }, 'font-size:13px' );

			row.appendChild( input );
			row.appendChild( rm );
			row.appendChild( note );
			list.appendChild( row );
			return input;
		}

		ta.value.split( /[\r\n,]+/ ).map( function ( s ) { return s.trim(); } )
			.filter( function ( s ) { return /^\d{4}-\d{2}-\d{2}$/.test( s ); } )
			.forEach( addRow );

		addBtn.addEventListener( 'click', function () {
			addRow( '' ).focus();
			sync();
		} );
		if ( daysInput ) { daysInput.addEventListener( 'input', sync ); }
		if ( hourSelect ) { hourSelect.addEventListener( 'change', sync ); }

		if ( ! list.children.length ) {
			addRow( '' );
		}
		sync();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
	window.addEventListener( 'load', init ); // In case GF renders the field late.
} )();
