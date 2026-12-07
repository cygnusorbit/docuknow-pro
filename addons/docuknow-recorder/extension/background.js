/**
 * Service worker: keeps the recording state, captures a screenshot per click and draws a marker on it.
 */
'use strict';

var queue = Promise.resolve();

function toDataUrl( blob ) {
	return blob.arrayBuffer().then( function ( buf ) {
		var bytes = new Uint8Array( buf );
		var bin = '';
		for ( var i = 0; i < bytes.length; i += 8192 ) {
			bin += String.fromCharCode.apply( null, bytes.subarray( i, i + 8192 ) );
		}
		return 'data:' + blob.type + ';base64,' + btoa( bin );
	} );
}

function mark( shotUrl, m ) {
	return fetch( shotUrl ).then( function ( r ) { return r.blob(); } ).then( createImageBitmap ).then( function ( bmp ) {
		var scale = Math.min( 1, 1400 / bmp.width );
		var w = Math.round( bmp.width * scale );
		var h = Math.round( bmp.height * scale );
		var c = new OffscreenCanvas( w, h );
		var g = c.getContext( '2d' );
		g.drawImage( bmp, 0, 0, w, h );
		var x = ( m.x / m.vw ) * w;
		var y = ( m.y / m.vh ) * h;
		var r = Math.max( 14, w / 70 );
		g.lineWidth = Math.max( 3, w / 400 );
		g.strokeStyle = '#e11d48';
		g.fillStyle = 'rgba(225,29,72,.18)';
		g.beginPath();
		g.arc( x, y, r, 0, Math.PI * 2 );
		g.fill();
		g.stroke();
		return c.convertToBlob( { type: 'image/jpeg', quality: 0.8 } );
	} ).then( toDataUrl );
}

function describe( m ) {
	var what = m.label ? '"' + m.label + '"' : 'here';
	if ( m.tag === 'input' || m.tag === 'textarea' || m.tag === 'select' ) { return 'Click the ' + ( m.label ? m.label + ' ' : '' ) + 'field'; }
	if ( m.tag === 'a' ) { return 'Click the link ' + what; }
	if ( m.tag === 'button' ) { return 'Click the button ' + what; }
	return 'Click ' + what;
}

function badge( n, on ) {
	chrome.action.setBadgeBackgroundColor( { color: '#e11d48' } );
	chrome.action.setBadgeText( { text: on ? ( n ? String( n ) : 'REC' ) : '' } );
}

chrome.runtime.onMessage.addListener( function ( msg, sender ) {
	if ( ! msg || msg.type !== 'click' || ! sender.tab ) { return; }
	queue = queue.then( function () {
		return chrome.storage.local.get( { recording: false, steps: [] } ).then( function ( st ) {
			if ( ! st.recording || st.steps.length >= 30 ) { return null; }
			return chrome.tabs.captureVisibleTab( sender.tab.windowId, { format: 'png' } ).then( function ( shot ) {
				return mark( shot, msg );
			} ).then( function ( image ) {
				st.steps.push( { text: describe( msg ), image: image } );
				return chrome.storage.local.set( { steps: st.steps } ).then( function () { badge( st.steps.length, true ); } );
			} );
		} );
	} ).catch( function () { /* a page that cannot be captured is skipped */ } );
} );

chrome.storage.onChanged.addListener( function ( changes ) {
	if ( changes.recording || changes.steps ) {
		chrome.storage.local.get( { recording: false, steps: [] } ).then( function ( st ) { badge( st.steps.length, st.recording ); } );
	}
} );
