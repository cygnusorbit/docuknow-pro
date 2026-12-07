/**
 * Popup: connection settings, start/stop, review steps, send as a draft. Page text is inserted as text only.
 */
( function () {
	'use strict';
	var $ = function ( id ) { return document.getElementById( id ); };
	var msg = $( 'msg' );

	function say( text, href ) {
		msg.textContent = '';
		if ( href ) {
			var a = document.createElement( 'a' );
			a.href = href; a.target = '_blank'; a.rel = 'noopener'; a.textContent = text;
			msg.appendChild( a );
		} else {
			msg.textContent = text;
		}
	}
	function base() { return $( 'url' ).value.trim().replace( /\/+$/, '' ); }
	function auth() { return 'Basic ' + btoa( unescape( encodeURIComponent( $( 'user' ).value.trim() + ':' + $( 'pass' ).value.replace( /\s+/g, '' ) ) ) ); }

	function render( st ) {
		$( 'start' ).hidden = !! st.recording;
		$( 'stop' ).hidden = ! st.recording;
		$( 'send' ).hidden = st.recording || ! st.steps.length;
		$( 'clear' ).hidden = st.recording || ! st.steps.length;
		var ol = $( 'steps' );
		ol.textContent = '';
		st.steps.forEach( function ( s, i ) {
			var li = document.createElement( 'li' );
			var ta = document.createElement( 'textarea' );
			ta.rows = 1; ta.maxLength = 300; ta.value = s.text;
			ta.addEventListener( 'change', function () {
				st.steps[ i ].text = ta.value;
				chrome.storage.local.set( { steps: st.steps } );
			} );
			var del = document.createElement( 'button' );
			del.type = 'button'; del.className = 'del'; del.textContent = 'Delete step';
			del.addEventListener( 'click', function () {
				st.steps.splice( i, 1 );
				chrome.storage.local.set( { steps: st.steps } ).then( function () { render( st ); } );
			} );
			var img = document.createElement( 'img' );
			img.src = s.image; img.alt = '';
			li.appendChild( ta ); li.appendChild( img ); li.appendChild( del );
			ol.appendChild( li );
		} );
	}

	function load() {
		return chrome.storage.local.get( { recording: false, steps: [], url: '', user: '', pass: '', title: '' } ).then( function ( st ) {
			$( 'url' ).value = st.url; $( 'user' ).value = st.user; $( 'pass' ).value = st.pass; $( 'title' ).value = st.title;
			$( 'conn' ).open = ! st.url;
			render( st );
		} );
	}

	$( 'save' ).addEventListener( 'click', function () {
		chrome.storage.local.set( { url: base(), user: $( 'user' ).value.trim(), pass: $( 'pass' ).value } ).then( function () { say( 'Saved.' ); } );
	} );
	$( 'test' ).addEventListener( 'click', function () {
		say( 'Testing...' );
		fetch( base() + '/ping', { headers: { Authorization: auth() } } ).then( function ( r ) { return r.json().then( function ( d ) { return { ok: r.ok, d: d }; } ); } ).then( function ( res ) {
			say( res.ok ? 'Connected to ' + res.d.site + ' as ' + res.d.user + '.' : ( res.d && res.d.message ? res.d.message : 'Could not connect.' ) );
		} ).catch( function () { say( 'Could not reach the site. Check the address.' ); } );
	} );
	$( 'start' ).addEventListener( 'click', function () {
		chrome.storage.local.set( { recording: true, steps: [], title: $( 'title' ).value } ).then( function () { say( 'Recording. Click through your task, then press Stop.' ); return load(); } );
	} );
	$( 'stop' ).addEventListener( 'click', function () {
		chrome.storage.local.set( { recording: false } ).then( function () { say( '' ); return load(); } );
	} );
	$( 'clear' ).addEventListener( 'click', function () {
		chrome.storage.local.set( { steps: [] } ).then( load );
	} );
	$( 'title' ).addEventListener( 'change', function () { chrome.storage.local.set( { title: $( 'title' ).value } ); } );
	$( 'send' ).addEventListener( 'click', function () {
		var title = $( 'title' ).value.trim();
		if ( ! title ) { say( 'Please type a title.' ); return; }
		say( 'Sending...' );
		chrome.storage.local.get( { steps: [] } ).then( function ( st ) {
			return fetch( base() + '/guides', {
				method: 'POST',
				headers: { Authorization: auth(), 'Content-Type': 'application/json' },
				body: JSON.stringify( { title: title, steps: st.steps } )
			} );
		} ).then( function ( r ) { return r.json().then( function ( d ) { return { ok: r.ok, d: d }; } ); } ).then( function ( res ) {
			if ( res.ok ) {
				chrome.storage.local.set( { steps: [] } ).then( load );
				say( 'Draft created. Open it.', res.d.edit );
			} else {
				say( res.d && res.d.message ? res.d.message : 'Could not send.' );
			}
		} ).catch( function () { say( 'Could not reach the site.' ); } );
	} );

	load();
}() );
