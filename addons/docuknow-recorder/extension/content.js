/**
 * Watches clicks in the top page and tells the background worker where and on what. It never reads input values.
 */
( function () {
	'use strict';
	if ( window.top !== window ) { return; }

	function label( el ) {
		var node = el.closest ? el.closest( 'a,button,input,select,textarea,summary,[role="button"],[role="link"],[role="tab"],[role="menuitem"],label' ) : null;
		node = node || el;
		var text = node.getAttribute( 'aria-label' ) || node.getAttribute( 'title' ) || node.getAttribute( 'alt' ) || '';
		var tag = node.tagName ? node.tagName.toLowerCase() : '';
		if ( ! text && tag !== 'input' && tag !== 'textarea' && tag !== 'select' ) { text = node.innerText || node.textContent || ''; }
		if ( ! text && node.getAttribute ) { text = node.getAttribute( 'placeholder' ) || node.getAttribute( 'name' ) || ''; }
		text = String( text ).replace( /\s+/g, ' ' ).trim().slice( 0, 60 );
		return { text: text, tag: tag };
	}

	document.addEventListener( 'click', function ( e ) {
		var t = e.target;
		if ( ! t || ! t.tagName ) { return; }
		if ( t.tagName === 'INPUT' && String( t.type ).toLowerCase() === 'password' ) { return; }
		var l = label( t );
		try {
			chrome.runtime.sendMessage( {
				type: 'click',
				x: e.clientX, y: e.clientY,
				vw: window.innerWidth, vh: window.innerHeight,
				label: l.text, tag: l.tag,
				page: document.title.slice( 0, 80 )
			} );
		} catch ( err ) { /* the extension was reloaded */ }
	}, true );
}() );
