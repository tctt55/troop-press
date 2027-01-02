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
	var section = root.querySelector( '#tj-plan' );
	var planLink = root.querySelector( '[data-tj-planlink]' );
	var go = root.querySelector( '[data-tj-go]' );
	var need = root.querySelector( '[data-tj-need]' );
	var again = root.querySelector( '[data-tj-again]' );
	var chosen = ''; // A path card the family clicked.
	var open = false; // "See your plan" was clicked: the plan shows and the cards are locked.
	var plan = null;
	var asked = 0;

	// Visit counts (0.4.61): counts only. The source (a ?src= tag, else the site
	// they came from) is kept for the visit, so a plan viewed or emailed later
	// counts for it too.
	var stat = ( function () {
		var o = null;
		try {
			o = JSON.parse( sessionStorage.getItem( 'trpJoinSrc' ) || 'null' );
		} catch ( e ) {}
		if ( ! o ) {
			var tag = '';
			try {
				var q = new URLSearchParams( location.search );
				tag = ( q.get( 'src' ) || q.get( 'utm_source' ) || '' ).toLowerCase().replace( /[^a-z0-9_-]/g, '' ).slice( 0, 40 );
			} catch ( e ) {}
			var ref = '';
			try {
				if ( document.referrer ) {
					var h = new URL( document.referrer ).hostname.replace( /^www\./, '' );
					ref = h === location.hostname.replace( /^www\./, '' ) ? 'self' : h;
				}
			} catch ( e ) {}
			o = { src: tag, ref: ref };
			try {
				sessionStorage.setItem( 'trpJoinSrc', JSON.stringify( o ) );
			} catch ( e ) {}
		}
		return o;
	} )();
	var planCounted = false;
	function hit( event, extra ) {
		if ( ! cfg.stats ) {
			return;
		}
		try {
			var body = new FormData();
			body.append( 'action', 'trp_join_hit' );
			body.append( 'event', event );
			body.append( 'src', stat.src );
			body.append( 'ref', stat.ref );
			Object.keys( extra || {} ).forEach( function ( k ) {
				body.append( k, extra[ k ] );
			} );
			fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true } ).catch( function () {} );
		} catch ( e ) {}
	}
	( function () {
		var d = new Date();
		var today = d.getFullYear() + '-' + ( d.getMonth() + 1 ) + '-' + d.getDate();
		var first = true;
		try {
			first = localStorage.getItem( 'trpJoinDay' ) !== today;
			localStorage.setItem( 'trpJoinDay', today );
		} catch ( e ) {}
		hit( 'view', { visitor: first ? 1 : 0 } );
	} )();

	// "Coming up" on phones: show all / show fewer.
	var more = root.querySelector( '.tj-coming-more' );
	if ( more ) {
		more.addEventListener( 'click', function () {
			var list = root.querySelector( '.tj-coming-list' );
			var isOpen = list.classList.toggle( 'is-open' );
			more.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );
			more.textContent = isOpen ? more.getAttribute( 'data-less' ) : more.getAttribute( 'data-more' );
			if ( ! isOpen ) {
				list.closest( '.tj-coming' ).scrollIntoView( { block: 'nearest' } );
			}
		} );
	}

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
			d.hidden = ! key || d.getAttribute( 'data-tj-path' ) !== key; // Nothing shown until a card is chosen.
		} );
	}

	// The four cards can't be changed while the plan is showing ("Change answers" unlocks them).
	function lockPaths( on ) {
		cards.forEach( function ( c ) {
			c.disabled = on;
		} );
		root.classList.toggle( 'tj-locked', on );
	}

	function complete( f ) {
		return f.dob && f.grade && f.gender;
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
		// showPath( chosen || ( plan && plan.path ) || 'cross' );
		showPath( open ? ( ( plan && plan.path ) || chosen ) : chosen );
	}

	function update() {
		var f = fields();
		if ( ! complete( f ) ) {
			plan = null;
			render();
			return Promise.resolve();
		}
		var mine = ++asked;
		return post( 'trp_join_plan', f ).then( function ( res ) {
			if ( mine !== asked ) {
				return; // A newer answer is on its way.
			}
			plan = res && res.success ? res.data.plan : null;
			resetEmail();
			render();
		} ).catch( function () {} );
	}

	check.addEventListener( 'change', function () {
		if ( need && complete( fields() ) ) {
			need.hidden = true;
		}
		update();
	} );
	// The birthday box starts empty (so nobody gets a plan for a date they never chose);
	// clicking into it fills today's date 11 years ago, so the calendar opens on that year.
	var dob = check.elements.dob;
	function startDob() {
		if ( dob && ! dob.value && dob.getAttribute( 'data-tj-start' ) ) {
			dob.value = dob.getAttribute( 'data-tj-start' );
		}
	}
	if ( dob ) {
		dob.addEventListener( 'pointerdown', startDob );
		dob.addEventListener( 'focus', startDob );
	}
	check.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
	} );
	cards.forEach( function ( c ) {
		c.addEventListener( 'click', function () {
			if ( open ) {
				return;
			}
			chosen = c.getAttribute( 'data-path' );
			showPath( chosen );
			update();
		} );
	} );

	// "See your plan": show the plan (once the form is filled in) and lock the cards.
	if ( go ) {
		go.addEventListener( 'click', function () {
			var f = fields();
			if ( ! complete( f ) ) {
				if ( need ) {
					need.hidden = false;
				}
				var empty = [ 'dob', 'grade', 'gender' ].filter( function ( k ) {
					return ! f[ k ];
				} )[ 0 ];
				if ( empty ) {
					check.elements[ empty ].focus();
				}
				return;
			}
			open = true;
			if ( ! planCounted ) {
				planCounted = true;
				hit( 'plan' );
			}
			lockPaths( true );
			section.hidden = false;
			if ( planLink ) {
				planLink.hidden = false;
			}
			update().then( function () {
				section.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			} );
		} );
	}

	// "Change answers": hide the plan, unlock the cards, back to the form.
	if ( again ) {
		again.addEventListener( 'click', function () {
			open = false;
			lockPaths( false );
			section.hidden = true;
			if ( planLink ) {
				planLink.hidden = true;
			}
			render();
			root.querySelector( '#tj-check' ).scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} );
	}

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
			data.src = stat.src; // Visit counts: the email counts for the visit's source.
			data.ref = stat.ref;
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
