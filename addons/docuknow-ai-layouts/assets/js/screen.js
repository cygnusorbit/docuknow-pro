/**
 * DocuKnow AI Layouts screen. Everything from the server is inserted as text. Plain ES5 + fetch.
 */
( function () {
	'use strict';
	var cfg = window.dkAiLay;
	var go = document.querySelector( '[data-dkailay-go]' );
	if ( ! cfg || ! go ) { return; }
	var status = document.querySelector( '[data-dkailay-status]' );
	var preview = document.querySelector( '[data-dkailay-preview]' );
	var body = document.querySelector( '[data-dkailay-body]' );
	var nameInput = document.getElementById( 'dkailay-name' );
	var save = document.querySelector( '[data-dkailay-save]' );
	var saved = document.querySelector( '[data-dkailay-saved]' ) || status;
	var draft = '';

	function call( action, data ) {
		var p = new URLSearchParams();
		p.set( 'action', action );
		p.set( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( k ) { p.set( k, data[ k ] ); } );
		return window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: p } ).then( function ( r ) { return r.json(); } );
	}
	function msg( res ) { return res && res.data && res.data.message ? res.data.message : 'Error'; }
	function heading( text ) {
		var h = document.createElement( 'h3' );
		h.textContent = text;
		return h;
	}

	go.addEventListener( 'click', function () {
		go.disabled = true;
		status.textContent = cfg.working;
		call( 'docuknow_ailay_generate', {
			module: document.getElementById( 'dkailay-module' ).value,
			request: document.getElementById( 'dkailay-request' ).value
		} ).then( function ( res ) {
			go.disabled = false;
			if ( ! res || ! res.success ) { status.textContent = msg( res ); return; }
			status.textContent = '';
			saved.textContent = '';
			draft = res.data.draft;
			nameInput.value = res.data.name;
			body.textContent = '';
			body.appendChild( heading( cfg.colors ) );
			var keys = Object.keys( res.data.colors );
			if ( ! keys.length ) {
				var none = document.createElement( 'p' );
				none.textContent = cfg.none;
				body.appendChild( none );
			}
			var sw = document.createElement( 'div' );
			sw.className = 'dkailay-swatches';
			keys.forEach( function ( k ) {
				var s = document.createElement( 'span' );
				s.className = 'dkailay-swatch';
				s.title = k + ' ' + res.data.colors[ k ];
				s.style.backgroundColor = res.data.colors[ k ];
				sw.appendChild( s );
			} );
			body.appendChild( sw );
			body.appendChild( heading( cfg.layout ) );
			var ul = document.createElement( 'ul' );
			ul.className = 'dkailay-outline';
			res.data.outline.forEach( function ( row ) {
				var li = document.createElement( 'li' );
				li.style.marginLeft = ( row.depth * 16 ) + 'px';
				li.textContent = row.text;
				ul.appendChild( li );
			} );
			body.appendChild( ul );
			preview.hidden = false;
		} ).catch( function () { go.disabled = false; status.textContent = 'Error'; } );
	} );

	save.addEventListener( 'click', function () {
		save.disabled = true;
		saved.textContent = cfg.saving;
		call( 'docuknow_ailay_save', { draft: draft, name: nameInput.value } ).then( function ( res ) {
			save.disabled = false;
			saved.textContent = res && res.success ? cfg.saved : msg( res );
		} ).catch( function () { save.disabled = false; saved.textContent = 'Error'; } );
	} );
}() );
