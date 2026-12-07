/**
 * DocuKnow AI chatbot widget. Answers are inserted as text, never as HTML. Plain ES5 + fetch.
 * An answer can carry a "handoff" (support link and an email form) added by DocuKnow AI Pro.
 */
( function () {
	'use strict';
	var cfg = window.dkAiChat;
	var boxes = document.querySelectorAll( '[data-dkai-chat]' );
	if ( ! cfg || ! boxes.length ) { return; }

	function sid() {
		var id = '';
		try { id = window.sessionStorage.getItem( 'dkaiSid' ) || ''; } catch ( e ) {}
		if ( ! id ) {
			id = Math.random().toString( 36 ).slice( 2, 12 ) + Date.now().toString( 36 );
			try { window.sessionStorage.setItem( 'dkaiSid', id ); } catch ( e ) {}
		}
		return id;
	}

	function bubble( log, cls, text ) {
		var p = document.createElement( 'p' );
		p.className = 'dkai-msg ' + cls;
		p.textContent = text;
		log.appendChild( p );
		log.scrollTop = log.scrollHeight;
		return p;
	}

	function handoff( bot, h, question ) {
		var wrap = document.createElement( 'span' );
		wrap.className = 'dkai-handoff';
		if ( h.message ) {
			wrap.appendChild( document.createElement( 'br' ) );
			wrap.appendChild( document.createTextNode( h.message + ' ' ) );
		}
		if ( h.url ) {
			var a = document.createElement( 'a' );
			a.href = h.url;
			a.textContent = h.label || h.url;
			wrap.appendChild( a );
		}
		if ( h.lead && h.lead.url ) {
			var f = document.createElement( 'form' );
			f.className = 'dkai-lead';
			var em = document.createElement( 'input' );
			em.type = 'email'; em.required = true; em.maxLength = 120; em.placeholder = h.lead.placeholder || '';
			var bt = document.createElement( 'button' );
			bt.type = 'submit'; bt.textContent = h.lead.button || 'Send';
			f.appendChild( em ); f.appendChild( bt );
			f.addEventListener( 'submit', function ( ev ) {
				ev.preventDefault();
				window.fetch( h.lead.url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( { email: em.value, q: question, sid: sid() } ) } )
					.then( function ( r ) { return r.json().then( function ( d ) { return { ok: r.ok, d: d }; } ); } )
					.then( function ( res ) {
						f.textContent = res.ok ? ( h.lead.thanks || 'Thank you.' ) : ( res.d && res.d.message ? res.d.message : cfg.error );
					} )
					.catch( function () { f.textContent = cfg.error; } );
			} );
			wrap.appendChild( f );
		}
		bot.appendChild( wrap );
	}

	Array.prototype.forEach.call( boxes, function ( box ) {
		var log = box.querySelector( '[data-dkai-log]' );
		var form = box.querySelector( '[data-dkai-form]' );
		var input = form.querySelector( 'input' );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var q = input.value.replace( /\s+/g, ' ' ).trim();
			if ( ! q ) { return; }
			input.value = '';
			bubble( log, 'dkai-msg--me', q );
			var wait = bubble( log, 'dkai-msg--bot', cfg.working );
			window.fetch( cfg.url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( { q: q, sid: sid() } ) } )
				.then( function ( r ) { return r.json().then( function ( d ) { return { ok: r.ok, d: d }; } ); } )
				.then( function ( res ) {
					if ( ! res.ok ) { wait.textContent = res.d && res.d.message ? res.d.message : cfg.error; return; }
					wait.textContent = res.d.answer;
					if ( res.d.sources && res.d.sources.length ) {
						var s = document.createElement( 'span' );
						s.className = 'dkai-src';
						s.appendChild( document.createTextNode( cfg.sources + ' ' ) );
						res.d.sources.forEach( function ( src, i ) {
							var a = document.createElement( 'a' );
							a.href = src.url; a.textContent = src.title;
							if ( i ) { s.appendChild( document.createTextNode( ', ' ) ); }
							s.appendChild( a );
						} );
						wait.appendChild( document.createElement( 'br' ) );
						wait.appendChild( s );
					}
					if ( res.d.handoff ) { handoff( wait, res.d.handoff, q ); }
				} )
				.catch( function () { wait.textContent = cfg.error; } );
		} );
	} );
}() );
