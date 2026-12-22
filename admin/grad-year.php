<?php
/**
 * Graduation year field: a year dropdown with a calculator that turns
 * "grade N as of a date" into a graduation year.
 *
 * Used by fields with 'widget' => 'grad_year' (the roster's grad_year).
 * The field stays an 'int' for saving.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Month the school year starts (1-12). A date in this month or later is in
 * the school year that ends next spring. Filter: trp_school_year_start_month.
 *
 * @return int
 */
function trp_school_year_start_month() {
	$month = (int) apply_filters( 'trp_school_year_start_month', 8 );
	return $month >= 1 && $month <= 12 ? $month : 8;
}

/**
 * Graduation year for a grade on a date.
 *
 * @param int    $grade 0 (K) to 12.
 * @param string $date  Y-m-d.
 * @return int|null
 */
function trp_grad_year_from_grade( $grade, $date ) {
	$d = DateTime::createFromFormat( '!Y-m-d', (string) $date );
	if ( ! $d || $grade < 0 || $grade > 12 ) {
		return null;
	}
	$spring = (int) $d->format( 'Y' ) + ( (int) $d->format( 'n' ) >= trp_school_year_start_month() ? 1 : 0 );
	return $spring + 12 - (int) $grade;
}

/**
 * Year choices: a kindergartner's class down to 1920, newest first,
 * plus the saved value if it falls outside that.
 *
 * @param string $value Saved year.
 * @return int[]
 */
function trp_grad_year_options( $value ) {
	$top   = trp_grad_year_from_grade( 0, current_time( 'Y-m-d' ) );
	// $years = range( $top, $top - 13 - 30 );
	// Back to 1920 (0.4.24): alumni Eagles go back to the 1930s.
	$years = range( $top, (int) apply_filters( 'trp_grad_year_first', 1920 ) );
	if ( '' !== $value && ! in_array( (int) $value, $years, true ) ) {
		$years[] = (int) $value;
		rsort( $years );
	}
	return $years;
}

/**
 * Output the field.
 *
 * @param string $id    Element id.
 * @param string $input Input name.
 * @param string $value Saved value.
 * @param bool   $required Required.
 */
function trp_admin_render_grad_year( $id, $input, $value, $required ) {
	$today  = current_time( 'Y-m-d' );
	$grades = array( 0 => __( 'Kindergarten', 'troop_press' ) );
	for ( $g = 1; $g <= 12; $g++ ) {
		/* translators: %d: grade number */
		$grades[ $g ] = sprintf( __( 'Grade %d', 'troop_press' ), $g );
	}
	?>
	<span class="trp-grad">
		<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $input ); ?>"<?php echo $required ? ' required' : ''; ?>>
			<option value=""><?php esc_html_e( '— None —', 'troop_press' ); ?></option>
			<?php foreach ( trp_grad_year_options( $value ) as $year ) : ?>
				<option value="<?php echo (int) $year; ?>" <?php selected( (string) $year, $value ); ?>><?php echo (int) $year; ?></option>
			<?php endforeach; ?>
		</select>
		<button type="button" class="button trp-grad-calc" aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>-calc" title="<?php esc_attr_e( 'Work out the graduation year from a grade', 'troop_press' ); ?>">
			<span class="dashicons dashicons-calculator" aria-hidden="true"></span>
			<span class="screen-reader-text"><?php esc_html_e( 'Graduation year calculator', 'troop_press' ); ?></span>
		</button>
	</span>
	<div class="trp-grad-panel" id="<?php echo esc_attr( $id ); ?>-calc" hidden
		data-start-month="<?php echo (int) trp_school_year_start_month(); ?>"
		data-result="<?php /* translators: %s: year */ echo esc_attr( __( 'Class of %s', 'troop_press' ) ); ?>">
		<label><?php esc_html_e( 'Was in', 'troop_press' ); ?>
			<select class="trp-grad-grade">
				<?php foreach ( $grades as $g => $label ) : ?>
					<option value="<?php echo (int) $g; ?>" <?php selected( 6, $g ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><?php esc_html_e( 'as of', 'troop_press' ); ?>
			<input type="date" class="trp-grad-date" value="<?php echo esc_attr( $today ); ?>">
		</label>
		<strong class="trp-grad-result" aria-live="polite"></strong>
		<button type="button" class="button button-primary trp-grad-use"><?php esc_html_e( 'Use', 'troop_press' ); ?></button>
		<button type="button" class="button-link trp-grad-cancel"><?php esc_html_e( 'Cancel', 'troop_press' ); ?></button>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: month name */
					__( 'The grade during the school year on that date. School years start in %s, so a summer date counts as the grade just finished.', 'troop_press' ),
					date_i18n( 'F', mktime( 0, 0, 0, trp_school_year_start_month(), 1 ) )
				)
			);
			?>
		</p>
	</div>
	<?php
	trp_admin_grad_year_assets();
}

