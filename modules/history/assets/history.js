/* Troop history ([trp_history]): filters and a photo viewer (0.4.24). */
( function () {
	function plain( s ) {
		s = String( s || '' ).toLowerCase();
		return s.normalize ? s.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ) : s;
	}

	function setup( root ) {
		var q = root.querySelector( '.trp-hist-q' ),
			type = root.querySelector( '.trp-hist-type' ),
			dec = root.querySelector( '.trp-hist-dec' ),
			found = root.querySelector( '.trp-hist-found' ),
			none = root.querySelector( '.trp-hist-none' ),
			person = root.getAttribute( 'data-person' ) || '',
			timer = null;
		function run() {
			var words = plain( q ? q.value : '' ).split( /\s+/ ).filter( Boolean ),
				t = type ? type.value : '',
				d = dec ? dec.value : '',
				shown = 0;
			root.querySelectorAll( '.trp-hist-year' ).forEach( function ( sec ) {
				var n = 0, decOk = ! d || sec.getAttribute( 'data-decade' ) === d;
				sec.querySelectorAll( '.trp-hist-item' ).forEach( function ( it ) {
					var hay = it.getAttribute( 'data-find' ) || '',
						ok = decOk &&
							( ! t || ( ' ' + it.getAttribute( 'data-type' ) + ' ' ).indexOf( ' ' + t + ' ' ) >= 0 ) &&
							( ! person || ( ' ' + it.getAttribute( 'data-people' ) + ' ' ).indexOf( ' ' + person + ' ' ) >= 0 ) &&
							words.every( function ( w ) { return hay.indexOf( w ) >= 0; } );
					it.hidden = ! ok;
					n += ok ? 1 : 0;
				} );
				sec.hidden = ! n;
				shown += n;
			} );
			if ( found ) {
				found.textContent = shown + ( 1 === shown ? ' item' : ' items' );
			}
			if ( none ) {
				none.hidden = shown > 0;
			}
		}
		if ( q ) {
			q.addEventListener( 'input', function () { clearTimeout( timer ); timer = setTimeout( run, 120 ); } );
			q.addEventListener( 'search', run );
		}
		[ type, dec ].forEach( function ( el ) { if ( el ) { el.addEventListener( 'change', run ); } } );
		run();
	}

	// Photo viewer: click a picture; arrows step through that item's pictures.
	var box = null, links = [], at = 0, last = null;
	function show() {
		var a = links[ at ], img = box.querySelector( 'img' );
		img.src = a.getAttribute( 'href' );
		img.alt = a.querySelector( 'img' ) ? a.querySelector( 'img' ).alt : '';
		box.querySelector( 'figcaption' ).textContent = ( a.getAttribute( 'data-caption' ) || '' ) + ( links.length > 1 ? ' (' + ( at + 1 ) + ' / ' + links.length + ')' : '' );
		box.querySelectorAll( '.trp-hist-box-nav' ).forEach( function ( b ) { b.hidden = links.length < 2; } );
	}
	function closeBox() {
		box.hidden = true;
		box.querySelector( 'img' ).removeAttribute( 'src' );
		document.documentElement.classList.remove( 'trp-hist-noscroll' );
		if ( last ) {
			last.focus();
		}
	}
	function step( n ) {
		at = ( at + n + links.length ) % links.length;
		show();
	}
	function openBox( link ) {
		if ( ! box ) {
			box = document.createElement( 'div' );
			box.className = 'trp-hist-box';
			box.setAttribute( 'role', 'dialog' );
			box.setAttribute( 'aria-modal', 'true' );
			box.hidden = true;
			box.innerHTML = '<figure><img alt=""><figcaption></figcaption></figure><button type="button" class="trp-hist-box-x" aria-label="Close">×</button><button type="button" class="trp-hist-box-nav is-prev" aria-label="Previous">‹</button><button type="button" class="trp-hist-box-nav is-next" aria-label="Next">›</button>';
			box.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '.is-prev' ) ) { step( -1 ); return; }
				if ( e.target.closest( '.is-next' ) ) { step( 1 ); return; }
				if ( ! e.target.closest( 'img' ) ) { closeBox(); }
			} );
			document.addEventListener( 'keydown', function ( e ) {
				if ( ! box || box.hidden ) { return; }
				if ( 'Escape' === e.key ) { closeBox(); }
				if ( 'ArrowLeft' === e.key && links.length > 1 ) { step( -1 ); }
				if ( 'ArrowRight' === e.key && links.length > 1 ) { step( 1 ); }
			} );
			document.body.appendChild( box );
		}
		var g = link.getAttribute( 'data-group' );
		links = g ? Array.prototype.slice.call( document.querySelectorAll( '.trp-hist-zoom[data-group="' + g + '"]' ) ) : [ link ];
		at = Math.max( 0, links.indexOf( link ) );
		last = link;
		show();
		box.hidden = false;
		document.documentElement.classList.add( 'trp-hist-noscroll' );
		box.querySelector( '.trp-hist-box-x' ).focus();
	}
	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest && e.target.closest( '.trp-hist-zoom' );
		if ( ! link || e.ctrlKey || e.metaKey || e.shiftKey ) {
			return;
		}
		e.preventDefault();
		openBox( link );
	} );

	function init() {
		document.querySelectorAll( '.trp-hist[data-person]' ).forEach( setup );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
