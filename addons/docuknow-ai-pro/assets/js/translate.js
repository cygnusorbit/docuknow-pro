/**
 * DocuKnow AI Pro translation box in the doc editor. Plain ES5 + fetch.
 */
( function () {
	'use strict';
	var box = document.querySelector( '.dkaip-translate' );
	if ( ! box || ! window.dkAiTrans ) { return; }
	var cfg = window.dkAiTrans;
	var go = box.querySelector( '[data-dkaip-go]' );
	var status = box.querySelector( '[data-dkaip-status]' );
	var lang = box.querySelector( '[data-dkaip-lang]' );
	function postId() {
		var el = document.getElementById( 'post_ID' );
		if ( el ) { return el.value; }
		try { return String( window.wp.data.select( 'core/editor' ).getCurrentPostId() ); } catch ( e ) { return '0'; }
	}
	go.addEventListener( 'click', function () {
		go.disabled = true;
		status.textContent = cfg.working;
		var body = new URLSearchParams();
		body.set( 'action', 'docuknow_aipro_translate' );
		body.set( 'nonce', cfg.nonce );
		body.set( 'post_id', postId() );
		body.set( 'lang', lang.value );
		window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				go.disabled = false;
				if ( res && res.success ) {
					status.textContent = '';
					var a = document.createElement( 'a' );
					a.href = res.data.edit; a.textContent = cfg.open;
					status.appendChild( a );
				} else {
					status.textContent = res && res.data && res.data.message ? res.data.message : 'Error';
				}
			} )
			.catch( function () { go.disabled = false; status.textContent = 'Error'; } );
	} );
}() );
