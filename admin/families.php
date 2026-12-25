<?php
/**
 * Roster > Families (0.4.36): suggested families (people sharing an email
 * address) to accept or dismiss, and the families so far. Plus the Family
 * row on the roster Edit form. Logic in includes/families.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param array $args Query args.
 * @return string
 */
function trp_families_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-families' ) );
}

function trp_families_menu() {
	$hook = add_submenu_page( '', __( 'Families', 'troop_press' ), __( 'Families', 'troop_press' ), trp_cap( 'roster' ), 'trp-families', 'trp_families_render' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Families', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_families_menu', 20 );

/**
 * @param array $pages page => area.
 * @return array
 */
function trp_families_page_area( $pages ) {
	$pages['trp-families'] = 'roster';
	return $pages;
}
add_filter( 'trp_admin_page_areas', 'trp_families_page_area' );

/** Keep TroopPress > Roster highlighted. */
function trp_families_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-families' === $plugin_page ) {
		$submenu_file = 'trp-roster'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-roster';
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_families_parent_file' );

/** The Families button on the Roster list (called from trp_admin_render_list()). */
function trp_families_roster_button() {
	$n = count( trp_family_suggestions() );
	printf(
		'<a href="%s" class="page-title-action">%s</a>',
		esc_url( trp_families_url() ),
		/* translators: %d: number of suggestions */
		esc_html( $n ? sprintf( __( 'Families (%d to check)', 'troop_press' ), $n ) : __( 'Families', 'troop_press' ) )
	);
}

/**
 * People by id, for showing names.
 *
 * @param int[] $ids People.
 * @return array[] id => row
 */
function trp_families_people( $ids ) {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', (array) $ids ) );
	if ( ! $ids ) {
		return array();
	}
	$out = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	foreach ( $wpdb->get_results( "SELECT id, first_name, last_name, goes_by, member_type, status, family_id FROM {$wpdb->prefix}trp_roster WHERE id IN (" . implode( ',', $ids ) . ')', ARRAY_A ) as $p ) {
		$out[ (int) $p['id'] ] = $p;
	}
	return $out;
}

/**
 * A person as a link to their profile, with scout/adult and inactive.
 *
 * @param array $p Roster row.
 * @return string HTML.
 */
function trp_families_person_html( $p ) {
	$types = array(
		'youth' => __( 'Scout', 'troop_press' ),
	);
	$bits = array( $types[ $p['member_type'] ] ?? ucfirst( (string) $p['member_type'] ) );
	if ( 'active' !== $p['status'] ) {
		$bits[] = __( 'inactive', 'troop_press' );
	}
	return '<a href="' . esc_url( trp_admin_url( 'roster', array( 'action' => 'view', 'id' => (int) $p['id'] ) ) ) . '">' . esc_html( trp_family_name( $p ) ) . '</a> <span class="description">(' . esc_html( implode( ', ', $bits ) ) . ')</span>';
}

function trp_families_render() {
	global $wpdb;
	if ( ! trp_can( 'roster', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$edit     = trp_can( 'roster', 'edit' );
	$personal = trp_can_personal();
	$sugg     = trp_family_suggestions();
	$all      = array();
	foreach ( $sugg as $s ) {
		$all = array_merge( $all, $s['ids'] );
	}
	$people = trp_families_people( $all );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$fam_rows = $wpdb->get_results( "SELECT id, first_name, last_name, goes_by, member_type, status, family_id FROM {$wpdb->prefix}trp_roster WHERE family_id IS NOT NULL ORDER BY last_name, member_type = 'youth' DESC, first_name", ARRAY_A );
	$families = array();
	foreach ( $fam_rows as $p ) {
		$families[ (int) $p['family_id'] ][] = $p;
	}
	?>
	<div class="wrap">
		<p><a href="<?php echo esc_url( trp_admin_url( 'roster' ) ); ?>"><?php esc_html_e( '← Roster', 'troop_press' ); ?></a></p>
		<h1><?php esc_html_e( 'Families', 'troop_press' ); ?></h1>
		<p class="description"><?php esc_html_e( 'Families get one registration link for everyone in them. Each person is in one family at most; change a person\'s family on their Edit form.', 'troop_press' ); ?></p>
		<?php trp_admin_render_notices(); ?>

		<h2>
			<?php
			/* translators: %d: number of suggestions */
			echo esc_html( sprintf( __( 'Suggested (%d)', 'troop_press' ), count( $sugg ) ) );
			?>
		</h2>
		<?php if ( ! $sugg ) : ?>
			<p class="description"><?php esc_html_e( 'Nothing to check: everyone who shares an email address is already in a family together.', 'troop_press' ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'These people share an email address. Make each a family, or dismiss it if they are not one.', 'troop_press' ); ?></p>
			<?php if ( $edit ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 1em">
					<input type="hidden" name="action" value="trp_family_suggestion">
					<input type="hidden" name="do" value="all">
					<?php wp_nonce_field( 'trp_family_suggestion' ); ?>
					<button type="submit" class="button" onclick="return confirm('<?php echo esc_js( __( 'Make every suggestion below a family?', 'troop_press' ) ); ?>');"><?php esc_html_e( 'Make them all families', 'troop_press' ); ?></button>
				</form>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:1000px">
				<thead><tr>
					<th><?php esc_html_e( 'People', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Shared email', 'troop_press' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $sugg as $s ) : ?>
					<tr>
						<td>
							<?php
							$names = array();
							foreach ( $s['ids'] as $id ) {
								if ( isset( $people[ $id ] ) ) {
									$names[] = trp_families_person_html( $people[ $id ] ) . ( $people[ $id ]['family_id'] ? ' <span class="description">' . esc_html__( '[already in a family]', 'troop_press' ) . '</span>' : '' );
								}
							}
							echo implode( '<br>', $names ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
							?>
						</td>
						<td><?php echo $personal ? esc_html( implode( ', ', $s['emails'] ) ) : esc_html__( '(hidden)', 'troop_press' ); ?></td>
						<td>
							<?php if ( $edit ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="trp_family_suggestion">
									<input type="hidden" name="key" value="<?php echo esc_attr( $s['key'] ); ?>">
									<?php wp_nonce_field( 'trp_family_suggestion' ); ?>
									<button type="submit" name="do" value="make" class="button button-primary button-small"><?php esc_html_e( 'Make a family', 'troop_press' ); ?></button>
									<button type="submit" name="do" value="dismiss" class="button button-small"><?php esc_html_e( 'Not a family', 'troop_press' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2>
			<?php
			/* translators: %d: number of families */
			echo esc_html( sprintf( __( 'Families (%d)', 'troop_press' ), count( $families ) ) );
			?>
		</h2>
		<?php if ( ! $families ) : ?>
			<p class="description"><?php esc_html_e( 'None yet.', 'troop_press' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:1000px">
				<tbody>
				<?php foreach ( $families as $members ) : ?>
					<tr><td>
						<?php
						echo implode( ' · ', array_map( 'trp_families_person_html', $members ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
						?>
					</td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/** Make a family from a suggestion, dismiss it, or make them all (admin-post). */
function trp_families_handle_suggestion() {
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_family_suggestion' );
	$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
	$n   = 0;
	foreach ( trp_family_suggestions() as $s ) {
		if ( 'all' !== $do && $s['key'] !== $key ) {
			continue;
		}
		if ( 'dismiss' === $do ) {
			trp_family_dismiss( $s['key'] );
		} elseif ( ! is_wp_error( trp_family_make( $s['ids'] ) ) ) {
			++$n;
		}
	}
	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				/* translators: %d: number of families */
				'html' => esc_html( 'dismiss' === $do ? __( 'Dismissed.', 'troop_press' ) : sprintf( _n( '%d family made.', '%d families made.', $n, 'troop_press' ), $n ) ),
			),
		)
	);
	wp_safe_redirect( trp_families_url() );
	exit;
}
add_action( 'admin_post_trp_family_suggestion', 'trp_families_handle_suggestion' );

/* ----- Roster Edit form ----- */

/**
 * The Family row (from trp_roster_form_rows()).
 *
 * @param int   $id     Person (0 = new).
 * @param array $values Form values.
 */
function trp_family_form_row( $id, $values ) {
	global $wpdb;
	$fid     = $id ? trp_family_of( $id ) : 0;
	$members = array_filter(
		trp_family_members( $fid ),
		function ( $p ) use ( $id ) {
			return (int) $p['id'] !== (int) $id;
		}
	);
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$everyone = $wpdb->get_results( $wpdb->prepare( "SELECT id, first_name, last_name, goes_by, member_type, status, family_id FROM {$wpdb->prefix}trp_roster WHERE id <> %d ORDER BY last_name, first_name", (int) $id ), ARRAY_A );
	?>
	<tr>
		<th scope="row"><label for="trp-family-add"><?php esc_html_e( 'Family', 'troop_press' ); ?></label></th>
		<td>
			<input type="hidden" name="trp_family_on" value="1">
			<?php if ( $members ) : ?>
				<p><?php echo implode( ' · ', array_map( 'trp_families_person_html', $members ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function. ?></p>
				<label><input type="checkbox" name="trp_family_leave" value="1"> <?php esc_html_e( 'Take this person out of the family', 'troop_press' ); ?></label><br>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Not in a family.', 'troop_press' ); ?></p>
			<?php endif; ?>
			<select id="trp-family-add" name="trp_family_with">
				<option value=""><?php echo esc_html( $members ? __( '— Also add someone —', 'troop_press' ) : __( '— Same family as… —', 'troop_press' ) ); ?></option>
				<?php foreach ( $everyone as $p ) : ?>
					<?php
					if ( $fid && (int) $p['family_id'] === $fid ) {
						continue;
					}
					?>
					<option value="<?php echo (int) $p['id']; ?>"><?php echo esc_html( $p['last_name'] . ', ' . ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ( 'youth' === $p['member_type'] ? '' : ' (' . $p['member_type'] . ')' ) . ( 'active' !== $p['status'] ? ' – ' . __( 'inactive', 'troop_press' ) : '' ) . ( $p['family_id'] ? ' – ' . __( 'in a family', 'troop_press' ) : '' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description"><?php esc_html_e( 'Families share one registration link. Choosing someone puts them (and anyone in their family) in the same family as this person.', 'troop_press' ); ?> <a href="<?php echo esc_url( trp_families_url() ); ?>"><?php esc_html_e( 'Families', 'troop_press' ); ?></a></p>
		</td>
	</tr>
	<?php
}

/**
 * Save the Family row (from trp_roster_after_save()).
 *
 * @param int   $id   Person.
 * @param array $data Saved fields.
 * @param array $old  Before.
 * @return array[] Notices.
 */
function trp_family_after_save( $id, $data, $old ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the roster form's nonce was checked.
	if ( empty( $_POST['trp_family_on'] ) ) {
		return array();
	}
	$out = array();
	if ( ! empty( $_POST['trp_family_leave'] ) ) {
		trp_family_leave( $id );
	}
	$with = isset( $_POST['trp_family_with'] ) ? absint( $_POST['trp_family_with'] ) : 0;
	// phpcs:enable
	if ( $with ) {
		$res = trp_family_join( $id, $with );
		if ( is_wp_error( $res ) ) {
			$out[] = array(
				'type' => 'error',
				'html' => esc_html( $res->get_error_message() ),
			);
		}
	}
	return $out;
}
