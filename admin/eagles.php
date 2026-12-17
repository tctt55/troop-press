<?php
/**
 * Eagle Tracker screen (admin.php?page=trp-eagle-tracker): Life scouts on
 * their way to Eagle, and every Eagle on record (includes/eagles.php).
 *
 * Open to TroopPress admins and Eagle Coordinators (trp_eagles capability).
 * Coordinators edit milestones, photos and notes; roster data (names, date of
 * birth, school) is changed on the roster, which only admins can open.
 * Importing a CSV and deleting rows are for admins.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_EAGLE_PAGE', 'trp-eagle-tracker' );

/**
 * @param array $args Query args.
 * @return string
 */
function trp_eagle_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . TRP_EAGLE_PAGE ) );
}

/**
 * Under the TroopPress menu. Eagle Coordinators cannot open the other
 * TroopPress pages, so WordPress shows them a TroopPress menu holding only
 * this page.
 */
function trp_eagle_menu() {
	// Was its own top-level menu:
	// add_menu_page( __( 'Eagle Tracker', 'troop_press' ), __( 'Eagle Tracker', 'troop_press' ), TRP_EAGLE_CAP, TRP_EAGLE_PAGE, 'trp_eagle_render_page', 'dashicons-awards', 27 );
	add_submenu_page(
		'trp-' . key( trp_admin_entities() ),
		__( 'Eagle Tracker', 'troop_press' ),
		__( 'Eagle Tracker', 'troop_press' ),
		TRP_EAGLE_CAP,
		TRP_EAGLE_PAGE,
		'trp_eagle_render_page'
	);
}
add_action( 'admin_menu', 'trp_eagle_menu', 20 );

/** Put "Eagle Tracker" directly under "Roster" in the TroopPress menu. */
function trp_eagle_menu_order() {
	global $submenu;
	$parent = 'trp-' . key( trp_admin_entities() );
	if ( empty( $submenu[ $parent ] ) ) {
		return;
	}
	$items = array_values( $submenu[ $parent ] );
	$slugs = wp_list_pluck( $items, 2 );
	$from  = array_search( TRP_EAGLE_PAGE, $slugs, true );
	$after = array_search( 'trp-roster', $slugs, true );
	if ( false === $from || false === $after ) {
		return;
	}
	$item = array_splice( $items, $from, 1 );
	if ( $from < $after ) {
		--$after;
	}
	array_splice( $items, $after + 1, 0, $item );
	$submenu[ $parent ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
}
add_action( 'admin_menu', 'trp_eagle_menu_order', 100 );

/** Short date for the table, or ''. */
function trp_eagle_short_date( $date ) {
	return $date && '0000-00-00' !== $date ? date_i18n( 'n/j/y', strtotime( $date ) ) : '';
}

/**
 * Sort rows.
 *
 * @param array  $rows Rows from trp_eagle_rows().
 * @param string $by   Sort key.
 * @return array
 */
function trp_eagle_sort( $rows, $by ) {
	$name = function ( $a, $b ) {
		return strcasecmp( $a['last_name'] . ' ' . $a['first_name'], $b['last_name'] . ' ' . $b['first_name'] );
	};
	// Dates: blanks last. $dir 1 = oldest first, -1 = newest first.
	$date = function ( $field, $dir ) use ( $name ) {
		return function ( $a, $b ) use ( $field, $dir, $name ) {
			$x = (string) $a[ $field ];
			$y = (string) $b[ $field ];
			if ( $x === $y ) {
				return $name( $a, $b );
			}
			if ( '' === $x ) {
				return 1;
			}
			if ( '' === $y ) {
				return -1;
			}
			return $dir * strcmp( $x, $y );
		};
	};
	switch ( $by ) {
		case 'name':
			$cmp = $name;
			break;
		case 'dob':
			$cmp = $date( 'dob', 1 );
			break;
		case 'life':
			$cmp = $date( 'life_bor', -1 );
			break;
		case 'bor':
			$cmp = $date( 'eagle_bor', -1 );
			break;
		case 'coh':
			$cmp = $date( 'coh_date', -1 );
			break;
		case 'class':
			$cmp = $date( 'hs_class', 1 );
			break;
		case 'status':
			$cmp = function ( $a, $b ) use ( $date ) {
				return $b['status'] - $a['status'] ? $b['status'] - $a['status'] : $date( 'last_action', -1 )( $a, $b );
			};
			break;
		default:
			$cmp = $date( 'last_action', -1 );
	}
	usort( $rows, $cmp );
	return $rows;
}

/** @return array Sort key => label. */
function trp_eagle_sorts() {
	return array(
		'action' => __( 'Last action date', 'troop_press' ),
		'status' => __( 'Status', 'troop_press' ),
		'name'   => __( 'Last name', 'troop_press' ),
		'dob'    => __( 'Date of birth', 'troop_press' ),
		'life'   => __( 'Life BOR', 'troop_press' ),
		'bor'    => __( 'Eagle BOR', 'troop_press' ),
		'coh'    => __( 'COH date', 'troop_press' ),
		'class'  => __( 'HS class year', 'troop_press' ),
	);
}

/**
 * Date of birth cell: color by time left before the 18th birthday, for
 * scouts whose application is not in yet.
 *
 * @param array $e Row.
 * @return string HTML.
 */
function trp_eagle_dob_cell( $e ) {
	if ( ! $e['dob'] ) {
		return '';
	}
	$today = trp_eagle_today();
	$t18   = gmdate( 'Y-m-d', strtotime( $e['dob'] . ' +18 years UTC' ) );
	$class = '';
	$tip   = '';
	if ( ! $e['is_archived'] && $e['status'] >= 0 && $e['status'] < 4 ) {
		$days = (int) round( ( strtotime( $t18 ) - strtotime( $today ) ) / DAY_IN_SECONDS );
		if ( $days < 0 ) {
			$class = 'is-over';
		} elseif ( $days < 183 ) {
			$class = 'is-red';
		} elseif ( $days < 365 ) {
			$class = 'is-orange';
		} elseif ( $days < 730 ) {
			$class = 'is-yellow';
		}
		/* translators: %s: date */
		$tip = sprintf( $days < 0 ? __( 'Turned 18 on %s', 'troop_press' ) : __( 'Turns 18 on %s', 'troop_press' ), date_i18n( 'M j, Y', strtotime( $t18 ) ) );
	}
	$age = (int) floor( ( strtotime( $today ) - strtotime( $e['dob'] ) ) / ( 365.2425 * DAY_IN_SECONDS ) );
	return '<span class="trp-eg-dob ' . esc_attr( $class ) . '" title="' . esc_attr( $tip ) . '">' . esc_html( trp_eagle_short_date( $e['dob'] ) ) . ( $age >= 0 && $age < 30 ? ' <small>' . esc_html( $age ) . '</small>' : '' ) . '</span>';
}

/**
 * Life BOR cell: orange while it is less than the time required as a Life
 * Scout (6 months) before the Eagle board, for scouts still working on Eagle.
 *
 * @param array      $e    Row.
 * @param array|null $prog From trp_eagle_progress() (roster scouts), or null.
 * @return string HTML.
 */
function trp_eagle_life_cell( $e, $prog ) {
	if ( ! $e['life_bor'] ) {
		return '';
	}
	$date = esc_html( trp_eagle_short_date( $e['life_bor'] ) );
	if ( $e['is_archived'] || $e['status'] < 0 || $e['status'] >= 5 ) {
		return $date; // Eagle board passed (or Life for Life / archived): no longer counting.
	}
	if ( $prog ) {
		$months = (float) $prog['months'];
		$need   = (int) $prog['months_need'];
	} else {
		// $months = ( strtotime( trp_eagle_today() ) - strtotime( $e['life_bor'] ) ) / ( 30.436875 * DAY_IN_SECONDS );
		$months = trp_timeline_months( $e['life_bor'], trp_eagle_today() ); // Calendar months.
		$need   = 6;
	}
	if ( $months >= $need ) {
		return $date;
	}
	$six = gmdate( 'Y-m-d', strtotime( $e['life_bor'] . ' +' . $need . ' months UTC' ) );
	/* translators: 1: months as Life, 2: months needed, 3: date */
	$tip = sprintf( __( '%1$s of %2$d months as a Life Scout. The Eagle board can be on or after %3$s.', 'troop_press' ), number_format_i18n( max( 0, $months ), 1 ), $need, date_i18n( 'M j, Y', strtotime( $six ) ) );
	return '<span class="trp-eg-life is-new" title="' . esc_attr( $tip ) . '">' . $date . ' <small>' . esc_html( sprintf( /* translators: %s: months */ __( '%s mo', 'troop_press' ), number_format_i18n( max( 0, $months ), 1 ) ) ) . '</small></span>';
}

/** Page router. */
function trp_eagle_render_page() {
	if ( ! trp_can_eagles() ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to see the Eagle Tracker.', 'troop_press' ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
	$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	// phpcs:enable
	echo '<div class="wrap trp-eg">';
	trp_eagle_styles();
	if ( 'edit' === $action || 'new' === $action ) {
		trp_eagle_render_form( 'edit' === $action ? $id : 0 );
	} elseif ( 'import' === $action && current_user_can( trp_admin_capability() ) ) {
		trp_eagle_render_import();
	} else {
		trp_eagle_render_list();
	}
	echo '</div>';
}

/** Notices passed back in the URL after a save, delete or import. */
function trp_eagle_notices() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$msg = isset( $_GET['trp_msg'] ) ? sanitize_key( wp_unslash( $_GET['trp_msg'] ) ) : '';
	// phpcs:enable
	$texts = array(
		'saved'   => __( 'Saved.', 'troop_press' ),
		'deleted' => __( 'Deleted.', 'troop_press' ),
		'photo'   => __( 'Saved, but the photo could not be uploaded:', 'troop_press' ),
	);
	if ( isset( $texts[ $msg ] ) ) {
		$extra = get_transient( 'trp_eagle_msg_' . get_current_user_id() );
		delete_transient( 'trp_eagle_msg_' . get_current_user_id() );
		$type = 'photo' === $msg ? 'warning' : 'success';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $texts[ $msg ] . ( $extra && 'photo' === $msg ? ' ' . $extra : '' ) ) . '</p></div>';
	}
	if ( 'imported' === $msg ) {
		$report = get_transient( 'trp_eagle_msg_' . get_current_user_id() );
		delete_transient( 'trp_eagle_msg_' . get_current_user_id() );
		if ( is_array( $report ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
				sprintf(
					/* translators: 1: added, 2: updated, 3: linked to roster */
					__( 'Import done: %1$d added, %2$d updated, %3$d matched to roster scouts.', 'troop_press' ),
					$report['added'],
					$report['updated'],
					$report['linked']
				)
			) . '</p>';
			if ( $report['skipped'] ) {
				echo '<p>' . esc_html__( 'Skipped (no first or last name):', 'troop_press' ) . ' ' . esc_html( implode( ', ', array_slice( $report['skipped'], 0, 50 ) ) ) . '</p>';
			}
			echo '</div>';
		}
	}
}

