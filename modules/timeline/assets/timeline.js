/* Scout timeline: show a mark's details in the strip under the chart. */
( function () {
	document.querySelectorAll( '.trp-tl' ).forEach( function ( tl ) {
		var info = tl.querySelector( '.trp-tl-info' );
		var chart = tl.querySelector( '.trp-tl-chart' );
		if ( ! info || ! chart ) {
			return;
		}
		function show( e ) {
			var mark = e.target.closest( '[data-tip]' );
			if ( mark ) {
				info.textContent = mark.getAttribute( 'data-tip' );
			}
		}
		chart.addEventListener( 'mouseover', show );
		chart.addEventListener( 'focusin', show );
		chart.addEventListener( 'click', show );
		chart.addEventListener( 'mouseleave', function () {
			info.textContent = info.getAttribute( 'data-default' );
		} );
	} );
} )();

/*
 * Just the timeline as a PDF or a picture (0.4.44). Buttons with
 * data-trp-tl-export="print|png" inside a .trp-tl-export-root (which may set
 * data-tl-file, the file name without extension).
 *
 * print: prints only that section, landscape (the browser's "Save as PDF"
 * makes the PDF). png: copies the section with the page's timeline styles
 * into an SVG <foreignObject>, draws it on a canvas at 2x and downloads it.
 * Nothing leaves the browser.
 */
( function () {
	function cssFor( root ) {
		// Rules that style the timeline and its card, from this site's style sheets.
		var out = [];
		Array.prototype.forEach.call( document.styleSheets, function ( sheet ) {
			var rules;
			try {
				rules = sheet.cssRules;
			} catch ( e ) {
				return; // Another site's sheet: not readable, not needed.
			}
			Array.prototype.forEach.call( rules || [], function ( r ) {
				var t = r.cssText || '';
				if ( /trp-tl|trp-profile-card|trp-profile-tl/.test( t ) && ! /^@media\s+print/.test( t ) ) {
					out.push( t );
				}
			} );
		} );
		return out.join( '\n' );
	}

	function savePng( root ) {
		var chart = root.querySelector( '.trp-tl-chart' );
		var width = Math.ceil( Math.max( root.getBoundingClientRect().width, chart ? chart.scrollWidth + 48 : 0 ) );
		var clone = root.cloneNode( true );
		clone.querySelectorAll( '.trp-tl-export, .trp-tl-info, .trp-profile-noprint' ).forEach( function ( el ) {
			el.remove();
		} );
		var cs = getComputedStyle( root );
		clone.style.cssText = 'margin:0;width:' + width + 'px;box-sizing:border-box;background:#fff;padding:16px;' +
			'font-family:' + cs.fontFamily + ';font-size:' + cs.fontSize + ';line-height:' + cs.lineHeight + ';color:' + cs.color;
		clone.querySelectorAll( '.trp-tl-scroll' ).forEach( function ( el ) {
			el.style.overflow = 'visible';
		} );
		clone.querySelectorAll( '.trp-profile-tl-head' ).forEach( function ( el ) {
			el.style.paddingRight = '0';
			el.style.margin = '0 0 10px';
		} );

		// Measure the copy off screen to get its height.
		var holder = document.createElement( 'div' );
		holder.style.cssText = 'position:fixed;left:-100000px;top:0;';
		holder.appendChild( clone );
		document.body.appendChild( holder );
		var height = Math.ceil( clone.getBoundingClientRect().height );
		var html = new XMLSerializer().serializeToString( clone );
		holder.remove();

		var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + width + '" height="' + height + '">' +
			'<foreignObject width="100%" height="100%"><div xmlns="http://www.w3.org/1999/xhtml">' +
			'<style>' + cssFor( root ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ) + '</style>' + html +
			'</div></foreignObject></svg>';
		var img = new Image();
		img.onload = function () {
			var scale = 2;
			var canvas = document.createElement( 'canvas' );
			canvas.width = width * scale;
			canvas.height = height * scale;
			var ctx = canvas.getContext( '2d' );
			ctx.fillStyle = '#fff';
			ctx.fillRect( 0, 0, canvas.width, canvas.height );
			ctx.scale( scale, scale );
			ctx.drawImage( img, 0, 0 );
			// Trim blank rows at the bottom (the page measured it with more styles than the picture has).
			try {
				var px = ctx.getImageData( 0, 0, canvas.width, canvas.height ).data;
				var last = canvas.height - 1;
				var blank = function ( y ) {
					for ( var x = 0, i = y * canvas.width * 4; x < canvas.width; x++, i += 4 ) {
						if ( px[ i ] < 250 || px[ i + 1 ] < 250 || px[ i + 2 ] < 250 ) {
							return false;
						}
					}
					return true;
				};
				while ( last > 0 && blank( last ) ) {
					last--;
				}
				var keep = Math.min( canvas.height, last + 1 + 16 * scale );
				if ( keep < canvas.height ) {
					var cut = document.createElement( 'canvas' );
					cut.width = canvas.width;
					cut.height = keep;
					cut.getContext( '2d' ).drawImage( canvas, 0, 0 );
					canvas = cut;
				}
			} catch ( e ) {} // A browser that won't read the canvas back: keep it as drawn.
			try {
				canvas.toBlob( function ( blob ) {
					var a = document.createElement( 'a' );
					a.href = URL.createObjectURL( blob );
					a.download = ( root.getAttribute( 'data-tl-file' ) || 'timeline' ) + '.png';
					document.body.appendChild( a );
					a.click();
					setTimeout( function () {
						URL.revokeObjectURL( a.href );
						a.remove();
					}, 1000 );
				}, 'image/png' );
			} catch ( e ) {
				window.alert( 'This browser could not make the picture. Use Print / PDF instead.' );
			}
		};
		img.onerror = function () {
			window.alert( 'This browser could not make the picture. Use Print / PDF instead.' );
		};
		img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent( svg );
	}

	function printOnly( root ) {
		var page = document.createElement( 'style' );
		page.textContent = '@page{size:landscape;margin:10mm}';
		document.head.appendChild( page );
		var title = document.title;
		document.title = root.getAttribute( 'data-tl-file' ) || title; // The PDF's suggested file name.
		document.body.classList.add( 'trp-print-tl' );
		var done = function () {
			document.body.classList.remove( 'trp-print-tl' );
			page.remove();
			document.title = title;
			window.removeEventListener( 'afterprint', done );
		};
		window.addEventListener( 'afterprint', done );
		window.print();
		setTimeout( function () {
			if ( document.body.classList.contains( 'trp-print-tl' ) && ! window.matchMedia( 'print' ).matches ) {
				done(); // Browsers that don't send afterprint.
			}
		}, 1000 );
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-trp-tl-export]' );
		var root = btn ? btn.closest( '.trp-tl-export-root' ) : null;
		if ( ! root ) {
			return;
		}
		if ( 'print' === btn.getAttribute( 'data-trp-tl-export' ) ) {
			printOnly( root );
		} else {
			savePng( root );
		}
	} );
} )();
