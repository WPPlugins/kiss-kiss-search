/**
 * Kiss Kiss Search: the sparkle button opens a full-screen chat; each message comes back as the site's own
 * products or posts. No build step, no dependencies.
 */
( function () {
	'use strict';

	var config = window.kissKissSearch;
	if ( ! config ) {
		return;
	}
	var t = config.i18n;
	var dialog = null;
	var log = null;
	var input = null;
	var sendButton = null;
	var opener = null;
	var history = [];
	var busy = false;

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined && text !== null ) {
			node.textContent = text;
		}
		return node;
	}

	function build() {
		// `kk` and the scheme's palette class take the Kiss Kiss tokens (tokens.css), as the bar's form does.
		dialog = el( 'div', 'kk kks-chat kks-scheme-' + ( config.scheme || 'light' ) + ( config.palette || 'kk' ).slice( 2 ) );
		dialog.setAttribute( 'role', 'dialog' );
		dialog.setAttribute( 'aria-modal', 'true' );
		dialog.setAttribute( 'aria-label', t.title );
		dialog.hidden = true;

		var head = el( 'div', 'kks-chat__head' );
		head.appendChild( el( 'h2', 'kks-chat__title', t.title ) );
		var close = el( 'button', 'kks-chat__close', '×' );
		close.type = 'button';
		close.setAttribute( 'aria-label', t.close );
		close.addEventListener( 'click', hide );
		head.appendChild( close );

		log = el( 'div', 'kks-chat__log' );
		log.setAttribute( 'aria-live', 'polite' );
		log.appendChild( el( 'p', 'kks-msg kks-msg--bot', t.hello ) );
		if ( config.notice ) {
			log.appendChild( el( 'p', 'kks-chat__notice', config.notice ) );
		}

		var form = el( 'form', 'kks-chat__form' );
		input = el( 'textarea', 'kks-chat__input' );
		input.rows = 1;
		input.maxLength = 500;
		input.placeholder = t.placeholder;
		input.setAttribute( 'aria-label', t.placeholder );
		input.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' && ! event.shiftKey ) {
				event.preventDefault();
				form.requestSubmit ? form.requestSubmit() : send();
			}
		} );
		sendButton = el( 'button', 'kks-chat__send' );
		sendButton.type = 'submit';
		sendButton.setAttribute( 'aria-label', t.send );
		sendButton.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M3 20l18-8L3 4v6l12 2-12 2z" fill="currentColor"/></svg>';
		form.appendChild( input );
		form.appendChild( sendButton );
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			send();
		} );

		var panel = el( 'div', 'kks-chat__panel' );
		panel.appendChild( head );
		panel.appendChild( log );
		panel.appendChild( form );
		dialog.appendChild( panel );
		dialog.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' ) {
				hide();
			}
		} );
		document.body.appendChild( dialog );
	}

	function show( from, seed ) {
		if ( ! dialog ) {
			build();
		}
		opener = from;
		dialog.hidden = false;
		document.documentElement.classList.add( 'kks-open' );
		if ( seed ) {
			input.value = seed;
		}
		input.focus();
	}

	function hide() {
		dialog.hidden = true;
		document.documentElement.classList.remove( 'kks-open' );
		if ( opener ) {
			opener.focus();
		}
	}

	function scrollDown() {
		log.scrollTop = log.scrollHeight;
	}

	function product( card ) {
		var a = el( 'a', 'kks-card kks-card--product' );
		a.href = card.url;
		if ( card.image ) {
			var img = el( 'img', 'kks-card__img' );
			img.src = card.image;
			img.alt = '';
			img.loading = 'lazy';
			a.appendChild( img );
		}
		var body = el( 'span', 'kks-card__body' );
		body.appendChild( el( 'span', 'kks-card__title', card.title ) );
		if ( card.price ) {
			var price = el( 'span', 'kks-card__price' );
			if ( card.regular_price ) {
				price.appendChild( el( 'del', 'kks-card__regular', card.regular_price ) );
				price.appendChild( document.createTextNode( ' ' ) );
			}
			price.appendChild( el( 'ins', '', card.price ) );
			body.appendChild( price );
		}
		a.appendChild( body );
		return a;
	}

	function article( card ) {
		var a = el( 'a', 'kks-card kks-card--article' );
		a.href = card.url;
		var body = el( 'span', 'kks-card__body' );
		body.appendChild( el( 'span', 'kks-card__title', card.title ) );
		if ( card.date ) {
			body.appendChild( el( 'span', 'kks-card__meta', card.date ) );
		}
		if ( card.excerpt ) {
			body.appendChild( el( 'span', 'kks-card__excerpt', card.excerpt ) );
		}
		a.appendChild( body );
		if ( card.image ) {
			var img = el( 'img', 'kks-card__thumb' );
			img.src = card.image;
			img.alt = '';
			img.loading = 'lazy';
			a.appendChild( img );
		}
		return a;
	}

	function answer( data ) {
		var wrap = el( 'div', 'kks-msg kks-msg--bot' );
		wrap.appendChild( el( 'p', 'kks-msg__text', data.reply ) );
		if ( data.results && data.results.length ) {
			var products = data.results.every( function ( card ) {
				return card.type === 'product';
			} );
			var list = el( 'div', products ? 'kks-results kks-results--grid' : 'kks-results kks-results--list' );
			data.results.forEach( function ( card ) {
				list.appendChild( card.type === 'product' ? product( card ) : article( card ) );
			} );
			wrap.appendChild( list );
		}
		log.appendChild( wrap );
		scrollDown();
	}

	function send() {
		var message = input.value.trim();
		if ( ! message || busy ) {
			return;
		}
		busy = true;
		sendButton.disabled = true;
		log.appendChild( el( 'p', 'kks-msg kks-msg--user', message ) );
		var waiting = el( 'p', 'kks-msg kks-msg--bot kks-msg--wait', t.thinking );
		log.appendChild( waiting );
		input.value = '';
		scrollDown();

		fetch( config.endpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { message: message, history: history.slice( -6 ) } ),
		} )
			.then( function ( response ) {
				return response.json().then( function ( data ) {
					if ( ! response.ok ) {
						throw new Error( ( data && data.message ) || t.error );
					}
					return data;
				} );
			} )
			.then( function ( data ) {
				waiting.remove();
				answer( data );
				history.push( { role: 'user', text: message } );
				history.push( { role: 'assistant', text: data.reply } );
			} )
			.catch( function ( error ) {
				waiting.remove();
				log.appendChild( el( 'p', 'kks-msg kks-msg--bot kks-msg--error', error.message || t.error ) );
				scrollDown();
			} )
			.then( function () {
				busy = false;
				sendButton.disabled = false;
				input.focus();
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.kks-spark' ) : null;
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		var form = button.closest( 'form' );
		var field = form ? form.querySelector( '.kks-input' ) : null;
		show( button, field ? field.value.trim() : '' );
	} );
}() );
