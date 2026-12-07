/**
 * DocuKnow AI Pro screen: missing topics and related docs. Plain ES5 + fetch.
 */
( function () {
	'use strict';
	var cfg = window.dkAiPro;
	if ( ! cfg ) { return; }

	function call( action, nonce, data ) {
		var body = new URLSearchParams();
		body.set( 'action', action );
		body.set( 'nonce', nonce );
		Object.keys( data || {} ).forEach( function ( k ) { body.set( k, data[ k ] ); } );
		return window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) { return r.json(); } );
	}
	function message( res ) { return res && res.data && res.data.message ? res.data.message : 'Error'; }

	var tBtn = document.querySelector( '[data-dkaip-topics]' );
	var tOut = document.querySelector( '[data-dkaip-topic-out]' );
	if ( tBtn ) {
		tBtn.addEventListener( 'click', function () {
			tOut.textContent = cfg.working;
			call( 'docuknow_aipro_topics', cfg.intel ).then( function ( res ) {
				tOut.textContent = '';
				if ( ! res || ! res.success ) { tOut.textContent = message( res ); return; }
				res.data.topics.forEach( function ( t ) {
					var row = document.createElement( 'p' );
					var b = document.createElement( 'strong' );
					b.textContent = t.title;
					row.appendChild( b );
					if ( t.why ) { row.appendChild( document.createTextNode( ' - ' + t.why + ' ' ) ); }
					var btn = document.createElement( 'button' );
					btn.type = 'button'; btn.className = 'button button-small'; btn.textContent = cfg.draft;
					btn.addEventListener( 'click', function () {
						btn.disabled = true;
						call( 'docuknow_aipro_draft', cfg.intel, { title: t.title } ).then( function ( r ) {
							if ( r && r.success ) {
								var a = document.createElement( 'a' );
								a.href = r.data.edit; a.textContent = cfg.open;
								btn.replaceWith( a );
							} else { btn.textContent = message( r ); }
						} );
					} );
					row.appendChild( btn );
					tOut.appendChild( row );
				} );
			} ).catch( function () { tOut.textContent = 'Error'; } );
		} );
	}

	var rBtn = document.querySelector( '[data-dkaip-rel]' );
	var rOut = document.querySelector( '[data-dkaip-rel-out]' );
	function build( docs, i, total ) {
		if ( i >= docs.length ) { rOut.textContent = cfg.progress.replace( '%d', docs.length ).replace( '%d', total ); rBtn.disabled = false; return; }
		rOut.textContent = cfg.progress.replace( '%d', i ).replace( '%d', docs.length );
		call( 'docuknow_aipro_rel_build', cfg.related, { post_id: docs[ i ].id } ).then( function ( res ) {
			if ( ! res || ! res.success ) { rOut.textContent = message( res ); rBtn.disabled = false; return; }
			build( docs, i + 1, total );
		} ).catch( function () { rOut.textContent = 'Error'; rBtn.disabled = false; } );
	}
	if ( rBtn ) {
		rBtn.addEventListener( 'click', function () {
			rBtn.disabled = true;
			rOut.textContent = cfg.working;
			call( 'docuknow_aipro_rel_list', cfg.related ).then( function ( res ) {
				if ( ! res || ! res.success ) { rOut.textContent = message( res ); rBtn.disabled = false; return; }
				if ( ! res.data.docs.length ) { rOut.textContent = cfg.allDone; rBtn.disabled = false; return; }
				build( res.data.docs.slice( 0, 50 ), 0, res.data.docs.length );
			} ).catch( function () { rOut.textContent = 'Error'; rBtn.disabled = false; } );
		} );
	}
}() );
