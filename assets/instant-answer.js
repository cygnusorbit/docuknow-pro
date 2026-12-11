/**
 * DocuKnow Pro Instant Answer: search docs and read an answer in a small panel. Plain ES5 + fetch.
 */
( function () {
	'use strict';

	function boot() {
	var cfg = window.dkpInstant || {};
	var t = cfg.i18n || {};
	var root = document.querySelector( '[data-dkp-ia]' );
	if ( ! root || ! window.fetch ) {
		return;
	}
	var toggle = root.querySelector( '[data-dkp-ia-toggle]' );
	var panel = root.querySelector( '.dkp-ia__panel' );
	var input = root.querySelector( '[data-dkp-ia-q]' );
	var list = root.querySelector( '[data-dkp-ia-results]' );
	var docBox = root.querySelector( '[data-dkp-ia-doc]' );
	var timer = null;
	var seq = 0;

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text ) {
			n.textContent = text;
		}
		return n;
	}

	function open( show ) {
		panel.hidden = ! show;
		toggle.setAttribute( 'aria-expanded', show ? 'true' : 'false' );
		root.classList.toggle( 'is-open', show );
		if ( show ) {
			setTimeout( function () { input.focus(); }, 30 );
		} else {
			toggle.focus();
		}
	}

	function showList() {
		docBox.hidden = true;
		docBox.innerHTML = '';
		list.hidden = false;
	}

	function status( text ) {
		list.innerHTML = '';
		list.appendChild( el( 'p', 'dkp-ia__status', text ) );
	}

	function search( q ) {
		var mine = ++seq;
		showList();
		if ( q.length < 2 ) {
			list.innerHTML = '';
			return;
		}
		status( t.searching || '…' );
		var url = cfg.search + ( cfg.search.indexOf( '?' ) === -1 ? '?' : '&' ) + 'q=' + encodeURIComponent( q ) + '&log=1' + ( cfg.product ? '&product=' + encodeURIComponent( cfg.product ) : '' );
		fetch( url, { credentials: 'same-origin' } ).then( function ( r ) {
			return r.ok ? r.json() : [];
		} ).then( function ( rows ) {
			if ( mine !== seq ) {
				return;
			}
			list.innerHTML = '';
			if ( ! rows || ! rows.length ) {
				status( t.none || '' );
				return;
			}
			var ul = el( 'ul', 'dkp-ia__list' );
			rows.forEach( function ( row ) {
				var li = el( 'li' );
				var b = el( 'button', 'dkp-ia__item' );
				b.type = 'button';
				b.appendChild( el( 'span', 'dkp-ia__item-title', row.title ) );
				if ( row.excerpt ) {
					b.appendChild( el( 'span', 'dkp-ia__item-text', row.excerpt ) );
				}
				b.addEventListener( 'click', function () {
					read( row );
				} );
				li.appendChild( b );
				ul.appendChild( li );
			} );
			list.appendChild( ul );
		} ).catch( function () {
			if ( mine === seq ) {
				status( t.none || '' );
			}
		} );
	}

	function read( row ) {
		list.hidden = true;
		docBox.hidden = false;
		docBox.innerHTML = '';
		var back = el( 'button', 'dkp-ia__back', '← ' + ( t.back || 'Back' ) );
		back.type = 'button';
		back.addEventListener( 'click', function () {
			showList();
			input.focus();
		} );
		docBox.appendChild( back );
		var title = el( 'h3', 'dkp-ia__doc-title', row.title );
		docBox.appendChild( title );
		var body = el( 'div', 'dkp-ia__doc-body', t.loading || '…' );
		docBox.appendChild( body );
		var more = el( 'a', 'dkp-ia__open', t.open || 'Open' );
		more.href = row.url;
		docBox.appendChild( more );
		back.focus();
		fetch( cfg.doc + encodeURIComponent( row.id ) + ( cfg.doc.indexOf( '?' ) === -1 ? '?' : '&' ) + '_fields=content', { credentials: 'same-origin' } ).then( function ( r ) {
			return r.ok ? r.json() : null;
		} ).then( function ( data ) {
			if ( ! data || ! data.content || data.content.protected || ! data.content.rendered ) {
				body.textContent = t.error || '';
				return;
			}
			// The REST answer is the doc's own content, already filtered by WordPress for this visitor.
			body.innerHTML = data.content.rendered;
			Array.prototype.forEach.call( body.querySelectorAll( 'script, style, iframe, form, .dk-doc__nav, .dk-toc, .dk-feedback' ), function ( n ) {
				n.parentNode.removeChild( n );
			} );
			Array.prototype.forEach.call( body.querySelectorAll( 'a[href]' ), function ( a ) {
				a.setAttribute( 'target', '_top' );
			} );
		} ).catch( function () {
			body.textContent = t.error || '';
		} );
	}

	toggle.addEventListener( 'click', function () {
		open( panel.hidden );
	} );
	root.querySelector( '[data-dkp-ia-close]' ).addEventListener( 'click', function () {
		open( false );
	} );
	root.querySelector( '[data-dkp-ia-form]' ).addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		clearTimeout( timer );
		search( input.value.trim() );
	} );
	input.addEventListener( 'input', function () {
		clearTimeout( timer );
		timer = setTimeout( function () {
			search( input.value.trim() );
		}, 280 );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! panel.hidden ) {
			open( false );
		}
	} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
