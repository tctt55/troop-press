jQuery( function ( $ ) {
	var $list = $( '#trp-por-positions' );
	var template = $( '#trp-por-row-template' ).html();

	$list.sortable( {
		items: '.trp-por-row',
		handle: '.trp-por-handle',
		axis: 'y'
	} );

	$( '#trp-por-add' ).on( 'click', function () {
		var $row = $( template.replace( /__INDEX__/g, 'n' + Date.now() ) );
		$list.append( $row );
		$row.find( '.trp-por-title' ).trigger( 'focus' );
	} );

	$list.on( 'click', '.trp-por-remove', function () {
		if ( window.confirm( trpAsPor.confirmRemove ) ) {
			$( this ).closest( '.trp-por-row' ).remove();
		}
	} );
} );
