/* [trp_join]: birthday check, path cards and "Email me this plan".
   The plan itself is worked out on the server (trp_join_plan). */
( function () {
	var root = document.getElementById( 'trp-join' );
	var cfg = window.trpJoin;
	if ( ! root || ! cfg ) {
		return;
	}
	var check = root.querySelector( '[data-tj-check]' );
	var cards = root.querySelectorAll( '.tj-path' );
	var details = root.querySelectorAll( '[data-tj-path]' );
	var shows = root.querySelectorAll( '[data-tj-show]' );
	var emailForm = root.querySelector( '[data-tj-email]' );
	var chosen = ''; // A path card the family clicked.
	var plan = null;
	var asked = 0;

	function fields() {
		var out = {};
		[ 'dob', 'grade', 'aol', 'gender' ].forEach( function ( k ) {
			out[ k ] = check.elements[ k ].value;
		} );
		out.path = chosen;
		return out;
	}

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} );
	}

	function showPath( key ) {
		cards.forEach( function ( c ) {
			var on = c.getAttribute( 'data-path' ) === key;
			c.classList.toggle( 'is-on', on );
			c.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		} );
		details.forEach( function ( d ) {
			d.hidden = d.getAttribute( 'data-tj-path' ) !== key;
		} );
	}

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text ) {
			n.textContent = text;
		}
		return n;
	}

	function render() {
		var kind = plan ? plan.kind : 'none';
		shows.forEach( function ( s ) {
			s.hidden = s.getAttribute( 'data-tj-show' ) !== kind;
		} );
		if ( plan && 'plan' === plan.kind ) {
			root.querySelector( '[data-tj-tag]' ).textContent = plan.tag;
			root.querySelector( '[data-tj-head]' ).textContent = plan.head;
			var list = root.querySelector( '[data-tj-steps]' );
			list.textContent = '';
			plan.steps.forEach( function ( step ) {
				var li = el( 'li' );
				li.appendChild( el( 'div', 'tj-step-dot' ) );
				var box = el( 'div', 'tj-step' );
				box.appendChild( el( 'div', 'tj-step-when', step.when ) );
				box.appendChild( el( 'div', 'tj-step-title', step.title ) );
				if ( step.sub ) {
					box.appendChild( el( 'div', 'tj-step-sub', step.sub ) );
				}
				li.appendChild( box );
				list.appendChild( li );
			} );
		}
		showPath( chosen || ( plan && plan.path ) || 'cross' );
	}

	function update() {
		var f = fields();
		if ( ! f.dob || ! f.grade || ! f.gender ) {
			plan = null;
			render();
			return;
		}
		var mine = ++asked;
		post( 'trp_join_plan', f ).then( function ( res ) {
			if ( mine !== asked ) {
				return; // A newer answer is on its way.
			}
			plan = res && res.success ? res.data.plan : null;
			resetEmail();
			render();
		} ).catch( function () {} );
	}

	check.addEventListener( 'change', update );
	check.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
	} );
	cards.forEach( function ( c ) {
		c.addEventListener( 'click', function () {
			chosen = c.getAttribute( 'data-path' );
			showPath( chosen );
			update();
		} );
	} );

	function resetEmail() {
		if ( ! emailForm ) {
			return;
		}
		emailForm.hidden = false;
		root.querySelector( '[data-tj-sent]' ).hidden = true;
		emailForm.querySelector( '.tj-email-msg' ).textContent = '';
	}

	if ( emailForm ) {
		emailForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var button = emailForm.querySelector( 'button' );
			var msg = emailForm.querySelector( '.tj-email-msg' );
			var data = fields();
			data.email = emailForm.elements.email.value.trim();
			data.website = emailForm.elements.website.value;
			button.disabled = true;
			button.textContent = cfg.words.sending;
			msg.textContent = '';
			post( 'trp_join_email', data ).then( function ( res ) {
				if ( res && res.success ) {
					emailForm.hidden = true;
					root.querySelector( '[data-tj-sent-to]' ).textContent = data.email;
					root.querySelector( '[data-tj-sent]' ).hidden = false;
				} else {
					msg.textContent = res && res.data && res.data.message ? res.data.message : cfg.words.failed;
				}
			} ).catch( function () {
				msg.textContent = cfg.words.failed;
			} ).then( function () {
				button.disabled = false;
				button.textContent = cfg.words.send;
			} );
		} );
	}

	update(); // The browser may have kept what was typed (back button).
} )();
