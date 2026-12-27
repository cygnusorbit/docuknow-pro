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

	// The conversation stays in this tab only (sessionStorage), so it follows the visitor
	// from page to page and is gone when the tab is closed. Nothing extra goes to the server.
	var KEEP = 20;
	var storeKey = 'dkaiChat:' + cfg.url + ':' + ( cfg.who || '0' );

	function history() {
		try {
			var list = JSON.parse( window.sessionStorage.getItem( storeKey ) || '[]' );
			return Array.isArray( list ) ? list : [];
		} catch ( e ) { return []; }
	}

	function keep( list ) {
		try { window.sessionStorage.setItem( storeKey, JSON.stringify( list.slice( -KEEP ) ) ); } catch ( e ) {}
	}

	function bubble( log, cls, text ) {
		var p = document.createElement( 'p' );
		p.className = 'dkai-msg ' + cls;
		p.textContent = text;
		log.appendChild( p );
		log.scrollTop = log.scrollHeight;
		return p;
	}

	function handoff( bot, h, question, turnId ) {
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
						if ( res.ok ) { leadSent( turnId, f.textContent ); }
					} )
					.catch( function () { f.textContent = cfg.error; } );
			} );
			wrap.appendChild( f );
		}
		bot.appendChild( wrap );
	}

	// After the email is sent, the stored turn shows the thank-you line instead of the form.
	function leadSent( turnId, thanks ) {
		keep( history().map( function ( turn ) {
			if ( turn && turn.id === turnId && turn.d && turn.d.handoff ) {
				turn.d.handoff.lead = null;
				turn.d.handoff.message = thanks;
			}
			return turn;
		} ) );
	}

	function answer( node, data, question, turnId ) {
		node.textContent = data.answer;
		if ( data.sources && data.sources.length ) {
			var s = document.createElement( 'span' );
			s.className = 'dkai-src';
			s.appendChild( document.createTextNode( cfg.sources + ' ' ) );
			data.sources.forEach( function ( src, i ) {
				var a = document.createElement( 'a' );
				a.href = src.url; a.textContent = src.title;
				if ( i ) { s.appendChild( document.createTextNode( ', ' ) ); }
				s.appendChild( a );
			} );
			node.appendChild( document.createElement( 'br' ) );
			node.appendChild( s );
		}
		if ( data.handoff ) { handoff( node, data.handoff, question, turnId ); }
	}

	Array.prototype.forEach.call( boxes, function ( box ) {
		var log = box.querySelector( '[data-dkai-log]' );
		var form = box.querySelector( '[data-dkai-form]' );
		var input = form.querySelector( 'input' );
		history().forEach( function ( turn ) {
			if ( ! turn || ! turn.q || ! turn.d ) { return; }
			bubble( log, 'dkai-msg--me', turn.q );
			answer( bubble( log, 'dkai-msg--bot', '' ), turn.d, turn.q, turn.id );
			log.scrollTop = log.scrollHeight;
		} );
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
					var turnId = Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 7 );
					keep( history().concat( { id: turnId, q: q, d: res.d } ) );
					answer( wait, res.d, q, turnId );
				} )
				.catch( function () { wait.textContent = cfg.error; } );
		} );
	} );
}() );
