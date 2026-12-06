<?php
/**
 * POR Roster module: dashboard editing screen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_por_add_meta_boxes() {
	add_meta_box(
		'trp_por_dates',
		__( 'Term Dates', 'troop_press' ),
		'trp_por_render_dates_box',
		'trp_por_term',
		'side'
	);
	add_meta_box(
		'trp_por_positions',
		__( 'Positions', 'troop_press' ),
		'trp_por_render_positions_box',
		'trp_por_term',
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes', 'trp_por_add_meta_boxes' );

function trp_por_title_placeholder( $text, $post ) {
	if ( 'trp_por_term' === $post->post_type ) {
		return __( 'e.g. Fall 2026', 'troop_press' );
	}
	return $text;
}
add_filter( 'enter_title_here', 'trp_por_title_placeholder', 10, 2 );

function trp_por_render_dates_box( $post ) {
	wp_nonce_field( 'trp_por_save', 'trp_por_nonce' );
	$start = get_post_meta( $post->ID, '_trp_por_start', true );
	$end   = get_post_meta( $post->ID, '_trp_por_end', true );
	?>
	<p>
		<label for="trp_por_start"><strong><?php esc_html_e( 'Start date', 'troop_press' ); ?></strong></label><br>
		<input type="date" id="trp_por_start" name="trp_por_start" value="<?php echo esc_attr( $start ); ?>" required>
	</p>
	<p>
		<label for="trp_por_end"><strong><?php esc_html_e( 'End date', 'troop_press' ); ?></strong></label><br>
		<input type="date" id="trp_por_end" name="trp_por_end" value="<?php echo esc_attr( $end ); ?>">
	</p>
	<p class="description"><?php esc_html_e( 'Terms are listed newest first, by start date.', 'troop_press' ); ?></p>
	<?php
}

function trp_por_render_positions_box( $post ) {
	$positions = trp_por_get_positions( $post->ID );

	// New (or empty) term: start with the default positions.
	if ( empty( $positions ) ) {
		foreach ( trp_por_default_positions() as $title ) {
			$positions[] = array(
				'title'   => $title,
				'members' => array(),
			);
		}
	}
	?>
	<p class="description">
		<?php esc_html_e( 'One name per line. You can add a note after a dash, e.g. "Daniel Smith – Meetings ASPL". Drag the handle to reorder positions.', 'troop_press' ); ?>
	</p>

	<div id="trp-por-positions">
		<?php
		foreach ( array_values( $positions ) as $i => $position ) {
			trp_por_render_position_row( $i, $position );
		}
		?>
	</div>

	<p><button type="button" class="button" id="trp-por-add"><?php esc_html_e( 'Add Position', 'troop_press' ); ?></button></p>

	<script type="text/template" id="trp-por-row-template">
		<?php
		trp_por_render_position_row(
			'__INDEX__',
			array(
				'title'   => '',
				'members' => array(),
			)
		);
		?>
	</script>
	<?php
}

function trp_por_render_position_row( $index, $position ) {
	$title   = isset( $position['title'] ) ? $position['title'] : '';
	$members = isset( $position['members'] ) ? implode( "\n", (array) $position['members'] ) : '';
	?>
	<div class="trp-por-row">
		<div class="trp-por-row-head">
			<span class="trp-por-handle dashicons dashicons-menu" title="<?php esc_attr_e( 'Drag to reorder', 'troop_press' ); ?>"></span>
			<input type="text" class="trp-por-title" name="trp_por[<?php echo esc_attr( $index ); ?>][title]" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Position title', 'troop_press' ); ?>">
			<button type="button" class="button-link button-link-delete trp-por-remove"><?php esc_html_e( 'Remove', 'troop_press' ); ?></button>
		</div>
		<textarea name="trp_por[<?php echo esc_attr( $index ); ?>][members]" rows="3" placeholder="<?php esc_attr_e( 'One name per line', 'troop_press' ); ?>"><?php echo esc_textarea( $members ); ?></textarea>
	</div>
	<?php
}

function trp_por_save( $post_id ) {
	if ( ! isset( $_POST['trp_por_nonce'] ) ) {
		return;
	}
	$nonce = sanitize_text_field( wp_unslash( $_POST['trp_por_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'trp_por_save' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Dates (YYYY-MM-DD only).
	foreach ( array( 'start', 'end' ) as $key ) {
		$field = 'trp_por_' . $key;
		$value = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			update_post_meta( $post_id, '_trp_por_' . $key, $value );
		} else {
			delete_post_meta( $post_id, '_trp_por_' . $key );
		}
	}

	// Positions. DOM order is preserved, so drag-and-drop order is saved.
	$clean = array();
	if ( isset( $_POST['trp_por'] ) && is_array( $_POST['trp_por'] ) ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized below.
		$rows = wp_unslash( $_POST['trp_por'] );

		foreach ( $rows as $row ) {
			$title = isset( $row['title'] ) ? sanitize_text_field( (string) $row['title'] ) : '';
			if ( '' === $title ) {
				continue;
			}

			$lines   = preg_split( '/\R/', isset( $row['members'] ) ? (string) $row['members'] : '' );
			$members = array_values( array_filter( array_map( 'sanitize_text_field', $lines ), 'strlen' ) );

			$clean[] = array(
				'title'   => $title,
				'members' => $members,
			);
		}
	}
	update_post_meta( $post_id, '_trp_por_positions', $clean );
}
add_action( 'save_post_trp_por_term', 'trp_por_save' );

function trp_por_admin_assets( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'trp_por_term' !== $screen->post_type ) {
		return;
	}

	wp_enqueue_style( 'trp-por-admin', TRP_POR_URL . 'assets/admin.css', array(), TRP_VERSION );
	wp_enqueue_script( 'trp-por-admin', TRP_POR_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable' ), TRP_VERSION, true );
	wp_localize_script(
		'trp-por-admin',
		'trpAsPor',
		array( 'confirmRemove' => __( 'Remove this position and its names?', 'troop_press' ) )
	);
}
add_action( 'admin_enqueue_scripts', 'trp_por_admin_assets' );
