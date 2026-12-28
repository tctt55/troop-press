<?php
/**
 * Settings > Training (0.4.43): which courses show as icons next to adults
 * on campout pages, with their icon and short label. Saved with the Settings
 * form (trp_tr_save_settings() in includes/training.php).
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/** The panel's contents. */
function trp_tr_settings_panel() {
	$courses = trp_tr_courses();
	$icons   = trp_tr_icons();
	$main    = array();
	$rest    = array();
	foreach ( $courses as $code => $c ) {
		if ( (int) $c['expires'] || (int) $c['campout'] || $c['icon'] ) {
			$main[ $code ] = $c;
		} else {
			$rest[ $code ] = $c;
		}
	}
	?>
	<h2><?php esc_html_e( 'Training', 'troop_press' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Courses ticked here show as an icon after an adult\'s name on campout pages when their training is current through the last day of the campout, with a count at the top of the Adults list. Courses that share an icon count as one: having either is enough.', 'troop_press' ); ?>
		<?php if ( function_exists( 'trp_trn_page_url' ) ) : ?>
			<a href="<?php echo esc_url( trp_trn_page_url() ); ?>"><?php esc_html_e( 'Import training', 'troop_press' ); ?></a>
		<?php endif; ?>
	</p>
	<?php if ( ! $courses ) : ?>
		<p><?php esc_html_e( 'No courses yet. Import the Training report to list them.', 'troop_press' ); ?></p>
		<?php
		return;
	endif;

	// $off: the fields start disabled (not sent) so ~250 courses don't push the Settings form past max_input_vars; opening the section turns them on.
	$table = function ( $list, $off = false ) use ( $icons ) {
		$dis = $off ? ' disabled' : '';
		?>
		<table class="widefat striped trp-tr-set" style="max-width:900px">
			<thead><tr>
				<th style="width:7em"><?php esc_html_e( 'Code', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Course', 'troop_press' ); ?></th>
				<th style="width:6em"><?php esc_html_e( 'Campouts', 'troop_press' ); ?></th>
				<th style="width:11em"><?php esc_html_e( 'Icon', 'troop_press' ); ?></th>
				<th style="width:14em"><?php esc_html_e( 'Short label', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $list as $code => $c ) : ?>
				<?php $f = 'trp_training_courses[' . $code . ']'; ?>
				<tr>
					<td><code><?php echo esc_html( $code ); ?></code></td>
					<td>
						<?php echo esc_html( $c['name'] ); ?>
						<?php if ( (int) $c['expires'] ) : ?>
							<span class="description">· <?php esc_html_e( 'expires', 'troop_press' ); ?></span>
						<?php endif; ?>
						<?php if ( ! (int) $c['is_bsa'] ) : ?>
							<span class="description">· <?php esc_html_e( 'added by hand', 'troop_press' ); ?></span>
						<?php endif; ?>
					</td>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $f ); ?>[campout]" value="1" <?php checked( (int) $c['campout'] ); ?><?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: course */ __( 'Show %s on campouts', 'troop_press' ), $code ) ); ?></span></label></td>
					<td>
						<span class="trp-tr-prev"><?php echo $c['icon'] ? trp_tr_icon( $c['icon'], $icons[ $c['icon'] ][0] ?? '' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></span>
						<select name="<?php echo esc_attr( $f ); ?>[icon]" class="trp-tr-iconpick"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: course */ __( 'Icon for %s', 'troop_press' ), $code ) ); ?>">
							<option value=""><?php esc_html_e( '— None —', 'troop_press' ); ?></option>
							<?php foreach ( $icons as $key => $i ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $c['icon'], $key ); ?>><?php echo esc_html( $i[0] ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
					<td><input type="text" name="<?php echo esc_attr( $f ); ?>[label]" value="<?php echo esc_attr( (string) $c['label'] ); ?>" maxlength="60" class="regular-text" style="width:100%"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> placeholder="<?php echo esc_attr( $c['name'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: course */ __( 'Short label for %s', 'troop_press' ), $code ) ); ?>"></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	};
	?>
	<h3><?php esc_html_e( 'Courses that expire', 'troop_press' ); ?></h3>
	<?php $table( $main ); ?>
	<?php if ( $rest ) : ?>
		<details style="margin-top:1em" class="trp-tr-more">
			<summary><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Other courses (%d)', 'troop_press' ), count( $rest ) ) ); ?></summary>
			<?php $table( $rest, true ); ?>
		</details>
	<?php endif; ?>
	<template id="trp-tr-icons">
		<?php
		foreach ( $icons as $key => $i ) {
			echo '<span data-icon="' . esc_attr( $key ) . '">' . trp_tr_icon( $key, $i[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		?>
	</template>
	<style>
		.trp-tr-set td { vertical-align: middle; }
		.trp-tr-prev { display: inline-block; width: 18px; color: #2271b1; vertical-align: middle; }
	</style>
	<script>
	( function () {
		var tpl = document.getElementById( 'trp-tr-icons' ), more = document.querySelector( '.trp-tr-more' );
		if ( more ) {
			more.addEventListener( 'toggle', function () {
				if ( more.open ) { more.querySelectorAll( '[disabled]' ).forEach( function ( el ) { el.disabled = false; } ); }
			} );
		}
		document.querySelectorAll( '.trp-tr-iconpick' ).forEach( function ( sel ) {
			sel.addEventListener( 'change', function () {
				var prev = sel.parentNode.querySelector( '.trp-tr-prev' ), src = tpl.content.querySelector( '[data-icon="' + sel.value + '"]' );
				prev.innerHTML = src ? src.innerHTML : '';
			} );
		} );
	} )();
	</script>
	<?php
}
