/**
 * Integrations screen: one section at a time, chosen by tab and kept in the URL hash.
 * Without JavaScript the tabs stay hidden and every section shows. Plain ES5.
 */
( function () {
	'use strict';

	var nav = document.querySelector( '[data-dkp-tabs]' );
	if ( ! nav ) {
		return;
	}
	var tabs = nav.querySelectorAll( '[data-dkp-tab]' );
	var panels = {};
	var keys = [];

	Array.prototype.forEach.call( tabs, function ( tab ) {
		var key = tab.getAttribute( 'data-dkp-tab' );
		var panel = document.getElementById( key );
		if ( ! panel ) {
			tab.hidden = true;
			return;
		}
		// Without the id the browser does not scroll past the tabs to the section.
		panel.removeAttribute( 'id' );
		panel.setAttribute( 'role', 'tabpanel' );
		panels[ key ] = panel;
		keys.push( key );
		tab.addEventListener( 'click', function () {
			window.history.replaceState( null, '', '#' + key );
			show( key );
		} );
	} );

	function show( key ) {
		if ( ! panels[ key ] ) {
			key = keys[ 0 ];
		}
		keys.forEach( function ( k ) {
			panels[ k ].hidden = k !== key;
		} );
		Array.prototype.forEach.call( tabs, function ( tab ) {
			var on = tab.getAttribute( 'data-dkp-tab' ) === key;
			tab.classList.toggle( 'is-active', on );
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
		} );
	}

	function fromHash() {
		show( window.location.hash.replace( '#', '' ) );
	}

	nav.hidden = false;
	window.addEventListener( 'hashchange', fromHash );
	fromHash();
}() );
