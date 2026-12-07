/**
 * DocuKnow AI writer meta box. Works in the block editor and the classic editor. Plain ES5.
 */
( function () {
	'use strict';
	var box = document.querySelector( '.dkai-writer' );
	if ( ! box || ! window.dkAiWriter ) { return; }
	var cfg = window.dkAiWriter;
	var task = box.querySelector( '[data-dkai-task]' );
	var run = box.querySelector( '[data-dkai-run]' );
	var status = box.querySelector( '[data-dkai-status]' );
	var out = box.querySelector( '[data-dkai-out]' );
	var after = box.querySelector( '[data-dkai-after]' );

	function postId() {
		var el = document.getElementById( 'post_ID' );
		if ( el ) { return el.value; }
		try { return String( window.wp.data.select( 'core/editor' ).getCurrentPostId() ); } catch ( e ) { return '0'; }
	}
	function content() {
		try {
			var html = window.wp.data.select( 'core/editor' ).getEditedPostContent();
			if ( html ) { return html; }
		} catch ( e ) {}
		var ta = document.getElementById( 'content' );
		return ta ? ta.value : '';
	}
	function say( text ) { status.textContent = text; }

	run.addEventListener( 'click', function () {
		var text = content();
		if ( ! text || ! text.replace( /<[^>]*>|\s/g, '' ) ) { say( cfg.empty ); return; }
		run.disabled = true;
		say( cfg.working );
		var body = new URLSearchParams();
		body.set( 'action', 'docuknow_ai_write' );
		body.set( 'nonce', cfg.nonce );
		body.set( 'post_id', postId() );
		body.set( 'task', task.value );
		body.set( 'text', text );
		window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				run.disabled = false;
				if ( res && res.success ) {
					say( '' );
					out.value = res.data.text;
					out.hidden = false;
					after.hidden = false;
				} else {
					say( res && res.data && res.data.message ? res.data.message : 'Error' );
				}
			} )
			.catch( function () { run.disabled = false; say( 'Error' ); } );
	} );

	box.querySelector( '[data-dkai-copy]' ).addEventListener( 'click', function () {
		out.select();
		try { document.execCommand( 'copy' ); say( cfg.copied ); } catch ( e ) {}
	} );

	box.querySelector( '[data-dkai-insert]' ).addEventListener( 'click', function () {
		var text = out.value;
		try {
			var block = window.wp.blocks.createBlock( 'core/paragraph', { content: text.replace( /\n/g, '<br>' ) } );
			window.wp.data.dispatch( 'core/block-editor' ).insertBlocks( block );
			return;
		} catch ( e ) {}
		var ta = document.getElementById( 'content' );
		if ( ta ) { ta.value += '\n\n' + text; }
	} );
}() );
