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
