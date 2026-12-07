/**
 * DocuKnow AI settings screen: provider fields, test button, category suggestions. Plain ES5 + fetch.
 */
( function () {
	'use strict';
	var cfg = window.dkAiScreen;
	if ( ! cfg ) { return; }

	function call( action, data ) {
		var body = new URLSearchParams();
		body.set( 'action', action );
		body.set( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( k ) { body.set( k, data[ k ] ); } );
		return window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) { return r.json(); } );
	}

	var select = document.querySelector( '[data-dkai-provider]' );
	function fields() {
		var v = select ? select.value : 'mock', i, rows;
		rows = document.querySelectorAll( '[data-dkai-real]' );
		for ( i = 0; i < rows.length; i++ ) { rows[ i ].hidden = 'mock' === v; }
		rows = document.querySelectorAll( '[data-dkai-url]' );
		for ( i = 0; i < rows.length; i++ ) { rows[ i ].hidden = 'openai' !== v; }
	}
	if ( select ) { select.addEventListener( 'change', fields ); fields(); }

	var test = document.querySelector( '[data-dkai-test]' );
	var testOut = document.querySelector( '[data-dkai-test-out]' );
	if ( test ) {
		test.addEventListener( 'click', function () {
			testOut.textContent = cfg.testing;
			call( 'docuknow_ai_test' ).then( function ( res ) {
				testOut.textContent = res && res.success ? res.data.text : ( res && res.data ? res.data.message : 'Error' );
			} ).catch( function () { testOut.textContent = 'Error'; } );
		} );
	}

	var find = document.querySelector( '[data-dkai-find]' );
	var results = document.querySelector( '[data-dkai-results]' );
	function line( doc ) {
		var row = document.createElement( 'p' );
		row.className = 'dkai-row';
		var title = document.createElement( 'strong' );
		title.textContent = doc.title || ( '#' + doc.id );
		var info = document.createElement( 'span' );
		info.textContent = ' ' + cfg.working;
		row.appendChild( title );
		row.appendChild( info );
		results.appendChild( row );
		return { row: row, info: info };
	}
	function suggest( docs, idx ) {
		if ( idx >= docs.length ) { return; }
		var doc = docs[ idx ], ui = line( doc );
		call( 'docuknow_ai_suggest', { post_id: doc.id } ).then( function ( res ) {
			var cat = res && res.success ? res.data.category : '';
			if ( ! cat ) {
				ui.info.textContent = ' - ' + ( res && ! res.success && res.data ? res.data.message : cfg.nomatch );
				suggest( docs, idx + 1 );
				return;
			}
			ui.info.textContent = ' -> ' + cat + ' ';
			var ok = document.createElement( 'button' );
			ok.type = 'button'; ok.className = 'button button-small'; ok.textContent = cfg.accept;
			var no = document.createElement( 'button' );
			no.type = 'button'; no.className = 'button button-small'; no.textContent = cfg.skip;
			ui.row.appendChild( ok ); ui.row.appendChild( document.createTextNode( ' ' ) ); ui.row.appendChild( no );
			ok.addEventListener( 'click', function () {
				ok.disabled = true;
				call( 'docuknow_ai_apply', { post_id: doc.id, category: cat } ).then( function ( r ) {
					ui.info.textContent = r && r.success ? ' -> ' + cat + ' (' + cfg.done + ')' : ' Error';
					ok.remove(); no.remove();
				} );
			} );
			no.addEventListener( 'click', function () { ok.remove(); no.remove(); } );
			suggest( docs, idx + 1 );
		} ).catch( function () { ui.info.textContent = ' Error'; } );
	}
	if ( find ) {
		find.addEventListener( 'click', function () {
			results.textContent = '';
			call( 'docuknow_ai_list' ).then( function ( res ) {
				if ( ! res || ! res.success ) { results.textContent = res && res.data ? res.data.message : 'Error'; return; }
				if ( ! res.data.docs.length ) { results.textContent = cfg.none; return; }
				suggest( res.data.docs, 0 );
			} );
		} );
	}
}() );