/**
 * Styles and script for the field, printed once.
 */
function trp_admin_grad_year_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	?>
	<style>
	.trp-grad{display:inline-flex;gap:4px;align-items:center}
	.trp-grad-calc .dashicons{line-height:1.4}
	.trp-grad-panel{margin-top:8px;padding:10px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;max-width:640px}
	.trp-grad-panel[hidden]{display:none}
	.trp-grad-panel label{margin-right:10px}
	.trp-grad-result{display:inline-block;min-width:8em;margin-right:8px}
	.trp-grad-panel .description{margin:8px 0 0}
	</style>
	<script>
	( function () {
		function gradYear( grade, date, startMonth ) {
			var m = /^(\d{4})-(\d{2})-\d{2}$/.exec( date || "" );
			if ( ! m ) { return null; }
			var spring = parseInt( m[1], 10 ) + ( parseInt( m[2], 10 ) >= startMonth ? 1 : 0 );
			return spring + 12 - grade;
		}
		document.querySelectorAll( ".trp-grad-panel" ).forEach( function ( panel ) {
			var field  = panel.previousElementSibling,
				select = field.querySelector( "select" ),
				toggle = field.querySelector( ".trp-grad-calc" ),
				grade  = panel.querySelector( ".trp-grad-grade" ),
				date   = panel.querySelector( ".trp-grad-date" ),
				result = panel.querySelector( ".trp-grad-result" ),
				start  = parseInt( panel.dataset.startMonth, 10 );
			function current() { return gradYear( parseInt( grade.value, 10 ), date.value, start ); }
			function show() {
				var y = current();
				result.textContent = y ? panel.dataset.result.replace( "%s", y ) : "";
			}
			function open( on ) {
				panel.hidden = ! on;
				toggle.setAttribute( "aria-expanded", on ? "true" : "false" );
				if ( on ) { show(); grade.focus(); } else { toggle.focus(); }
			}
			toggle.addEventListener( "click", function () { open( panel.hidden ); } );
			grade.addEventListener( "change", show );
			date.addEventListener( "input", show );
			panel.querySelector( ".trp-grad-cancel" ).addEventListener( "click", function () { open( false ); } );
			panel.querySelector( ".trp-grad-use" ).addEventListener( "click", function () {
				var y = current();
				if ( ! y ) { date.focus(); return; }
				if ( ! select.querySelector( 'option[value="' + y + '"]' ) ) {
					select.add( new Option( String( y ), String( y ) ) );
				}
				select.value = String( y );
				select.dispatchEvent( new Event( "change", { bubbles: true } ) );
				open( false );
			} );
			// Enter in the panel must not submit the record form.
			panel.addEventListener( "keydown", function ( e ) {
				if ( "Enter" === e.key && "BUTTON" !== e.target.tagName ) {
					e.preventDefault();
					panel.querySelector( ".trp-grad-use" ).click();
				}
			} );
		} );
	} )();
	</script>
	<?php
}
