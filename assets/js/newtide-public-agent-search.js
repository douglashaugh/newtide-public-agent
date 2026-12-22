/* NewTide Public Agent — agent-powered site search (0.19.0).

   The page arrives with the form, the matching pages and an empty answer
   card. This asks the plugin's /search route for the answer, shows it as it
   streams, then lays out the source cards, the follow-up chips and the
   actions. Only server-rendered HTML is ever inserted as markup. */
( function () {
	'use strict';

	var cfg = window.NPA_SEARCH || {};
	var i18n = cfg.i18n || {};

	function t( key, fallback ) {
		return i18n[ key ] || fallback;
	}

	function el( tag, cls, attrs ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( attrs ) {
			Object.keys( attrs ).forEach( function ( k ) {
				node.setAttribute( k, attrs[ k ] );
			} );
		}
		return node;
	}

	var COPY_ICON = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16 1H6a2 2 0 0 0-2 2v12h2V3h10V1Zm3 4H10a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2Zm0 16H10V7h9v14Z"/></svg>';
	var THUMB_PATH = 'M2 10h4v11H2V10Zm20 1a2 2 0 0 0-2-2h-6.3l1-4.6v-.3a1.5 1.5 0 0 0-.4-1L13.2 2 6.6 8.6A2 2 0 0 0 6 10v9a2 2 0 0 0 2 2h9a2 2 0 0 0 1.8-1.2l3-7.1c.1-.2.2-.5.2-.7v-1Z';
	var THUMB_UP_ICON = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false"><path fill="currentColor" d="' + THUMB_PATH + '"/></svg>';
	var THUMB_DOWN_ICON = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false" style="transform:scale(-1)"><path fill="currentColor" d="' + THUMB_PATH + '"/></svg>';
	var CHAT_ICON = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false"><path fill="currentColor" d="M20 2H4a2 2 0 0 0-2 2v18l4-4h14a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2Zm0 14H5.2L4 17.2V4h16v12Z"/></svg>';

	/* Whether the visitor is on the way to another page. A request cut off by
	   that is not a failure. A link that only opens an app or a download also
	   fires beforeunload, so on its own that counts for ten seconds. */
	var leaving = false;
	window.addEventListener( 'beforeunload', function () {
		leaving = true;
		window.setTimeout( function () {
			leaving = false;
		}, 10000 );
	} );
	window.addEventListener( 'pagehide', function () {
		leaving = true;
	} );
	window.addEventListener( 'pageshow', function () {
		leaving = false;
	} );

	/* A turn id: 16 hex characters, the shape the server accepts. */
	function newTurnId() {
		var bytes = new Uint8Array( 8 );
		var out = '';
		var i;
		if ( window.crypto && window.crypto.getRandomValues ) {
			window.crypto.getRandomValues( bytes );
		} else {
			for ( i = 0; i < 8; i++ ) {
				bytes[ i ] = Math.floor( Math.random() * 256 );
			}
		}
		for ( i = 0; i < 8; i++ ) {
			out += ( '0' + bytes[ i ].toString( 16 ) ).slice( -2 );
		}
		return out;
	}

	function post( url, body, keepalive ) {
		return fetch( url, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: !! keepalive,
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify( body )
		} );
	}

	function ago( seconds ) {
		if ( seconds < 90 ) {
			return t( 'justNow', 'just now' );
		}
		if ( seconds < 5400 ) {
			return t( 'minutesAgo', '%d minutes ago' ).replace( '%d', String( Math.round( seconds / 60 ) ) );
		}
		return t( 'hoursAgo', '%d hours ago' ).replace( '%d', String( Math.round( seconds / 3600 ) ) );
	}

	/* Somebody clicked or submitted on this site in the last two minutes, so a
	   person brought this page up. Crawlers open addresses; they do not click.
	   The chat widget's script, which is on every page, notes it too. */
	var PERSON_KEY = 'npa_person';
	var PERSON_MS = 120000;

	function notePerson( e ) {
		if ( e && e.isTrusted ) {
			try {
				window.sessionStorage.setItem( PERSON_KEY, String( Date.now() ) );
			} catch ( err ) {} // eslint-disable-line no-empty
		}
	}
	document.addEventListener( 'click', notePerson, true );
	document.addEventListener( 'submit', notePerson, true );

	function personArrived() {
		try {
			var at = parseInt( window.sessionStorage.getItem( PERSON_KEY ), 10 );
			return at > 0 && Date.now() - at < PERSON_MS;
		} catch ( err ) {
			return false;
		}
	}

	/* What only a visitor does. Not 'scroll': a script can cause one. */
	var SIGNS = [ 'pointermove', 'pointerdown', 'touchstart', 'wheel', 'keydown' ];

	function Search( root ) {
		this.root = root;
		this.query = root.getAttribute( 'data-query' ) || '';
		this.param = root.getAttribute( 'data-param' ) || 's';
		this.base = root.getAttribute( 'data-base' ) || window.location.pathname;
		this.answer = root.querySelector( '.newtide-search__answer' );
		this.body = root.querySelector( '[data-npa-search-body]' );
		this.statusEl = root.querySelector( '[data-npa-search-status]' );
		this.sourcesEl = root.querySelector( '[data-npa-search-sources]' );
		this.followupsEl = root.querySelector( '[data-npa-search-followups]' );
		this.actionsEl = root.querySelector( '[data-npa-search-actions]' );
		this.data = null;

		if ( this.query && this.body ) {
			// With no sign of a person yet, only a kept or published answer is fetched.
			this.run( false, ! personArrived() );
		}
	}

	/* No kept answer, and nobody seen: ask the agent at the first sign of a
	   person, or when they press the button. */
	Search.prototype.waitForPerson = function ( turnId ) {
		var self = this;
		var gone = false;

		this.clearStatus();
		if ( this.answer ) {
			this.answer.setAttribute( 'aria-busy', 'false' );
		}

		var btn = el( 'button', 'newtide-search__tool', { type: 'button' } );
		btn.textContent = t( 'getAnswer', 'Get the answer' );
		this.body.innerHTML = '';
		this.body.appendChild( btn );

		function go( e ) {
			if ( gone || ( e && ! e.isTrusted ) ) {
				return;
			}
			gone = true;
			SIGNS.forEach( function ( name ) {
				document.removeEventListener( name, go, true );
			} );
			btn.removeEventListener( 'click', go );
			self.run( false, false, turnId );
		}

		SIGNS.forEach( function ( name ) {
			document.addEventListener( name, go, { capture: true, passive: true } );
		} );
		btn.addEventListener( 'click', go );
	};

	Search.prototype.urlFor = function ( q ) {
		var sep = -1 === this.base.indexOf( '?' ) ? '?' : '&';
		return this.base + sep + this.param + '=' + encodeURIComponent( q );
	};

	Search.prototype.setStatus = function ( text ) {
		if ( ! this.statusEl ) {
			return;
		}
		var label = this.statusEl.querySelector( '.newtide-search__status-text' );
		if ( label ) {
			label.textContent = text;
		}
	};

	Search.prototype.clearStatus = function () {
		( this.timers || [] ).forEach( function ( id ) {
			window.clearTimeout( id );
		} );
		this.timers = [];
		if ( this.statusEl ) {
			this.statusEl.hidden = true;
		}
	};

	/* Ask the server. With a cached or published answer this returns JSON at
	   once; otherwise the reply streams and the body fills as it is written. */
	Search.prototype.run = function ( refresh, waiting, sameTurn ) {
		var self = this;
		var turnId = sameTurn || newTurnId();
		var started = Date.now();

		this.data = null;
		this.body.innerHTML = '';
		this.body.classList.remove( 'is-live' );
		if ( this.statusEl ) {
			this.statusEl.hidden = false;
		}
		this.setStatus( t( 'searching', 'Searching…' ) );
		if ( this.answer ) {
			this.answer.setAttribute( 'aria-busy', 'true' );
		}
		[ this.sourcesEl, this.followupsEl, this.actionsEl ].forEach( function ( box ) {
			if ( box ) {
				box.hidden = true;
				box.innerHTML = '';
			}
		} );

		this.timers = [
			window.setTimeout( function () {
				self.setStatus( t( 'waitWorking', 'Reading the site…' ) );
			}, 6000 ),
			window.setTimeout( function () {
				self.setStatus( t( 'waitLong', 'Still working. Questions that need data can take up to a minute.' ) );
			}, 22000 )
		];

		var body = { q: this.query, turn_id: turnId };
		if ( refresh ) {
			body.refresh = true;
		}
		if ( waiting ) {
			body.waiting = true;
		}
		var streaming = ! waiting && !! cfg.stream && !! window.TextDecoder && !! window.ReadableStream;
		if ( streaming ) {
			body.stream = true;
		}

		var controller = ( 'function' === typeof window.AbortController ) ? new window.AbortController() : null;
		var timer = controller ? window.setTimeout( function () {
			controller.abort();
		}, ( streaming ? cfg.streamTimeout : cfg.clientTimeout ) || 120000 ) : 0;

		var failure = { kind: 'network', status: 0 };

		fetch( cfg.restUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify( body ),
			signal: controller ? controller.signal : undefined
		} ).then( function ( r ) {
			failure = { kind: r.ok ? 'parse' : 'http', status: r.status };
			var type = ( r.headers && r.headers.get( 'Content-Type' ) ) || '';
			if ( r.ok && r.body && -1 !== type.indexOf( 'text/event-stream' ) ) {
				failure = { kind: 'network', status: 0 };
				return self.readStream( r );
			}
			return r.text().then( function ( raw ) {
				return { ok: r.ok, data: JSON.parse( raw ) };
			} );
		} ).then( function ( res ) {
			window.clearTimeout( timer );
			if ( res.ok && res.data && res.data.waiting ) {
				self.waitForPerson( turnId );
			} else if ( res.ok && res.data && res.data.reply ) {
				self.render( res.data, turnId );
			} else {
				var msg = ( res.data && res.data.error && res.data.error.message ) || t( 'error', 'The search could not be answered right now.' );
				self.fail( msg, ( res.data && res.data.turn_id ) || turnId );
			}
		} ).catch( function ( err ) {
			window.clearTimeout( timer );
			if ( err && 'AbortError' === err.name ) {
				failure = { kind: 'timeout', status: 0 };
			}
			if ( leaving ) {
				failure = { kind: 'left', status: 0 };
			}
			self.report( turnId, failure.kind, failure.status, Date.now() - started );
			self.fail( t( 'error', 'The search could not be answered right now.' ), turnId );
		} );
	};

	Search.prototype.readStream = function ( response ) {
		var self = this;
		var reader = response.body.getReader();
		var decoder = new window.TextDecoder();
		var buffer = '';
		var outcome = null;

		function handle( block ) {
			var event = 'message';
			var data = [];
			block.split( '\n' ).forEach( function ( line ) {
				if ( 0 === line.indexOf( 'event:' ) ) {
					event = line.slice( 6 ).trim();
				} else if ( 0 === line.indexOf( 'data:' ) ) {
					data.push( line.slice( 5 ).replace( /^ /, '' ) );
				}
			} );
			if ( ! data.length ) {
				return;
			}
			var payload;
			try {
				payload = JSON.parse( data.join( '\n' ) );
			} catch ( e ) {
				return;
			}
			if ( 'html' === event ) {
				self.showLive( payload.html || '' );
			} else if ( 'done' === event ) {
				outcome = { ok: true, data: payload };
			} else if ( 'error' === event ) {
				outcome = { ok: false, data: payload };
			}
		}

		function pump() {
			return reader.read().then( function ( step ) {
				if ( step.value ) {
					buffer += decoder.decode( step.value, { stream: true } );
				}
				if ( step.done ) {
					buffer += decoder.decode() + '\n\n';
				}
				var at = buffer.indexOf( '\n\n' );
				while ( -1 !== at ) {
					handle( buffer.slice( 0, at ) );
					buffer = buffer.slice( at + 2 );
					at = buffer.indexOf( '\n\n' );
				}
				if ( outcome ) {
					return outcome;
				}
				if ( step.done ) {
					throw new Error( 'The reply stopped before it finished.' );
				}
				return pump();
			} );
		}

		return pump();
	};

	/* The reply so far, rendered by the server. Screen readers get the whole
	   answer once, when it is finished. */
	Search.prototype.showLive = function ( html ) {
		this.clearStatus();
		this.body.classList.add( 'is-live' );
		this.body.setAttribute( 'aria-hidden', 'true' );
		this.body.innerHTML = html;
	};

	Search.prototype.drawCharts = function () {
		if ( ! window.NPAChart ) {
			return;
		}
		var blocks = this.body.querySelectorAll( 'pre > code.language-chart' );
		Array.prototype.forEach.call( blocks, function ( code ) {
			window.NPAChart.draw( code.parentNode, { draw: !! cfg.charts } );
		} );
	};

	Search.prototype.render = function ( data, turnId ) {
		var self = this;
		this.data = data;
		this.clearStatus();

		this.body.classList.remove( 'is-live' );
		this.body.removeAttribute( 'aria-hidden' );
		this.body.innerHTML = data.answer_html || data.reply_html || '';
		if ( ! this.body.innerHTML ) {
			var p = el( 'p' );
			p.textContent = data.reply;
			this.body.appendChild( p );
		}
		this.drawCharts();
		if ( this.answer ) {
			this.answer.setAttribute( 'aria-busy', 'false' );
		}

		// Sources.
		var sources = Array.isArray( data.sources ) ? data.sources : [];
		if ( sources.length && this.sourcesEl ) {
			var lead = el( 'h3', 'newtide-search__sub' );
			lead.textContent = t( 'sources', 'Sources' );
			var grid = el( 'div', 'newtide-search__sources' );
			sources.forEach( function ( s ) {
				if ( ! s || ! s.url || ! /^https?:\/\//i.test( s.url ) ) {
					return;
				}
				var card = el( 'a', 'newtide-search__source', { href: s.url } );
				var title = el( 'span', 'newtide-search__source-title' );
				title.textContent = s.title || s.url;
				var where = el( 'span', 'newtide-search__source-url' );
				where.textContent = s.url.replace( /^https?:\/\/(www\.)?/i, '' ).replace( /\/$/, '' );
				card.appendChild( title );
				card.appendChild( where );
				grid.appendChild( card );
			} );
			this.sourcesEl.appendChild( lead );
			this.sourcesEl.appendChild( grid );
			this.sourcesEl.hidden = false;
		}

		// Follow-ups: each runs a new search, so the result has its own address.
		var followups = Array.isArray( data.followups ) ? data.followups : [];
		if ( followups.length && this.followupsEl ) {
			var eyebrow = el( 'h2', 'newtide-search__eyebrow' );
			eyebrow.textContent = t( 'related', 'Related questions' );
			var chips = el( 'div', 'newtide-search__chips' );
			followups.forEach( function ( q ) {
				q = String( q || '' ).trim();
				if ( ! q ) {
					return;
				}
				var chip = el( 'a', 'newtide-search__chip', { href: self.urlFor( q ), rel: 'nofollow' } );
				chip.textContent = q;
				chips.appendChild( chip );
			} );
			this.followupsEl.appendChild( eyebrow );
			this.followupsEl.appendChild( chips );
			this.followupsEl.hidden = false;
		}

		this.renderActions( data, data.turn_id || turnId );
	};

	Search.prototype.renderActions = function ( data, turnId ) {
		var self = this;
		var box = this.actionsEl;
		if ( ! box ) {
			return;
		}

		// Thumbs, through the same endpoint the chat uses.
		if ( cfg.feedback && cfg.feedbackUrl && turnId && 'published' !== data.source ) {
			box.appendChild( this.feedbackRow( turnId ) );
		}

		var tools = el( 'div', 'newtide-search__tools' );

		var copy = el( 'button', 'newtide-search__tool', { type: 'button' } );
		copy.innerHTML = COPY_ICON + '<span></span>';
		copy.lastChild.textContent = t( 'copy', 'Copy answer' );
		copy.addEventListener( 'click', function () {
			self.copy( copy );
		} );
		tools.appendChild( copy );

		/* Hand the exchange to the chat widget, when one is on the page, so
		   the visitor can keep asking without retyping. */
		if ( window.NewTideAgent && 'function' === typeof window.NewTideAgent.resume && window.NewTideAgent.widget() ) {
			var chat = el( 'button', 'newtide-search__tool newtide-search__tool--chat', { type: 'button' } );
			chat.innerHTML = CHAT_ICON + '<span></span>';
			chat.lastChild.textContent = t( 'chat', 'Continue in chat' );
			chat.addEventListener( 'click', function () {
				window.NewTideAgent.resume( data.conversation_id || '', self.query, data.reply || '', data.reply_html || '' );
			} );
			tools.appendChild( chat );
		}

		if ( cfg.canSave && cfg.saveUrl && 'published' !== data.source ) {
			var save = el( 'button', 'newtide-search__tool', { type: 'button' } );
			save.textContent = t( 'save', 'Save as a page' );
			save.addEventListener( 'click', function () {
				self.save( save );
			} );
			tools.appendChild( save );
		}

		box.appendChild( tools );

		// Where the answer came from.
		var note = el( 'p', 'newtide-search__note' );
		if ( 'published' === data.source ) {
			note.textContent = t( 'published', 'A published answer.' ) + ' ';
			if ( data.url ) {
				var view = el( 'a', '', { href: data.url } );
				view.textContent = t( 'viewPage', 'Open the page' );
				note.appendChild( view );
			}
			box.appendChild( note );
		} else if ( data.cached && data.cached_at ) {
			note.textContent = t( 'cached', 'Answered %s.' ).replace( '%s', ago( Math.max( 0, Date.now() / 1000 - data.cached_at ) ) ) + ' ';
			if ( cfg.canSave ) {
				var again = el( 'button', 'newtide-search__link', { type: 'button' } );
				again.textContent = t( 'refresh', 'Ask again' );
				again.addEventListener( 'click', function () {
					self.run( true );
				} );
				note.appendChild( again );
			}
			box.appendChild( note );
		}

		box.hidden = false;
	};

	Search.prototype.feedbackRow = function ( turnId ) {
		var row = el( 'div', 'newtide-public-agent__rate newtide-search__rate', {
			role: 'group',
			'aria-label': t( 'rateLabel', 'Was this helpful?' )
		} );
		var up = el( 'button', 'newtide-public-agent__rate-btn', {
			type: 'button',
			'aria-label': t( 'rateUp', 'Helpful' ),
			title: t( 'rateUp', 'Helpful' ),
			'aria-pressed': 'false'
		} );
		up.innerHTML = THUMB_UP_ICON;
		var down = el( 'button', 'newtide-public-agent__rate-btn', {
			type: 'button',
			'aria-label': t( 'rateDown', 'Not helpful' ),
			title: t( 'rateDown', 'Not helpful' ),
			'aria-pressed': 'false'
		} );
		down.innerHTML = THUMB_DOWN_ICON;
		var note = el( 'span', 'newtide-public-agent__rate-note', { 'aria-live': 'polite' } );
		var form = null;

		function rate( rating, comment ) {
			try {
				post( cfg.feedbackUrl, { turn_id: turnId, rating: rating, comment: comment || '' }, true ).catch( function () {} );
			} catch ( e ) {
				/* Nothing more to do. */
			}
		}

		function thanks() {
			if ( form ) {
				row.removeChild( form );
				form = null;
			}
			note.textContent = t( 'rateThanks', 'Thanks for the feedback.' );
		}

		function askWhy() {
			if ( form ) {
				return;
			}
			note.textContent = '';
			form = el( 'form', 'newtide-public-agent__rate-form' );
			var input = el( 'input', 'newtide-public-agent__rate-input', {
				type: 'text',
				maxlength: '190',
				placeholder: t( 'rateWhy', 'What was wrong? (optional)' ),
				'aria-label': t( 'rateWhy', 'What was wrong? (optional)' )
			} );
			var send = el( 'button', 'newtide-public-agent__rate-send', { type: 'submit' } );
			send.textContent = t( 'rateSend', 'Send' );
			form.appendChild( input );
			form.appendChild( send );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				var words = input.value.trim();
				if ( words ) {
					rate( 'down', words );
				}
				thanks();
			} );
			row.appendChild( form );
			input.focus();
		}

		function choose( rating ) {
			var isUp = 'up' === rating;
			up.classList.toggle( 'is-chosen', isUp );
			down.classList.toggle( 'is-chosen', ! isUp );
			up.setAttribute( 'aria-pressed', isUp ? 'true' : 'false' );
			down.setAttribute( 'aria-pressed', isUp ? 'false' : 'true' );
			rate( rating, '' );
			if ( isUp ) {
				thanks();
			} else {
				askWhy();
			}
		}

		up.addEventListener( 'click', function () { choose( 'up' ); } );
		down.addEventListener( 'click', function () { choose( 'down' ); } );

		var label = el( 'span', 'newtide-search__rate-label' );
		label.textContent = t( 'rateLabel', 'Was this helpful?' );
		row.appendChild( label );
		row.appendChild( up );
		row.appendChild( down );
		row.appendChild( note );
		return row;
	};

	/* The answer as text and as the markup on screen. */
	Search.prototype.copy = function ( btn ) {
		var self = this;
		var text = ( this.data && this.data.reply ) || this.body.textContent || '';
		var html = '<div>' + this.body.innerHTML + '</div>';
		var done = function ( ok ) {
			var was = btn.lastChild.textContent;
			btn.lastChild.textContent = ok ? t( 'copied', 'Copied' ) : t( 'copyFailed', 'Could not copy.' );
			window.setTimeout( function () {
				btn.lastChild.textContent = was;
			}, 2000 );
		};

		if ( window.isSecureContext && navigator.clipboard && navigator.clipboard.write && window.ClipboardItem ) {
			navigator.clipboard.write( [
				new window.ClipboardItem( {
					'text/html': new Blob( [ html ], { type: 'text/html' } ),
					'text/plain': new Blob( [ text ], { type: 'text/plain' } )
				} )
			] ).then( function () { done( true ); }, function () { done( false ); } );
			return;
		}

		var ok = false;
		try {
			var range = document.createRange();
			range.selectNodeContents( self.body );
			var sel = window.getSelection();
			sel.removeAllRanges();
			sel.addRange( range );
			ok = document.execCommand( 'copy' );
			sel.removeAllRanges();
		} catch ( e ) {
			ok = false;
		}
		done( ok );
	};

	/* Save the answer as a draft page (administrators). */
	Search.prototype.save = function ( btn ) {
		var self = this;
		var was = btn.textContent;
		btn.disabled = true;
		btn.textContent = t( 'saving', 'Saving…' );

		post( cfg.saveUrl, {
			q: this.query,
			reply: ( this.data && this.data.reply ) || '',
			sources: ( this.data && this.data.sources ) || [],
			followups: ( this.data && this.data.followups ) || []
		} ).then( function ( r ) {
			return r.json().then( function ( data ) {
				return { ok: r.ok, data: data };
			} );
		} ).then( function ( res ) {
			if ( res.ok && res.data && res.data.id ) {
				var note = el( 'span', 'newtide-search__note' );
				note.textContent = t( 'saved', 'Saved as a draft.' ) + ' ';
				if ( res.data.edit_url ) {
					var link = el( 'a', '', { href: res.data.edit_url } );
					link.textContent = t( 'saveEdit', 'Edit it' );
					note.appendChild( link );
				}
				btn.parentNode.replaceChild( note, btn );
				return;
			}
			btn.disabled = false;
			btn.textContent = t( 'saveFailed', 'Could not save the answer.' );
			window.setTimeout( function () {
				btn.textContent = was;
			}, 2500 );
		} ).catch( function () {
			btn.disabled = false;
			btn.textContent = t( 'saveFailed', 'Could not save the answer.' );
			self.setStatus( '' );
		} );
	};

	Search.prototype.fail = function ( msg, turnId ) {
		this.clearStatus();
		this.body.classList.remove( 'is-live' );
		this.body.removeAttribute( 'aria-hidden' );
		if ( this.answer ) {
			this.answer.setAttribute( 'aria-busy', 'false' );
		}
		var p = el( 'p', 'newtide-search__error' );
		p.textContent = msg;
		if ( cfg.diagnostics && turnId ) {
			var ref = el( 'span', 'newtide-search__ref' );
			ref.textContent = t( 'reference', 'Reference: %s' ).replace( '%s', String( turnId ).slice( 0, 8 ) );
			p.appendChild( document.createElement( 'br' ) );
			p.appendChild( ref );
		}
		// What arrived before the failure stays; the error follows it.
		this.body.appendChild( p );
	};

	Search.prototype.report = function ( turnId, kind, status, elapsed ) {
		if ( ! cfg.diagnostics || ! cfg.reportUrl ) {
			return;
		}
		try {
			post( cfg.reportUrl, { turn_id: turnId, kind: kind, status: status, elapsed_ms: elapsed }, true ).catch( function () {} );
		} catch ( e ) {
			/* Nothing more to do. */
		}
	};

	function init() {
		var roots = document.querySelectorAll( '[data-npa-search]' );
		Array.prototype.forEach.call( roots, function ( r ) {
			if ( ! r.getAttribute( 'data-npa-ready' ) ) {
				r.setAttribute( 'data-npa-ready', '1' );
				new Search( r ); // eslint-disable-line no-new
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
