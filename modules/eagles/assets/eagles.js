/* Eagles' Nest ([trp_eagles]): search by name or year (0.4.23). */
( function () {
	function plain( s ) {
		s = String( s || '' ).toLowerCase();
		return s.normalize ? s.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ) : s;
	}
	function setup( nest ) {
		var q = nest.querySelector( '.trp-nest-q' );
		if ( ! q ) {
			return;
		}
		var found = nest.querySelector( '.trp-nest-found' ),
			none = nest.querySelector( '.trp-nest-none' ),
			jump = nest.querySelector( '.trp-nest-jump' ),
			years = nest.querySelectorAll( '.trp-nest-year' ),
			timer = null;
		function run() {
			var words = plain( q.value ).split( /\s+/ ).filter( Boolean ),
				shown = 0;
			years.forEach( function ( sec ) {
				var inYear = 0;
				sec.querySelectorAll( '.trp-nest-eagle' ).forEach( function ( li ) {
					var hay = li.getAttribute( 'data-find' ) || '',
						ok = words.every( function ( w ) { return hay.indexOf( w ) >= 0; } );
					li.hidden = ! ok;
					inYear += ok ? 1 : 0;
				} );
				sec.hidden = ! inYear;
				shown += inYear;
			} );
			if ( jump ) {
				jump.hidden = words.length > 0;
			}
			if ( none ) {
				none.hidden = ! words.length || shown > 0;
			}
			if ( found ) {
				found.textContent = words.length && shown ? shown + ( 1 === shown ? ' Eagle Scout' : ' Eagle Scouts' ) : '';
			}
		}
		q.addEventListener( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( run, 120 );
		} );
		q.addEventListener( 'search', run ); // The clear (x) button.
		if ( q.value ) {
			run();
		}
	}
	// Click a photo for a larger copy (0.4.23). Esc, the close button or a click outside closes it.
	var box = null, last = null;
	function closeBox() {
		if ( box ) {
			box.hidden = true;
			box.querySelector( 'img' ).removeAttribute( 'src' );
			document.documentElement.classList.remove( 'trp-nest-noscroll' );
			if ( last ) {
				last.focus();
			}
		}
	}
	function openBox( link ) {
		if ( ! box ) {
			box = document.createElement( 'div' );
			box.className = 'trp-nest-box';
			box.setAttribute( 'role', 'dialog' );
			box.setAttribute( 'aria-modal', 'true' );
			box.hidden = true;
			box.innerHTML = '<figure><img alt=""><figcaption></figcaption></figure><button type="button" class="trp-nest-box-x" aria-label="Close">×</button>';
			box.addEventListener( 'click', function ( e ) {
				if ( ! e.target.closest( 'img' ) ) {
					closeBox();
				}
			} );
			document.addEventListener( 'keydown', function ( e ) {
				if ( 'Escape' === e.key && box && ! box.hidden ) {
					closeBox();
				}
			} );
			document.body.appendChild( box );
		}
		last = link;
		var img = box.querySelector( 'img' ), small = link.querySelector( 'img' );
		img.src = link.getAttribute( 'href' );
		img.alt = small ? small.alt : '';
		box.querySelector( 'figcaption' ).textContent = link.getAttribute( 'data-caption' ) || '';
		box.setAttribute( 'aria-label', img.alt );
		box.hidden = false;
		document.documentElement.classList.add( 'trp-nest-noscroll' );
		box.querySelector( '.trp-nest-box-x' ).focus();
	}
	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest && e.target.closest( '.trp-nest-zoom' );
		if ( ! link || e.ctrlKey || e.metaKey || e.shiftKey ) {
			return;
		}
		e.preventDefault();
		openBox( link );
	} );
	function init() {
		document.querySelectorAll( '.trp-nest' ).forEach( setup );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