/** The list. */
function trp_eagle_render_list() {
	trp_eagle_sync();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'active';
	$sort  = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'action';
	$q     = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable
	$views = array(
		'active'   => __( 'Active', 'troop_press' ),
		'archived' => __( 'Archived', 'troop_press' ),
		'all'      => __( 'All', 'troop_press' ),
	);
	$view  = isset( $views[ $view ] ) ? $view : 'active';
	$sort  = isset( trp_eagle_sorts()[ $sort ] ) ? $sort : 'action';
	$admin = current_user_can( trp_admin_capability() );

	$all    = trp_eagle_rows();
	$counts = array(
		'active'   => 0,
		'archived' => 0,
		'all'      => count( $all ),
	);
	foreach ( $all as $e ) {
		++$counts[ $e['is_archived'] ? 'archived' : 'active' ];
	}
	$rows = array();
	$qk   = strtolower( $q );
	foreach ( $all as $e ) {
		if ( ( 'active' === $view && $e['is_archived'] ) || ( 'archived' === $view && ! $e['is_archived'] ) ) {
			continue;
		}
		if ( '' !== $qk ) {
			$hay = strtolower( implode( ' ', array( $e['first_name'], $e['middle_name'], $e['last_name'], $e['suffix'], $e['goes_by'], $e['bsa_id'], $e['high_school'], $e['hs_class'], $e['unit'], $e['eagle_year'] ) ) );
			if ( false === strpos( $hay, $qk ) ) {
				continue;
			}
		}
		$rows[] = $e;
	}
	$rows  = trp_eagle_sort( $rows, $sort );
	$per   = 150;
	$total = count( $rows );
	$pages = max( 1, (int) ceil( $total / $per ) );
	$paged = min( $paged, $pages );
	$rows  = array_slice( $rows, ( $paged - 1 ) * $per, $per );

	$statuses = trp_eagle_statuses();
	$today    = trp_eagle_today();
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Eagle Tracker', 'troop_press' ); ?></h1>
	<a href="<?php echo esc_url( trp_eagle_url( array( 'action' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add Eagle', 'troop_press' ); ?></a>
	<?php if ( $admin ) : ?>
		<a href="<?php echo esc_url( trp_eagle_url( array( 'action' => 'import' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Import CSV', 'troop_press' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">
	<?php trp_eagle_notices(); ?>

	<ul class="subsubsub">
		<?php
		$links = array();
		foreach ( $views as $k => $label ) {
			$links[] = '<li><a href="' . esc_url( trp_eagle_url( array( 'view' => $k, 'sort' => $sort ) ) ) . '"' . ( $k === $view ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . (int) $counts[ $k ] . ')</span></a>';
		}
		echo implode( ' |</li>', $links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		?>
	</ul>
	<form method="get" class="trp-eg-tools">
		<input type="hidden" name="page" value="<?php echo esc_attr( TRP_EAGLE_PAGE ); ?>">
		<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
		<label for="trp-eg-sort"><?php esc_html_e( 'Sort by', 'troop_press' ); ?></label>
		<select id="trp-eg-sort" name="sort" onchange="this.form.submit()">
			<?php foreach ( trp_eagle_sorts() as $k => $label ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $sort, $k ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<input type="search" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Name, school, class, BSA ID…', 'troop_press' ); ?>">
		<?php submit_button( __( 'Search', 'troop_press' ), '', '', false ); ?>
		<button type="button" class="button-link trp-eg-more-all" aria-expanded="false"><?php esc_html_e( 'Show details for everyone', 'troop_press' ); ?></button>
	</form>

	<div class="trp-eg-scrollbox">
	<div class="trp-eg-scroll">
	<?php // <table class="widefat striped trp-eg-table"> Striped by hand: each person is two rows (the second is the details). ?>
	<table class="widefat trp-eg-table">
		<thead>
			<tr>
				<th class="c-status"><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
				<th class="c-name"><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
				<?php /* <th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th> Moved to the details row. */ ?>
				<th><?php esc_html_e( 'DOB', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Class', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Life BOR', 'troop_press' ); ?></th>
				<th title="<?php esc_attr_e( 'Campouts since the Life board (Eagle req. 1, active participation), from attendance', 'troop_press' ); ?>"><?php esc_html_e( 'Active', 'troop_press' ); ?></th>
				<th title="<?php esc_attr_e( 'Months in a position of responsibility since the Life board, from POR records', 'troop_press' ); ?>"><?php esc_html_e( 'POR', 'troop_press' ); ?></th>
				<?php
				/*
				Moved to the details row under each person:
				<th title="<?php esc_attr_e( 'Project approved by T55', 'troop_press' ); ?>"><?php esc_html_e( 'Proj. T55', 'troop_press' ); ?></th>
				<th title="<?php esc_attr_e( 'Project approved by District', 'troop_press' ); ?>"><?php esc_html_e( 'Proj. Dist.', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'SMC', 'troop_press' ); ?></th>
				<th title="<?php esc_attr_e( 'Application received by the T55 Eagle Coordinator', 'troop_press' ); ?>"><?php esc_html_e( 'App rcvd', 'troop_press' ); ?></th>
				<th title="<?php esc_attr_e( 'Application submitted', 'troop_press' ); ?>"><?php esc_html_e( 'App sub.', 'troop_press' ); ?></th>
				*/
				?>
				<th><?php esc_html_e( 'Eagle BOR', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'COH', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Email', 'troop_press' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="10"><?php esc_html_e( 'No one here yet. Scouts appear once the rank history shows Life.', 'troop_press' ); ?></td></tr>
		<?php endif; ?>
		<?php
		$stripe = 0;
		foreach ( $rows as $e ) :
			++$stripe;
			$edit  = trp_eagle_url( array( 'action' => 'edit', 'id' => (int) $e['id'] ) );
			$link  = $admin && $e['roster_id'] ? trp_profile_url( (int) $e['roster_id'] ) : $edit;
			$photo = trp_eagle_photo( $e );
			$prog  = null;
			if ( $e['roster_id'] && $e['life_bor'] && $e['status'] >= 0 && ! $e['is_archived'] ) {
				$to   = $e['eagle_bor'] && $e['eagle_bor'] < $today ? $e['eagle_bor'] : $today;
				$prog = trp_eagle_progress( (int) $e['roster_id'], $e['life_bor'], $to );
			}
			$email = trp_eagle_email( $e );
			?>
			<?php /* <tr class="st-<?php echo esc_attr( (int) $e['status'] ); ?>"> */ ?>
			<tr class="st-<?php echo esc_attr( (int) $e['status'] ); ?><?php echo $stripe % 2 ? ' is-odd' : ''; ?>">
				<td class="c-status"><span class="trp-eg-st st-<?php echo esc_attr( (int) $e['status'] ); ?>" title="<?php echo esc_attr( $statuses[ $e['status'] ] ); ?>"><b><?php echo esc_html( $e['status'] ); ?></b> <?php echo esc_html( $statuses[ $e['status'] ] ); ?></span></td>
				<td class="c-name">
					<span class="trp-eg-who">
						<?php if ( $photo ) : ?>
							<img src="<?php echo esc_url( $photo ); ?>" alt="" loading="lazy">
						<?php else : ?>
							<span class="trp-eg-nophoto" aria-hidden="true"></span>
						<?php endif; ?>
						<span>
							<a href="<?php echo esc_url( $link ); ?>"><strong><?php echo esc_html( trim( $e['last_name'] . ', ' . $e['first_name'] . ' ' . $e['middle_name'] . ' ' . $e['suffix'] ) ); ?></strong></a>
							<?php if ( $e['goes_by'] ) : ?>
								<small>(<?php echo esc_html( $e['goes_by'] ); ?>)</small>
							<?php endif; ?>
							<span class="trp-eg-acts">
								<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'troop_press' ); ?></a>
								· <button type="button" class="button-link trp-eg-more-btn" aria-expanded="false" aria-controls="trp-eg-more-<?php echo (int) $e['id']; ?>"><?php esc_html_e( 'Details', 'troop_press' ); ?></button>
								<?php if ( ! $e['roster_id'] ) : ?>
									· <span class="trp-eg-muted"><?php echo esc_html( $e['unit'] ? $e['unit'] : __( 'not on roster', 'troop_press' ) ); ?></span>
								<?php endif; ?>
							</span>
						</span>
					</span>
				</td>
				<?php /* <td><?php echo esc_html( $e['bsa_id'] ); ?></td> Moved to the details row. */ ?>
				<td><?php echo trp_eagle_dob_cell( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<td><?php echo esc_html( $e['hs_class'] ); ?><?php echo $e['high_school'] ? '<br><small class="trp-eg-muted">' . esc_html( $e['high_school'] ) . '</small>' : ''; ?></td>
				<?php /* <td><?php echo esc_html( trp_eagle_short_date( $e['life_bor'] ) ); ?></td> */ ?>
				<td><?php echo trp_eagle_life_cell( $e, $prog ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<?php if ( $prog ) : ?>
					<?php
					$c_ok = $prog['camps'] >= $prog['camps_need'];
					$m_ok = $prog['months'] >= $prog['months_need'];
					$p_ok = $prog['por'] >= $prog['por_need'];
					/* translators: 1: months active as Life, 2: needed */
					$c_tip = sprintf( __( 'Campouts since Life BOR. %1$s of %2$d months as Life.', 'troop_press' ), number_format_i18n( $prog['months'], 1 ), $prog['months_need'] );
					?>
					<td><span class="trp-eg-req <?php echo $c_ok && $m_ok ? 'is-ok' : 'is-short'; ?>" title="<?php echo esc_attr( $c_tip ); ?>">
						<?php
						/* translators: 1: campouts, 2: needed */
						echo esc_html( sprintf( __( '%1$d of %2$d', 'troop_press' ), $prog['camps'], $prog['camps_need'] ) ) . ( $c_ok && $m_ok ? ' ✓' : '' );
						?>
					</span></td>
					<td><span class="trp-eg-req <?php echo $p_ok ? 'is-ok' : 'is-short'; ?>" title="<?php esc_attr_e( 'Months in a position of responsibility since Life BOR', 'troop_press' ); ?>">
						<?php
						/* translators: 1: months, 2: needed */
						echo esc_html( sprintf( __( '%1$s of %2$d mo', 'troop_press' ), number_format_i18n( $prog['por'], 1 ), $prog['por_need'] ) ) . ( $p_ok ? ' ✓' : '' );
						?>
					</span></td>
				<?php else : ?>
					<td></td><td></td>
				<?php endif; ?>
				<?php
				/*
				Moved to the details row:
				<?php foreach ( array( 'project_t55', 'project_district', 'smc_date', 'app_received', 'app_submitted' ) as $f ) : ?>
					<td><?php echo esc_html( trp_eagle_short_date( $e[ $f ] ) ); ?></td>
				<?php endforeach; ?>
				*/
				?>
				<td><?php echo esc_html( $e['eagle_bor'] ? trp_eagle_short_date( $e['eagle_bor'] ) : ( $e['eagle_year'] ? $e['eagle_year'] : '' ) ); ?></td>
				<td><?php echo $e['skip_coh'] ? '<span class="trp-eg-muted">' . esc_html__( 'skipped', 'troop_press' ) . '</span>' : esc_html( trp_eagle_short_date( $e['coh_date'] ) ); ?></td>
				<td class="c-email"><?php echo $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : ''; ?></td>
			</tr>
			<?php // Details: the columns nobody sorts by, shown with the person's Details link. ?>
			<tr class="trp-eg-more<?php echo $stripe % 2 ? ' is-odd' : ''; ?>" id="trp-eg-more-<?php echo (int) $e['id']; ?>" hidden>
				<td></td>
				<td colspan="9">
					<dl class="trp-eg-details">
						<?php
						$details = array(
							__( 'BSA ID', 'troop_press' )                        => (string) $e['bsa_id'],
							__( 'Project approved by T55', 'troop_press' )       => trp_eagle_short_date( $e['project_t55'] ),
							__( 'Project approved by District', 'troop_press' )  => trp_eagle_short_date( $e['project_district'] ),
							__( 'SMC', 'troop_press' )                           => trp_eagle_short_date( $e['smc_date'] ),
							__( 'Application received', 'troop_press' )          => trp_eagle_short_date( $e['app_received'] ),
							__( 'Application submitted', 'troop_press' )         => trp_eagle_short_date( $e['app_submitted'] ),
						);
						foreach ( $details as $label => $value ) :
							?>
							<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo '' !== $value ? esc_html( $value ) : '<span class="trp-eg-muted">—</span>'; ?></dd></div>
						<?php endforeach; ?>
					</dl>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<?php // Copy of the horizontal scrollbar pinned to the bottom of the window, so it is reachable without scrolling to the end of the list. ?>
	<div class="trp-eg-hbar" aria-hidden="true"><div></div></div>
	</div>
	<?php if ( $pages > 1 ) : ?>
		<p class="trp-eg-pages">
			<?php
			for ( $i = 1; $i <= $pages; $i++ ) {
				$url = trp_eagle_url( array( 'view' => $view, 'sort' => $sort, 's' => $q, 'paged' => $i ) );
				echo $i === $paged ? '<span class="button button-primary">' . (int) $i . '</span> ' : '<a class="button" href="' . esc_url( $url ) . '">' . (int) $i . '</a> ';
			}
			?>
		</p>
	<?php endif; ?>
	<script>
	( function () {
		var table = document.querySelector( ".trp-eg-table" ), all = document.querySelector( ".trp-eg-more-all" );
		if ( ! table ) { return; }
		function set( btn, open ) {
			var row = document.getElementById( btn.getAttribute( "aria-controls" ) );
			if ( row ) { row.hidden = ! open; }
			btn.setAttribute( "aria-expanded", open ? "true" : "false" );
			btn.classList.toggle( "is-open", open );
		}
		table.addEventListener( "click", function ( e ) {
			var btn = e.target.closest( ".trp-eg-more-btn" );
			if ( btn ) { set( btn, btn.getAttribute( "aria-expanded" ) !== "true" ); }
		} );
		if ( all ) {
			all.addEventListener( "click", function () {
				var open = all.getAttribute( "aria-expanded" ) !== "true";
				table.querySelectorAll( ".trp-eg-more-btn" ).forEach( function ( b ) { set( b, open ); } );
				all.setAttribute( "aria-expanded", open ? "true" : "false" );
				all.textContent = open ? <?php echo wp_json_encode( __( 'Hide details', 'troop_press' ) ); ?> : <?php echo wp_json_encode( __( 'Show details for everyone', 'troop_press' ) ); ?>;
			} );
		}
		// Pinned horizontal scrollbar, kept in step with the table.
		var box = document.querySelector( ".trp-eg-scroll" ), bar = document.querySelector( ".trp-eg-hbar" );
		if ( box && bar ) {
			var size = function () {
				bar.firstElementChild.style.width = box.scrollWidth + "px";
				bar.classList.toggle( "is-needed", box.scrollWidth > box.clientWidth + 1 );
				bar.scrollLeft = box.scrollLeft;
			};
			var follow = function ( from, to ) {
				from.addEventListener( "scroll", function () {
					if ( Math.abs( to.scrollLeft - from.scrollLeft ) > 1 ) { to.scrollLeft = from.scrollLeft; }
				} );
			};
			follow( box, bar );
			follow( bar, box );
			window.addEventListener( "resize", size );
			if ( window.ResizeObserver ) { new ResizeObserver( size ).observe( table ); }
			size();
		}
	} )();
	</script>
	<p class="trp-eg-legend">
		<span class="trp-eg-life is-new">&nbsp;</span> <?php esc_html_e( 'Life BOR under 6 months ago', 'troop_press' ); ?> ·
		<span class="trp-eg-dob is-red">&nbsp;</span> <?php esc_html_e( 'turns 18 within 6 months', 'troop_press' ); ?>
		<span class="trp-eg-dob is-orange">&nbsp;</span> <?php esc_html_e( 'within a year', 'troop_press' ); ?>
		<span class="trp-eg-dob is-yellow">&nbsp;</span> <?php esc_html_e( 'within 2 years', 'troop_press' ); ?>
		<span class="trp-eg-dob is-over">&nbsp;</span> <?php esc_html_e( 'already 18 (application not submitted)', 'troop_press' ); ?>
		· <?php esc_html_e( 'Active and POR are counted from attendance and POR records, from the Life board to the Eagle board (or today).', 'troop_press' ); ?>
	</p>
	<?php
}

/**
 * Add / edit form.
 *
 * @param int $id Row ID (0 for new).
 */
function trp_eagle_render_form( $id ) {
	$admin = current_user_can( trp_admin_capability() );
	$e     = $id ? trp_eagle_row( $id ) : null;
	if ( $id && ! $e ) {
		echo '<h1>' . esc_html__( 'Eagle Tracker', 'troop_press' ) . '</h1><div class="notice notice-error"><p>' . esc_html__( 'Record not found. It may have been deleted.', 'troop_press' ) . '</p></div>';
		return;
	}
	if ( ! $e ) {
		$e = array_fill_keys( array( 'id', 'roster_id', 'bsa_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'goes_by', 'dob', 'high_school', 'hs_class', 'life_bor', 'project_t55', 'project_district', 'smc_date', 'app_received', 'app_submitted', 'eagle_bor', 'eagle_year', 'coh_date', 'photo_id', 'photo_url', 'deceased', 'notes', 'archived' ), null );
		$e = array_merge(
			$e,
			array(
				'unit'          => trp_eagle_default_unit(),
				'skip_coh'      => 0,
				'have_portrait' => 0,
				'life_for_life' => 0,
				'status'        => 0,
				'is_archived'   => false,
			)
		);
	}
	$linked   = ! empty( $e['roster_id'] );
	$statuses = trp_eagle_statuses();
	$photo    = trp_eagle_photo( $e, 'medium' );
	$text     = function ( $name, $label, $attrs = '' ) use ( $e ) {
		echo '<tr><th scope="row"><label for="trp-eg-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="regular-text" id="trp-eg-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $e[ $name ] ) . '" ' . $attrs . '></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is fixed text.
	};
	$date     = function ( $name, $label, $note = '' ) use ( $e ) {
		echo '<tr><th scope="row"><label for="trp-eg-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="date" id="trp-eg-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $e[ $name ] ) . '">' . ( $note ? '<p class="description">' . esc_html( $note ) . '</p>' : '' ) . '</td></tr>';
	};
	?>
	<h1><?php echo esc_html( $id ? trp_eagle_full_name( $e ) : __( 'Add Eagle', 'troop_press' ) ); ?></h1>
	<p><a href="<?php echo esc_url( trp_eagle_url() ); ?>"><?php esc_html_e( '← Eagle Tracker', 'troop_press' ); ?></a>
		<?php if ( $linked && $admin ) : ?>
			· <a href="<?php echo esc_url( trp_profile_url( (int) $e['roster_id'] ) ); ?>"><?php esc_html_e( 'Roster profile', 'troop_press' ); ?></a>
		<?php endif; ?>
	</p>
	<?php trp_eagle_notices(); ?>
	<?php if ( $id ) : ?>
		<p><span class="trp-eg-st st-<?php echo esc_attr( (int) $e['status'] ); ?>"><b><?php echo esc_html( $e['status'] ); ?></b> <?php echo esc_html( $statuses[ $e['status'] ] ); ?></span>
			<?php echo $e['is_archived'] ? ' <span class="trp-eg-muted">' . esc_html__( '(archived)', 'troop_press' ) . '</span>' : ''; ?></p>
	<?php endif; ?>

	<?php // <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ? >" enctype="multipart/form-data" class="trp-eg-form"> ?>
	<?php // action and id in the URL too: a post over the server's limit arrives with no fields, and this still finds the handler. ?>
	<form method="post" action="<?php echo esc_url( add_query_arg( array( 'action' => 'trp_eagle_save', 'id' => (int) $id ), admin_url( 'admin-post.php' ) ) ); ?>" enctype="multipart/form-data" class="trp-eg-form">
		<input type="hidden" name="action" value="trp_eagle_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( (int) $id ); ?>">
		<?php wp_nonce_field( 'trp_eagle_save_' . (int) $id ); ?>

		<h2><?php esc_html_e( 'Scout', 'troop_press' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php if ( $linked ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'From the roster', 'troop_press' ); ?></th><td>
					<strong><?php echo esc_html( trp_eagle_full_name( $e ) ); ?></strong><?php echo $e['goes_by'] ? ' (' . esc_html( $e['goes_by'] ) . ')' : ''; ?><br>
					<?php
					$bits = array_filter(
						array(
							$e['bsa_id'] ? __( 'BSA ID', 'troop_press' ) . ' ' . $e['bsa_id'] : '',
							$e['dob'] ? __( 'Born', 'troop_press' ) . ' ' . trp_profile_date( $e['dob'] ) : '',
							trim( $e['high_school'] . ' ' . $e['hs_class'] ),
						)
					);
					echo esc_html( implode( ' · ', $bits ) );
					?>
					<p class="description"><?php echo esc_html( $admin ? __( 'Names, date of birth, school and class come from the roster: change them on the roster profile.', 'troop_press' ) : __( 'Names, date of birth, school and class come from the roster. Ask a TroopPress admin to change them.', 'troop_press' ) ); ?></p>
				</td></tr>
			<?php else : ?>
				<?php
				$text( 'first_name', __( 'First name', 'troop_press' ), 'required maxlength="100"' );
				$text( 'middle_name', __( 'Middle name', 'troop_press' ), 'maxlength="100"' );
				$text( 'last_name', __( 'Last name', 'troop_press' ), 'required maxlength="100"' );
				$text( 'suffix', __( 'Suffix', 'troop_press' ), 'maxlength="15"' );
				$text( 'goes_by', __( 'Goes by', 'troop_press' ), 'maxlength="45"' );
				$text( 'bsa_id', __( 'BSA ID', 'troop_press' ), 'inputmode="numeric" maxlength="11"' );
				$date( 'dob', __( 'Date of birth', 'troop_press' ) );
				$text( 'high_school', __( 'High school', 'troop_press' ), 'maxlength="150"' );
				$text( 'hs_class', __( 'HS class year', 'troop_press' ), 'inputmode="numeric" maxlength="4"' );
				?>
			<?php endif; ?>
			<?php $text( 'unit', __( 'Unit', 'troop_press' ), 'maxlength="50"' ); ?>
			<?php if ( $admin ) : ?>
				<tr><th scope="row"><label for="trp-eg-roster"><?php esc_html_e( 'Roster scout', 'troop_press' ); ?></label></th><td>
					<select id="trp-eg-roster" name="roster_id">
						<option value="0"><?php esc_html_e( '— Not on the roster —', 'troop_press' ); ?></option>
						<?php
						foreach ( trp_eagle_roster( false ) as $rid => $r ) {
							printf( '<option value="%d"%s>%s</option>', (int) $rid, selected( (int) $e['roster_id'], (int) $rid, false ), esc_html( $r['last_name'] . ', ' . $r['first_name'] . ( $r['grad_year'] ? ' (' . $r['grad_year'] . ')' : '' ) ) );
						}
						?>
					</select>
					<p class="description"><?php esc_html_e( 'Scouts are matched automatically. Change this only to fix a wrong match.', 'troop_press' ); ?></p>
				</td></tr>
			<?php endif; ?>
		</table>

		<h2><?php esc_html_e( 'Milestones', 'troop_press' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php
			$from_ranks = $linked ? __( 'Also saved to the rank history.', 'troop_press' ) : '';
			$date( 'life_bor', __( 'Life BOR', 'troop_press' ), $from_ranks );
			$date( 'project_t55', __( 'Project approved by T55', 'troop_press' ) );
			$date( 'project_district', __( 'Project approved by District', 'troop_press' ) );
			$date( 'smc_date', __( 'Eagle SMC', 'troop_press' ) );
			$date( 'app_received', __( 'Application received by T55 Eagle Coordinator', 'troop_press' ) );
			$date( 'app_submitted', __( 'Application submitted', 'troop_press' ) );
			$date( 'eagle_bor', __( 'Eagle BOR', 'troop_press' ), $from_ranks );
			if ( ! $linked ) {
				$text( 'eagle_year', __( 'Eagle year (if the date is not known)', 'troop_press' ), 'inputmode="numeric" maxlength="4"' );
			}
			$date( 'coh_date', __( 'Eagle COH', 'troop_press' ) );
			?>
			<tr><th scope="row"><?php esc_html_e( 'Options', 'troop_press' ); ?></th><td>
				<label><input type="checkbox" name="skip_coh" value="1" <?php checked( (int) $e['skip_coh'], 1 ); ?>> <?php esc_html_e( 'No Court of Honor (skipped)', 'troop_press' ); ?></label><br>
				<label><input type="checkbox" name="life_for_life" value="1" <?php checked( (int) $e['life_for_life'], 1 ); ?>> <?php esc_html_e( 'Life for Life (will not finish Eagle)', 'troop_press' ); ?></label>
			</td></tr>
			<tr><th scope="row"><label for="trp-eg-archived"><?php esc_html_e( 'Archive', 'troop_press' ); ?></label></th><td>
				<?php $arch = null === $e['archived'] || '' === $e['archived'] ? 'auto' : ( (int) $e['archived'] ? '1' : '0' ); ?>
				<select id="trp-eg-archived" name="archived">
					<option value="auto" <?php selected( $arch, 'auto' ); ?>><?php esc_html_e( 'Automatic', 'troop_press' ); ?></option>
					<option value="1" <?php selected( $arch, '1' ); ?>><?php esc_html_e( 'Archived', 'troop_press' ); ?></option>
					<option value="0" <?php selected( $arch, '0' ); ?>><?php esc_html_e( 'Not archived', 'troop_press' ); ?></option>
				</select>
				<p class="description">
					<?php
					echo esc_html(
						$e['hs_class']
							/* translators: %s: date */
							? sprintf( __( 'Automatic: archived on graduation, %s (June 1 of the class year).', 'troop_press' ), date_i18n( 'M j, Y', strtotime( trp_eagle_grad_date( $e['hs_class'] ) ) ) )
							: __( 'Automatic: archived on June 1 of the HS class year. No class year is set, so this stays active until one is.', 'troop_press' )
					);
					?>
				</p>
			</td></tr>
		</table>

		<h2><?php esc_html_e( 'Eagles\' Nest', 'troop_press' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Photo', 'troop_press' ); ?></th><td>
				<?php if ( $photo ) : ?>
					<img src="<?php echo esc_url( $photo ); ?>" alt="" class="trp-eg-photo"><br>
					<label><input type="checkbox" name="remove_photo" value="1"> <?php esc_html_e( 'Remove photo', 'troop_press' ); ?></label><br>
				<?php endif; ?>
				<input type="file" name="photo" id="trp-eg-photo-file" accept="image/jpeg,image/png,image/webp,image/gif" data-max="<?php echo (int) wp_max_upload_size(); ?>">
				<?php // Smaller copies made in the browser (1200px and 300px), so the server never resizes the full photo. ?>
				<input type="file" name="photo_preview" id="trp-eg-photo-preview" hidden>
				<input type="file" name="photo_thumb" id="trp-eg-photo-thumb" hidden>
				<span class="trp-eg-photo-status" aria-live="polite"></span>
				<p class="description">
					<?php
					/* translators: %s: folder */
					echo esc_html( sprintf( __( 'Saved in %s, named by Eagle date and name.', 'troop_press' ), 'uploads/' . trp_eagle_photo_folder() . '/' ) );
					echo ' ';
					/* translators: %s: size */
					echo esc_html( sprintf( __( 'The full-resolution original is kept as uploaded. Largest this server accepts: %s.', 'troop_press' ), size_format( wp_max_upload_size() ) ) );
					?>
				</p>
				<script>
				( function () {
					var input = document.getElementById( "trp-eg-photo-file" ), status = document.querySelector( ".trp-eg-photo-status" );
					var prev = document.getElementById( "trp-eg-photo-preview" ), thumb = document.getElementById( "trp-eg-photo-thumb" );
					var form = input && input.form, button = form && form.querySelector( "[type=submit]" ), busy = false;
					var text = <?php echo wp_json_encode( array( 'big' => __( 'This photo is %1$s; this server accepts up to %2$s. Please use a smaller copy.', 'troop_press' ), 'busy' => __( 'Preparing preview…', 'troop_press' ), 'ready' => __( 'Ready to save (original kept full size).', 'troop_press' ), 'wait' => __( 'The photo preview is still being prepared. Try again in a moment.', 'troop_press' ) ) ); ?>;
					if ( ! input || ! window.DataTransfer || ! window.HTMLCanvasElement ) { return; }
					function mb( n ) { return ( n / 1048576 ).toFixed( 1 ) + " MB"; }
					function clear() { prev.value = ""; thumb.value = ""; }
					// Decode once (scaled if the browser can), draw at a smaller size, as a JPEG file.
					function copyAt( source, w, h, px, name ) {
						var s = Math.min( 1, px / Math.max( w, h ) ), c = document.createElement( "canvas" );
						c.width = Math.max( 1, Math.round( w * s ) );
						c.height = Math.max( 1, Math.round( h * s ) );
						var g = c.getContext( "2d" );
						g.imageSmoothingQuality = "high";
						g.drawImage( source, 0, 0, c.width, c.height );
						return new Promise( function ( ok ) { c.toBlob( function ( b ) { ok( new File( [ b ], name, { type: "image/jpeg" } ) ); }, "image/jpeg", 0.9 ); } );
					}
					function put( el, file ) { var dt = new DataTransfer(); dt.items.add( file ); el.files = dt.files; }
					input.addEventListener( "change", function () {
						clear();
						var f = input.files && input.files[0];
						status.textContent = "";
						if ( ! f ) { return; }
						if ( +input.dataset.max && f.size > +input.dataset.max ) {
							alert( text.big.replace( "%1$s", mb( f.size ) ).replace( "%2$s", mb( +input.dataset.max ) ) );
							input.value = "";
							return;
						}
						if ( ! window.createImageBitmap ) { return; } // The server will make the copies if it can.
						busy = true;
						status.textContent = " " + text.busy;
						createImageBitmap( f ).then( function ( bmp ) {
							return Promise.all( [ copyAt( bmp, bmp.width, bmp.height, 1200, "preview.jpg" ), copyAt( bmp, bmp.width, bmp.height, 300, "thumb.jpg" ) ] ).then( function ( files ) {
								if ( bmp.close ) { bmp.close(); }
								put( prev, files[0] );
								put( thumb, files[1] );
								status.textContent = " " + text.ready;
							} );
						} ).catch( function () {
							clear(); // Could not read it here (e.g. an unusual format): the server decides.
							status.textContent = "";
						} ).then( function () { busy = false; } );
					} );
					form.addEventListener( "submit", function ( e ) {
						if ( busy ) { e.preventDefault(); alert( text.wait ); }
					} );
				} )();
				</script>
				<label><input type="checkbox" name="have_portrait" value="1" <?php checked( (int) $e['have_portrait'], 1 ); ?>> <?php esc_html_e( 'Portrait taken (framed portrait for the wall)', 'troop_press' ); ?></label>
			</td></tr>
			<?php $text( 'deceased', __( 'Deceased', 'troop_press' ), 'maxlength="10" placeholder="YYYY, YYYY-MM or YYYY-MM-DD"' ); ?>
			<tr><th scope="row"><label for="trp-eg-notes"><?php esc_html_e( 'Notes', 'troop_press' ); ?></label></th><td>
				<textarea id="trp-eg-notes" name="notes" rows="4" class="large-text"><?php echo esc_textarea( (string) $e['notes'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Only seen here, not on the Eagles\' Nest page.', 'troop_press' ); ?></p>
			</td></tr>
		</table>
		<?php submit_button( $id ? __( 'Save', 'troop_press' ) : __( 'Add', 'troop_press' ) ); ?>
	</form>
	<?php if ( $id && $admin && ! $linked ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this record?', 'troop_press' ) ); ?>');">
			<input type="hidden" name="action" value="trp_eagle_delete">
			<input type="hidden" name="id" value="<?php echo esc_attr( (int) $id ); ?>">
			<?php wp_nonce_field( 'trp_eagle_delete_' . (int) $id ); ?>
			<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete this record', 'troop_press' ); ?></button>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * A date from a form or CSV: Y-m-d, "Y-m-d H:i:s.000" or m/d/Y. Else null.
 *
 * @param mixed $v Value.
 * @return string|null
 */
function trp_eagle_parse_date( $v ) {
	$v = trim( (string) $v );
	if ( '' === $v ) {
		return null;
	}
	$y = 0;
	if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m ) ) {
		list( , $y, $mo, $d ) = $m;
	} elseif ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})$#', $v, $m ) ) {
		list( , $mo, $d, $y ) = $m;
		if ( 2 === strlen( $y ) ) {
			$y = ( (int) $y > 50 ? '19' : '20' ) . $y; // 2-digit years: 51–99 are 1900s.
		}
	}
	if ( (int) $y && checkdate( (int) $mo, (int) $d, (int) $y ) ) {
		return sprintf( '%04d-%02d-%02d', $y, $mo, $d );
	}
	return null;
}

/** Save the add / edit form. */
function trp_eagle_handle_save() {
	global $wpdb;
	// Bigger than the server's post_max_size: PHP drops the whole form, nonce and
	// all. (The form's URL carries action and id, so we still get here.)
	if ( empty( $_POST ) && ! empty( $_SERVER['CONTENT_LENGTH'] ) ) {
		$back = isset( $_GET['id'] ) && absint( $_GET['id'] ) ? trp_eagle_url( array( 'action' => 'edit', 'id' => absint( $_GET['id'] ) ) ) : trp_eagle_url(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_die(
			'<p>' . esc_html(
				sprintf(
					/* translators: 1: size sent, 2: largest the server accepts */
					__( 'That was too big for the server to accept (%1$s sent; this server takes up to %2$s per save), so nothing was saved. Use a smaller copy of the photo, or ask your host to raise upload_max_filesize and post_max_size.', 'troop_press' ),
					size_format( (int) $_SERVER['CONTENT_LENGTH'] ),
					size_format( wp_max_upload_size() )
				)
			) . '</p><p><a href="' . esc_url( $back ) . '">' . esc_html__( '← Back to the record', 'troop_press' ) . '</a></p>',
			esc_html__( 'Photo too large', 'troop_press' ),
			array( 'response' => 413 )
		);
	}
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	if ( ! trp_can_eagles() || ! check_admin_referer( 'trp_eagle_save_' . $id ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ) );
	}
	$admin = current_user_can( trp_admin_capability() );
	$old   = $id ? trp_eagle_row( $id ) : null;
	if ( $id && ! $old ) {
		wp_die( esc_html__( 'Record not found.', 'troop_press' ) );
	}
	$post = wp_unslash( $_POST );
	$text = function ( $k, $max ) use ( $post ) {
		return isset( $post[ $k ] ) ? mb_substr( trim( sanitize_text_field( $post[ $k ] ) ), 0, $max ) : '';
	};
	$data = array();

	// Roster link (admins only).
	$roster_id = $old ? (int) $old['roster_id'] : 0;
	if ( $admin && isset( $post['roster_id'] ) ) {
		$want = absint( $post['roster_id'] );
		if ( $want && $want !== $roster_id ) {
			// Free it from any other row first (the link is unique).
			$wpdb->update( trp_eagles_table(), array( 'roster_id' => null ), array( 'roster_id' => $want ) );
		}
		$roster_id         = $want;
		$data['roster_id'] = $want ? $want : null;
	}

	if ( ! $old || ! $old['roster_id'] ) {
		foreach ( array( 'first_name' => 100, 'middle_name' => 100, 'last_name' => 100, 'suffix' => 15, 'goes_by' => 45, 'high_school' => 150 ) as $k => $max ) {
			if ( isset( $post[ $k ] ) ) {
				$data[ $k ] = $text( $k, $max );
			}
		}
		if ( isset( $post['bsa_id'] ) ) {
			$data['bsa_id'] = absint( $post['bsa_id'] ) ? absint( $post['bsa_id'] ) : null;
		}
		if ( isset( $post['hs_class'] ) ) {
			$data['hs_class'] = absint( $post['hs_class'] ) ? absint( $post['hs_class'] ) : null;
		}
		if ( isset( $post['eagle_year'] ) ) {
			$data['eagle_year'] = absint( $post['eagle_year'] ) ? absint( $post['eagle_year'] ) : null;
		}
		if ( isset( $post['dob'] ) ) {
			$data['dob'] = trp_eagle_parse_date( $post['dob'] );
		}
	}
	foreach ( array_keys( trp_eagle_date_fields() ) as $k ) {
		if ( isset( $post[ $k ] ) ) {
			$data[ $k ] = trp_eagle_parse_date( $post[ $k ] );
		}
	}
	if ( ! empty( $data['eagle_bor'] ) ) {
		$data['eagle_year'] = (int) substr( $data['eagle_bor'], 0, 4 );
	}
	$data['unit']          = $text( 'unit', 50 );
	$data['deceased']      = $text( 'deceased', 10 );
	$data['notes']         = isset( $post['notes'] ) ? sanitize_textarea_field( $post['notes'] ) : '';
	$data['skip_coh']      = empty( $post['skip_coh'] ) ? 0 : 1;
	$data['life_for_life'] = empty( $post['life_for_life'] ) ? 0 : 1;
	$data['have_portrait'] = empty( $post['have_portrait'] ) ? 0 : 1;
	$arch                  = isset( $post['archived'] ) ? (string) $post['archived'] : 'auto';
	$data['archived']      = '1' === $arch ? 1 : ( '0' === $arch ? 0 : null );
	if ( ! empty( $post['remove_photo'] ) ) {
		$data['photo_id']  = null;
		$data['photo_url'] = null;
	}

	if ( ( ! $old || ! $old['roster_id'] ) && ! $roster_id && ( '' === ( $data['first_name'] ?? '' ) || '' === ( $data['last_name'] ?? '' ) ) ) {
		wp_die( esc_html__( 'First and last name are needed.', 'troop_press' ) );
	}
	if ( ! $old && $roster_id ) {
		$r                  = trp_eagle_roster( false );
		$data['first_name'] = isset( $r[ $roster_id ] ) ? $r[ $roster_id ]['first_name'] : ( $data['first_name'] ?? '' );
		$data['last_name']  = isset( $r[ $roster_id ] ) ? $r[ $roster_id ]['last_name'] : ( $data['last_name'] ?? '' );
	}

	$now                = current_time( 'mysql', true );
	$data['updated_at'] = $now;
	if ( $old ) {
		$wpdb->update( trp_eagles_table(), $data, array( 'id' => $id ) );
	} else {
		$data['created_at'] = $now;
		$wpdb->insert( trp_eagles_table(), $data );
		$id = (int) $wpdb->insert_id;
	}

	// Board dates of a roster scout go into the rank history too.
	if ( $roster_id ) {
		$bsa = (int) $wpdb->get_var( $wpdb->prepare( "SELECT bsa_id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$put = false;
		foreach ( array( 'life_bor' => TRP_RANK_LIFE, 'eagle_bor' => TRP_RANK_EAGLE ) as $k => $level ) {
			if ( $bsa && ! empty( $data[ $k ] ) && ( ! $old || $old[ $k ] !== $data[ $k ] ) ) {
				$wpdb->replace(
					$wpdb->prefix . 'trp_scout_ranks',
					array(
						'bsa_id'     => $bsa,
						'rank_level' => $level,
						'rank_date'  => $data[ $k ],
					),
					array( '%d', '%d', '%s' )
				);
				$put = true;
			}
		}
		if ( $put ) {
			delete_transient( 'trp_rank_medians' );
		}
		trp_eagle_sync();
	}

	$msg = 'saved';
	if ( ! empty( $_FILES['photo']['name'] ) ) {
		// $result = trp_eagle_save_photo( $id, $_FILES['photo'] );
		// With the smaller copies the browser made (see the edit form), so the server need not resize a huge photo.
		$previews = array();
		foreach ( array( 'large' => 'photo_preview', 'thumbnail' => 'photo_thumb' ) as $size => $field ) {
			if ( ! empty( $_FILES[ $field ]['name'] ) && empty( $_FILES[ $field ]['error'] ) ) {
				$previews[ $size ] = $_FILES[ $field ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by wp_handle_upload().
			}
		}
		$result = trp_eagle_save_photo( $id, $_FILES['photo'], $previews ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by wp_handle_upload().
		if ( is_wp_error( $result ) ) {
			set_transient( 'trp_eagle_msg_' . get_current_user_id(), $result->get_error_message(), 120 );
			$msg = 'photo';
		}
	}
	wp_safe_redirect(
		'photo' === $msg ? trp_eagle_url( array( 'action' => 'edit', 'id' => $id, 'trp_msg' => $msg ) ) : trp_eagle_url( array( 'trp_msg' => $msg ) )
	);
	exit;
}
add_action( 'admin_post_trp_eagle_save', 'trp_eagle_handle_save' );

/**
 * Can the server's image library resize a photo this big without running
 * out of memory? GD holds the whole picture uncompressed (about 5 bytes a
 * pixel) plus the copy being made.
 *
 * @param int $width  Pixels.
 * @param int $height Pixels.
 * @return bool
 */
function trp_eagle_can_resize( $width, $height ) {
	if ( ! $width || ! $height ) {
		return false;
	}
	wp_raise_memory_limit( 'image' );
	$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	if ( $limit < 0 ) {
		return true; // No limit.
	}
	$need  = $width * $height * 5 * 1.3;
	$avail = $limit - memory_get_usage( true );
	if ( 'WP_Image_Editor_Imagick' === _wp_image_editor_choose( array( 'mime_type' => 'image/jpeg' ) ) ) {
		$need /= 2; // Imagick is leaner (and can page to disk).
	}
	return $need < $avail;
}

/**
 * Upload a portrait into uploads/{folder}/, named "YYYYMMDD-First-Last",
 * as a media attachment, and attach it to the row. The original is kept as
 * uploaded (full resolution, no 2560px "-scaled" copy). The smaller copies
 * come from the browser when it sent them; else the server makes them if it
 * safely can; else there are none (the original is shown).
 *
 * @param int     $id       Row ID.
 * @param array   $file     Entry of $_FILES.
 * @param array[] $previews Optional: 'large' and 'thumbnail' $_FILES entries (JPEGs made in the browser).
 * @return int|WP_Error Attachment ID.
 */
function trp_eagle_save_photo( $id, $file, $previews = array() ) {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$e = trp_eagle_row( $id );
	if ( ! $e ) {
		return new WP_Error( 'trp_eagle', __( 'Record not found.', 'troop_press' ) );
	}
	$ext  = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
	$date = $e['eagle_bor'] ? str_replace( '-', '', $e['eagle_bor'] ) : ( $e['eagle_year'] ? $e['eagle_year'] : current_time( 'Ymd' ) );
	$base = sanitize_file_name( $date . '-' . trp_eagle_key_name( $e['first_name'] ) . '-' . trp_eagle_key_name( $e['last_name'] ) );

	$file['name'] = $base . '.' . $ext;
	$folder       = trp_eagle_photo_folder();
	$dir_filter   = function ( $dirs ) use ( $folder ) {
		$dirs['subdir'] = '/' . $folder;
		$dirs['path']   = $dirs['basedir'] . '/' . $folder;
		$dirs['url']    = $dirs['baseurl'] . '/' . $folder;
		return $dirs;
	};
	add_filter( 'upload_dir', $dir_filter );
	$up = wp_handle_upload(
		$file,
		apply_filters(
			'trp_eagle_upload_overrides',
			array(
				'test_form' => false,
				'mimes'     => array(
					'jpg|jpeg|jpe' => 'image/jpeg',
					'png'          => 'image/png',
					'gif'          => 'image/gif',
					'webp'         => 'image/webp',
				),
			)
		)
	);
	if ( isset( $up['error'] ) ) {
		remove_filter( 'upload_dir', $dir_filter );
		return new WP_Error( 'trp_eagle', $up['error'] );
	}
	$att = wp_insert_attachment(
		array(
			'post_mime_type' => $up['type'],
			'post_title'     => trp_eagle_full_name( $e ),
			'post_status'    => 'inherit',
		),
		$up['file']
	);
	if ( is_wp_error( $att ) || ! $att ) {
		remove_filter( 'upload_dir', $dir_filter );
		return is_wp_error( $att ) ? $att : new WP_Error( 'trp_eagle', __( 'The photo could not be saved.', 'troop_press' ) );
	}
	// wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
	// That resized the full photo on the server: a 45-megapixel photo ran out of memory (critical error).
	wp_update_attachment_metadata( $att, trp_eagle_photo_metadata( $att, $up['file'], $base, $previews ) );
	remove_filter( 'upload_dir', $dir_filter );
	$wpdb->update(
		trp_eagles_table(),
		array(
			'photo_id'      => $att,
			'photo_url'     => $up['url'],
			'updated_at'    => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $id )
	);
	return $att;
}

/**
 * Attachment metadata for a portrait, without the server touching the
 * full-size pixels unless that is safe. Runs with the eagles folder as the
 * upload folder.
 *
 * @param int     $att      Attachment ID.
 * @param string  $path     Original's path.
 * @param string  $base     File name base (no extension).
 * @param array[] $previews 'large' / 'thumbnail' $_FILES entries from the browser.
 * @return array
 */
function trp_eagle_photo_metadata( $att, $path, $base, $previews ) {
	$dims = wp_getimagesize( $path );
	$w    = $dims ? (int) $dims[0] : 0;
	$h    = $dims ? (int) $dims[1] : 0;
	$meta = array(
		'width'    => $w,
		'height'   => $h,
		'file'     => _wp_relative_upload_path( $path ),
		'filesize' => (int) filesize( $path ),
		'sizes'    => array(),
	);
	$exif = wp_read_image_metadata( $path ); // Header only: cheap.
	if ( $exif ) {
		$meta['image_meta'] = $exif;
	}

	// 1. Copies the browser made: saved next to the original as its sizes.
	foreach ( array( 'large' => 1200, 'thumbnail' => 300 ) as $size => $px ) {
		if ( empty( $previews[ $size ] ) ) {
			continue;
		}
		$p         = $previews[ $size ];
		$p['name'] = $base . '-' . $px . '.jpg';
		$up        = wp_handle_upload(
			$p,
			apply_filters(
				'trp_eagle_upload_overrides',
				array(
					'test_form' => false,
					'mimes'     => array( 'jpg|jpeg|jpe' => 'image/jpeg' ),
				)
			)
		);
		$pd = isset( $up['file'] ) ? wp_getimagesize( $up['file'] ) : false;
		if ( ! $pd || $pd[0] > 2000 || $pd[1] > 2000 ) {
			if ( isset( $up['file'] ) ) {
				wp_delete_file( $up['file'] );
			}
			continue; // Not a small JPEG: ignore it.
		}
		$meta['sizes'][ $size ] = array(
			'file'      => wp_basename( $up['file'] ),
			'width'     => (int) $pd[0],
			'height'    => (int) $pd[1],
			'mime-type' => 'image/jpeg',
			'filesize'  => (int) filesize( $up['file'] ),
		);
	}
	if ( isset( $meta['sizes']['large'] ) ) {
		$meta['sizes']['medium'] = $meta['sizes']['large'];
		if ( ! isset( $meta['sizes']['thumbnail'] ) ) {
			$meta['sizes']['thumbnail'] = $meta['sizes']['large'];
		}
		return $meta;
	}

	// 2. No browser copies: let WordPress make the few sizes used here, if it
	// can do so without running out of memory, and keep the original as is.
	if ( trp_eagle_can_resize( $w, $h ) ) {
		$only = function ( $sizes ) {
			return array_intersect_key( $sizes, array_flip( array( 'thumbnail', 'medium', 'large' ) ) );
		};
		add_filter( 'big_image_size_threshold', '__return_false' );
		add_filter( 'intermediate_image_sizes_advanced', $only );
		$made = wp_generate_attachment_metadata( $att, $path );
		remove_filter( 'intermediate_image_sizes_advanced', $only );
		remove_filter( 'big_image_size_threshold', '__return_false' );
		return $made ? $made : $meta;
	}

	// 3. Too big to resize here: the original alone.
	return $meta;
}

/**
 * Name for a file name: letters, digits and hyphens.
 *
 * @param string $s Name.
 * @return string
 */
function trp_eagle_key_name( $s ) {
	return trim( preg_replace( '/[^A-Za-z0-9-]+/', '-', remove_accents( (string) $s ) ), '-' );
}

/** Delete a row (admins; roster-linked rows come back on the next sync, so only unlinked ones). */
function trp_eagle_handle_delete() {
	global $wpdb;
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	if ( ! current_user_can( trp_admin_capability() ) || ! check_admin_referer( 'trp_eagle_delete_' . $id ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ) );
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . trp_eagles_table() . ' WHERE id = %d AND roster_id IS NULL', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	wp_safe_redirect( trp_eagle_url( array( 'trp_msg' => 'deleted' ) ) );
	exit;
}
add_action( 'admin_post_trp_eagle_delete', 'trp_eagle_handle_delete' );

/* ----- CSV import ----- */

/** Import screen. */
function trp_eagle_render_import() {
	?>
	<h1><?php esc_html_e( 'Import Eagles', 'troop_press' ); ?></h1>
	<p><a href="<?php echo esc_url( trp_eagle_url() ); ?>"><?php esc_html_e( '← Eagle Tracker', 'troop_press' ); ?></a></p>
	<p><?php esc_html_e( 'A CSV with a header row. Both of these work, and can be imported one after the other:', 'troop_press' ); ?></p>
	<ul class="ul-disc">
		<li><?php esc_html_e( 'The Eagles\' Nest list: EagleID, FirstName, MiddleName, LastName, Suffix, GoesBy, RankYear, RankDate, BSAID, Unit, ImageURL, COHDate, HavePortrait, SkipCOH, DOB, DeceasedYear, HighSchool, HSClass.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'The Eagle Tracker sheet: Archive, Status, BSA ID, First/Middle/Last Name, Suffix, Goes By, Date of Birth, Graduating Class, High School, Life BOR Date, Project Approved by T55 / District, Eagle SMC Date, Application Received…, Application Submit Date, Eagle BOR Date, Eagle COH Date.', 'troop_press' ); ?></li>
	</ul>
	<p><?php esc_html_e( 'Rows are matched by EagleID, then BSA ID, then name and date. Blank cells never erase what is already saved. People are matched to roster scouts automatically; roster details win over the file.', 'troop_press' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="trp_eagle_import">
		<?php wp_nonce_field( 'trp_eagle_import' ); ?>
		<input type="file" name="csv" accept=".csv,text/csv" required>
		<?php submit_button( __( 'Import', 'troop_press' ), 'primary', 'submit', false ); ?>
	</form>
	<?php
}

/**
 * Header name (any case, spaces and punctuation ignored) => column.
 *
 * @return array
 */
function trp_eagle_csv_columns() {
	return array(
		'eagleid'                                 => 'legacy_id',
		'firstname'                               => 'first_name',
		'middlename'                              => 'middle_name',
		'lastname'                                => 'last_name',
		'suffix'                                  => 'suffix',
		'goesby'                                  => 'goes_by',
		'rankyear'                                => 'eagle_year',
		'rankdate'                                => 'eagle_bor',
		'bsaid'                                   => 'bsa_id',
		'unit'                                    => 'unit',
		'imageurl'                                => 'photo_url',
		'cohdate'                                 => 'coh_date',
		'eaglecohdate'                            => 'coh_date',
		'eaglecoh'                                => 'coh_date',
		'haveportrait'                            => 'have_portrait',
		'skipcoh'                                 => 'skip_coh',
		'dob'                                     => 'dob',
		'dateofbirth'                             => 'dob',
		'deceasedyear'                            => 'deceased',
		'deceased'                                => 'deceased',
		'highschool'                              => 'high_school',
		'hsclass'                                 => 'hs_class',
		'graduatingclass'                         => 'hs_class',
		'lifebordate'                             => 'life_bor',
		'lifebor'                                 => 'life_bor',
		'projectapprovedbyt55'                    => 'project_t55',
		'projectapprovedbydistrict'               => 'project_district',
		'eaglesmcdate'                            => 'smc_date',
		'eaglesmc'                                => 'smc_date',
		'smcdate'                                 => 'smc_date',
		'applicationreceivedbyt55eaglecoordinator' => 'app_received',
		'applicationreceived'                     => 'app_received',
		'applicationsubmitdate'                   => 'app_submitted',
		'applicationsubmitted'                    => 'app_submitted',
		'eaglebordate'                            => 'eagle_bor',
		'eaglebor'                                => 'eagle_bor',
		'archive'                                 => 'archived',
		'status'                                  => 'status',
		'notes'                                   => 'notes',
	);
}

/**
 * Import rows (already read from a CSV, keyed by header).
 *
 * @param array[] $records Rows: header => value.
 * @return array added, updated, linked, skipped
 */
function trp_eagle_import_rows( $records ) {
	global $wpdb;
	$table  = trp_eagles_table();
	$cols   = trp_eagle_csv_columns();
	$dates  = array( 'eagle_bor', 'coh_date', 'dob', 'life_bor', 'project_t55', 'project_district', 'smc_date', 'app_received', 'app_submitted' );
	$report = array(
		'added'   => 0,
		'updated' => 0,
		'linked'  => 0,
		'skipped' => array(),
	);
	$now    = current_time( 'mysql', true );

	// Everything already saved, for matching.
	$saved = array();
	foreach ( (array) $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$saved[ (int) $row['id'] ] = $row;
	}
	$roster = trp_eagle_roster( false );
	$blank  = array_fill_keys( array( 'bsa_id', 'first_name', 'last_name', 'goes_by', 'dob', 'eagle_bor', 'eagle_year' ), null );

	foreach ( $records as $n => $rec ) {
		$d = array();
		foreach ( $rec as $head => $value ) {
			$key = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $head ) );
			if ( ! isset( $cols[ $key ] ) ) {
				continue;
			}
			$col   = $cols[ $key ];
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			if ( in_array( $col, $dates, true ) ) {
				$value = trp_eagle_parse_date( $value );
				if ( null === $value ) {
					continue;
				}
			} elseif ( in_array( $col, array( 'legacy_id', 'bsa_id', 'eagle_year', 'hs_class' ), true ) ) {
				$value = absint( preg_replace( '/\D/', '', $value ) );
				if ( ! $value ) {
					continue;
				}
			} elseif ( in_array( $col, array( 'have_portrait', 'skip_coh', 'archived' ), true ) ) {
				$value = in_array( strtolower( $value ), array( '1', 'true', 'yes', 'y', 'x' ), true ) ? 1 : 0;
			} elseif ( 'status' === $col ) {
				if ( 0 === strpos( $value, '-1' ) ) {
					$d['life_for_life'] = 1;
				}
				continue;
			} else {
				$value = mb_substr( sanitize_text_field( $value ), 0, 'deceased' === $col ? 10 : ( 'photo_url' === $col ? 255 : 150 ) );
			}
			$d[ $col ] = $value;
		}
		if ( empty( $d['first_name'] ) || empty( $d['last_name'] ) ) {
			if ( array_filter( $rec, 'strlen' ) ) {
				$report['skipped'][] = '#' . ( $n + 2 );
			}
			continue;
		}
		if ( ! empty( $d['eagle_bor'] ) && empty( $d['eagle_year'] ) ) {
			$d['eagle_year'] = (int) substr( $d['eagle_bor'], 0, 4 );
		}
		if ( isset( $d['archived'] ) && ! $d['archived'] ) {
			unset( $d['archived'] ); // An unticked box means "automatic".
		}

		// Find the saved row: EagleID, BSA ID, then same name and Eagle date / year / birth date.
		$found = null;
		foreach ( $saved as $id => $row ) {
			if ( ! empty( $d['legacy_id'] ) && (int) $row['legacy_id'] === (int) $d['legacy_id'] ) {
				$found = $id;
				break;
			}
		}
		if ( null === $found && ! empty( $d['bsa_id'] ) ) {
			foreach ( $saved as $id => $row ) {
				if ( (int) $row['bsa_id'] === (int) $d['bsa_id'] ) {
					$found = $id;
					break;
				}
			}
		}
		if ( null === $found ) {
			// A roster scout who already has a row (e.g. added when they made Life).
			$hits = array();
			foreach ( $saved as $id => $row ) {
				if ( $row['roster_id'] && isset( $roster[ (int) $row['roster_id'] ] ) && trp_eagle_same_person( array_merge( $blank, $d ), $roster[ (int) $row['roster_id'] ] ) ) {
					$hits[] = $id;
				}
			}
			if ( 1 === count( $hits ) ) {
				$found = $hits[0];
			}
		}
		if ( null === $found && empty( $d['legacy_id'] ) ) {
			foreach ( $saved as $id => $row ) {
				if ( trp_eagle_key( $row['last_name'] ) !== trp_eagle_key( $d['last_name'] ) || trp_eagle_key( $row['first_name'] ) !== trp_eagle_key( $d['first_name'] ) ) {
					continue;
				}
				$same = ( ! empty( $d['dob'] ) && $d['dob'] === $row['dob'] )
					|| ( ! empty( $d['eagle_bor'] ) && $d['eagle_bor'] === $row['eagle_bor'] )
					|| ( empty( $d['dob'] ) && empty( $d['eagle_bor'] ) && empty( $d['eagle_year'] ) && ! $row['eagle_bor'] && ! $row['eagle_year'] );
				if ( $same ) {
					$found = $id;
					break;
				}
			}
		}

		if ( null === $found ) {
			$d['unit']       = isset( $d['unit'] ) ? $d['unit'] : '';
			$d['created_at'] = $now;
			$d['updated_at'] = $now;
			$wpdb->insert( $table, $d );
			$found           = (int) $wpdb->insert_id;
			$saved[ $found ] = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $found ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			++$report['added'];
		} else {
			$set = array();
			foreach ( $d as $k => $v ) {
				if ( (string) $saved[ $found ][ $k ] !== (string) $v ) {
					$set[ $k ] = $v;
				}
			}
			if ( $set ) {
				$set['updated_at'] = $now;
				$wpdb->update( $table, $set, array( 'id' => $found ) );
				$saved[ $found ] = array_merge( $saved[ $found ], $set );
				++$report['updated'];
			}
		}
	}

	// Match unlinked rows to roster scouts (any rank): one clear match each way.
	$taken = array();
	foreach ( $saved as $row ) {
		if ( $row['roster_id'] ) {
			$taken[ (int) $row['roster_id'] ] = true;
		}
	}
	$pairs = array();
	foreach ( $saved as $id => $row ) {
		if ( $row['roster_id'] ) {
			continue;
		}
		foreach ( $roster as $rid => $r ) {
			if ( ! isset( $taken[ $rid ] ) && trp_eagle_same_person( $row, $r ) ) {
				$pairs[ $id ][] = $rid;
			}
		}
	}
	$by_roster = array();
	foreach ( $pairs as $id => $rids ) {
		if ( 1 === count( $rids ) ) {
			$by_roster[ $rids[0] ][] = $id;
		}
	}
	foreach ( $by_roster as $rid => $ids ) {
		if ( 1 === count( $ids ) ) {
			$wpdb->update( $table, array( 'roster_id' => $rid ), array( 'id' => $ids[0] ) );
			++$report['linked'];
		}
	}
	trp_eagle_sync();
	return $report;
}

/** Handle the import form. */
function trp_eagle_handle_import() {
	if ( ! current_user_can( trp_admin_capability() ) || ! check_admin_referer( 'trp_eagle_import' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ) );
	}
	$tmp = isset( $_FILES['csv']['tmp_name'] ) ? (string) $_FILES['csv']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( ! $tmp || ! is_uploaded_file( $tmp ) ) {
		wp_die( esc_html__( 'No file was uploaded.', 'troop_press' ) );
	}
	$records = trp_eagle_read_csv( $tmp );
	$report  = trp_eagle_import_rows( $records );
	set_transient( 'trp_eagle_msg_' . get_current_user_id(), $report, 300 );
	wp_safe_redirect( trp_eagle_url( array( 'view' => 'all', 'trp_msg' => 'imported' ) ) );
	exit;
}
add_action( 'admin_post_trp_eagle_import', 'trp_eagle_handle_import' );

/**
 * Read a CSV file into rows keyed by its header.
 *
 * @param string $path File.
 * @return array[]
 */
function trp_eagle_read_csv( $path ) {
	$fh = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $fh ) {
		return array();
	}
	$head = fgetcsv( $fh, 0, ',', '"', '' );
	if ( ! $head ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return array();
	}
	$head[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $head[0] );
	$out     = array();
	while ( ( $line = fgetcsv( $fh, 0, ',', '"', '' ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		if ( array( null ) === $line ) {
			continue;
		}
		$row = array();
		foreach ( $head as $i => $h ) {
			$row[ (string) $h ] = isset( $line[ $i ] ) ? (string) $line[ $i ] : '';
		}
		$out[] = $row;
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	return $out;
}

/** Styles for the screen. */
function trp_eagle_styles() {
	?>
	<style>
		.trp-eg-tools { margin: 8px 0 10px; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; clear: both; }
		.trp-eg-scroll { overflow-x: auto; }
		/* The table's own scrollbar is hidden; .trp-eg-hbar stands in for it at the bottom of the window. */
		.trp-eg-scrollbox .trp-eg-scroll { scrollbar-width: none; }
		.trp-eg-scrollbox .trp-eg-scroll::-webkit-scrollbar { display: none; }
		.trp-eg-hbar { position: sticky; bottom: 0; z-index: 5; overflow-x: auto; overflow-y: hidden; height: 0; background: #f0f0f1; }
		.trp-eg-hbar.is-needed { height: 17px; border-top: 1px solid #c3c4c7; }
		.trp-eg-hbar > div { height: 1px; }
		.trp-eg-table { font-size: 12px; }
		.trp-eg-table th, .trp-eg-table td { padding: 6px 7px; white-space: nowrap; vertical-align: middle; }
		.trp-eg-table th { font-size: 12px; }
		.trp-eg-table .c-name { min-width: 220px; white-space: normal; }
		.trp-eg-table .c-status { min-width: 150px; white-space: normal; }
		.trp-eg-who { display: flex; align-items: center; gap: 8px; }
		.trp-eg-who img, .trp-eg-nophoto { width: 32px; height: 40px; object-fit: cover; border-radius: 3px; flex: none; background: #e2e4e7; }
		.trp-eg-acts { display: block; font-size: 11px; }
		.trp-eg-muted { color: #646970; }
		.trp-eg-st { display: inline-block; padding: 2px 7px; border-radius: 10px; background: #f0f0f1; font-size: 11px; line-height: 1.5; }
		.trp-eg-st b { margin-right: 2px; }
		.trp-eg-st.st-6 { background: #1d6b3a; color: #fff; }
		.trp-eg-st.st-5 { background: #3c8c57; color: #fff; }
		.trp-eg-st.st-4, .trp-eg-st.st-3 { background: #cfe8d6; color: #10381f; }
		.trp-eg-st.st-2, .trp-eg-st.st-1 { background: #dbe7f6; color: #143a66; }
		.trp-eg-st.st--1 { background: #ececec; color: #50575e; }
		.trp-eg-dob { padding: 1px 5px; border-radius: 3px; }
		.trp-eg-dob small { color: inherit; opacity: .75; }
		.trp-eg-dob.is-red { background: #d63638; color: #fff; }
		.trp-eg-dob.is-orange { background: #f0a050; color: #241200; }
		.trp-eg-dob.is-yellow { background: #f5e08a; color: #2b2200; }
		.trp-eg-dob.is-over { background: #50575e; color: #fff; }
		.trp-eg-req { padding: 1px 6px; border-radius: 3px; }
		.trp-eg-req.is-ok { background: #d8eedf; color: #10381f; }
		.trp-eg-req.is-short { background: #f8d9b5; color: #4a2600; }
		.trp-eg-legend { color: #50575e; font-size: 12px; }
		.trp-eg-legend .trp-eg-dob { display: inline-block; width: 14px; margin-left: 8px; }
		.trp-eg-photo { max-width: 160px; height: auto; border-radius: 4px; margin-bottom: 6px; }
		.trp-eg-pages { margin-top: 10px; }
		.trp-eg-table > tbody > tr.is-odd { background: #f6f7f7; }
		.trp-eg-table > tbody > tr.trp-eg-more > td { border-top: 0; padding-top: 0; }
		.trp-eg-more-btn { font-size: 11px; }
		.trp-eg-more-btn::after { content: " ▸"; }
		.trp-eg-more-btn.is-open::after { content: " ▾"; }
		.trp-eg-details { display: flex; flex-wrap: wrap; gap: 4px 22px; margin: 0; }
		.trp-eg-details div { display: flex; gap: 6px; }
		.trp-eg-details dt { color: #646970; }
		.trp-eg-details dd { margin: 0; font-weight: 600; }
		.trp-eg-life.is-new { background: #f0a050; color: #241200; padding: 1px 5px; border-radius: 3px; }
		.trp-eg-life small { color: inherit; opacity: .75; }
		.trp-eg-legend .trp-eg-life { display: inline-block; width: 14px; margin-left: 8px; }
	</style>
	<?php
}
