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
		// TRP_EAGLE_CAP, (permissions by position, 1.24.0)
		trp_cap( 'eagles' ),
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
			// $cmp = function ( $a, $b ) use ( $date ) {
			// 	return $b['status'] - $a['status'] ? $b['status'] - $a['status'] : $date( 'last_action', -1 )( $a, $b );
			// };
			// Ties by last name (0.4.32).
			$cmp = function ( $a, $b ) use ( $name ) {
				return $b['status'] - $a['status'] ? $b['status'] - $a['status'] : $name( $a, $b );
			};
			break;
		default:
			// $cmp = $date( 'last_action', -1 );
			// As the Eagle spreadsheet sorted (0.4.32): not archived first, then COH,
			// Eagle BOR and Eagle SMC each oldest first (blanks after), then status
			// highest first, then name.
			$cmp = function ( $a, $b ) use ( $name ) {
				$arch = (int) (bool) $a['is_archived'] - (int) (bool) $b['is_archived'];
				if ( $arch ) {
					return $arch;
				}
				foreach ( array( 'coh_date', 'eagle_bor', 'smc_date' ) as $field ) {
					$x = isset( $a[ $field ] ) && '0000-00-00' !== $a[ $field ] ? (string) $a[ $field ] : '';
					$y = isset( $b[ $field ] ) && '0000-00-00' !== $b[ $field ] ? (string) $b[ $field ] : '';
					if ( $x !== $y ) {
						if ( '' === $x ) {
							return 1;
						}
						if ( '' === $y ) {
							return -1;
						}
						return strcmp( $x, $y );
					}
				}
				$st = (int) $b['status'] - (int) $a['status'];
				return $st ? $st : $name( $a, $b );
			};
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
	// if ( ! $e['is_archived'] && $e['status'] >= 0 && $e['status'] < 4 ) {
	if ( ! $e['is_archived'] && $e['status'] >= 0 && $e['status'] < 5 ) { // Application not submitted yet (statuses renumbered, 0.4.25).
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
	// if ( $e['is_archived'] || $e['status'] < 0 || $e['status'] >= 5 ) {
	if ( $e['is_archived'] || $e['status'] < 0 || $e['status'] >= 6 ) {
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

/**
 * Status badge.
 *
 * @param array $e Row.
 * @return string HTML.
 */
function trp_eagle_badge( $e ) {
	$statuses = trp_eagle_statuses();
	$n        = (int) $e['status'];
	return '<span class="trp-eg-st st-' . esc_attr( $n ) . '" title="' . esc_attr( $statuses[ $n ] ) . '"><b>' . esc_html( $n ) . '</b> ' . esc_html( $statuses[ $n ] ) . '</span>';
}

/**
 * A step's value as text: the date, "✓ (no date)", or ''.
 *
 * @param array  $e     Row.
 * @param string $field Step field.
 * @return string
 */
function trp_eagle_step_text( $e, $field ) {
	if ( ! empty( $e[ $field ] ) ) {
		return trp_eagle_short_date( $e[ $field ] );
	}
	return trp_eagle_step_done( $e, $field ) ? __( '✓ (no date)', 'troop_press' ) : '';
}

/**
 * Status cell: the badge, and a dot for each step (T55, District, SMC,
 * application received, submitted) that opens a date / "done" picker.
 *
 * @param array $e Row.
 * @return string HTML.
 */
function trp_eagle_status_cell( $e ) {
	$out = trp_eagle_badge( $e ) . '<span class="trp-eg-dots" data-id="' . (int) $e['id'] . '">';
	foreach ( trp_eagle_steps() as $field => $step ) {
		$date  = ! empty( $e[ $field ] ) ? $e[ $field ] : '';
		$done  = trp_eagle_step_done( $e, $field );
		$state = $done ? __( 'done', 'troop_press' ) : __( 'not yet', 'troop_press' );
		if ( $date ) {
			$state = date_i18n( 'M j, Y', strtotime( $date ) );
		} elseif ( $done ) {
			$state = __( 'done (no date)', 'troop_press' );
		}
		$out .= sprintf(
			'<button type="button" class="trp-eg-dot%s" data-field="%s" data-date="%s" data-done="%d" data-label="%s" title="%s" aria-label="%s"></button>',
			$done ? ( $date ? ' is-done' : ' is-done is-nodate' ) : '',
			esc_attr( $field ),
			esc_attr( $date ),
			$done && ! $date ? 1 : 0,
			esc_attr( $step[0] ),
			esc_attr( $step[0] . ': ' . $state ),
			esc_attr( $step[0] . ': ' . $state )
		);
	}
	return $out . '</span>';
}

/**
 * The details row's contents: BSA ID, email, unit and the steps.
 *
 * @param array $e Row.
 * @return string HTML.
 */
function trp_eagle_details_html( $e ) {
	$email   = trp_eagle_email( $e );
	$details = array(
		__( 'BSA ID', 'troop_press' ) => esc_html( (string) $e['bsa_id'] ),
		// __( 'Email', 'troop_press' )  => $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : '', (personal details by position, 1.24.0)
		__( 'Email', 'troop_press' )  => $email && trp_can_personal() ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : '',
	);
	foreach ( trp_eagle_steps() as $field => $step ) {
		$details[ $step[0] ] = esc_html( trp_eagle_step_text( $e, $field ) );
	}
	if ( $e['unit'] && trp_eagle_default_unit() !== $e['unit'] ) {
		$details[ __( 'Unit', 'troop_press' ) ] = esc_html( $e['unit'] );
	}
	$out = '';
	foreach ( $details as $label => $value ) {
		$out .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . ( '' !== $value ? $value : '<span class="trp-eg-muted">—</span>' ) . '</dd></div>';
	}
	return $out;
}

/**
 * The photo in the list: click to see it large; with none, a drop target
 * (drag a photo onto it, or click to choose one).
 *
 * @param array $e Row.
 * @return string HTML.
 */
function trp_eagle_photo_cell( $e ) {
	$thumb = trp_eagle_photo( $e );
	$name  = trp_eagle_full_name( $e );
	if ( $thumb ) {
		$full = ! empty( $e['photo_id'] ) ? wp_get_attachment_url( (int) $e['photo_id'] ) : '';
		return sprintf(
			'<button type="button" class="trp-eg-pic" data-large="%s" data-full="%s" data-name="%s" title="%s"><img src="%s" alt="" loading="lazy"></button>',
			esc_url( trp_eagle_photo( $e, 'large' ) ),
			esc_url( $full ? $full : $e['photo_url'] ),
			esc_attr( $name ),
			esc_attr__( 'Show the photo', 'troop_press' ),
			esc_url( $thumb )
		);
	}
	return sprintf(
		'<button type="button" class="trp-eg-nophoto trp-eg-drop" data-id="%d" data-name="%s" title="%s"><span class="dashicons dashicons-camera" aria-hidden="true"></span><span class="screen-reader-text">%s</span></button>',
		(int) $e['id'],
		esc_attr( $name ),
		esc_attr__( 'No photo yet: drop one here, or click to upload', 'troop_press' ),
		esc_html__( 'Upload a photo', 'troop_press' )
	);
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
					/* translators: 1: added, 2: updated, 3: linked to roster, 4: added to the roster */
					__( 'Import done: %1$d added, %2$d updated, %3$d matched to roster people, %4$d added to the roster as alumni.', 'troop_press' ),
					$report['added'],
					$report['updated'],
					$report['linked'],
					isset( $report['created'] ) ? $report['created'] : 0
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
	// The photos' attachment posts and sizes in one go, not one query per row.
	$photo_ids = array_filter( array_map( 'intval', wp_list_pluck( $rows, 'photo_id' ) ) );
	if ( $photo_ids && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $photo_ids, false, true );
	}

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
	<?php // <table class="widefat trp-eg-table"> ?>
	<table class="widefat trp-eg-table" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'trp_eagle_inline' ) ); ?>" data-max="<?php echo (int) wp_max_upload_size(); ?>">
		<thead>
			<tr>
				<th class="c-status"><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
				<th class="c-name"><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
				<?php /* <th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th> Moved to the details row. */ ?>
				<th><?php esc_html_e( 'DOB', 'troop_press' ); ?></th>
				<?php /* <th><?php esc_html_e( 'Class', 'troop_press' ); ?></th> */ ?>
				<th><?php esc_html_e( 'School / Class', 'troop_press' ); ?></th>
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
				<?php /* <th><?php esc_html_e( 'Email', 'troop_press' ); ?></th> Moved to the details row. */ ?>
			</tr>
		</thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="9"><?php esc_html_e( 'No one here yet. Scouts appear once the rank history shows Life.', 'troop_press' ); ?></td></tr>
		<?php endif; ?>
		<?php
		$stripe = 0;
		foreach ( $rows as $e ) :
			++$stripe;
			$edit  = trp_eagle_url( array( 'action' => 'edit', 'id' => (int) $e['id'] ) );
			// $link  = $admin && $e['roster_id'] ? trp_profile_url( (int) $e['roster_id'] ) : $edit; (permissions by position, 1.24.0)
			$link  = trp_can( 'roster', 'view' ) && $e['roster_id'] ? trp_profile_url( (int) $e['roster_id'] ) : $edit;
			// $photo = trp_eagle_photo( $e ); In trp_eagle_photo_cell() now.
			$prog  = null;
			if ( $e['roster_id'] && $e['life_bor'] && $e['status'] >= 0 && ! $e['is_archived'] ) {
				$to   = $e['eagle_bor'] && $e['eagle_bor'] < $today ? $e['eagle_bor'] : $today;
				$prog = trp_eagle_progress( (int) $e['roster_id'], $e['life_bor'], $to );
			}
			// $email = trp_eagle_email( $e ); In the details row now (trp_eagle_details_html()).
			?>
			<?php /* <tr class="st-<?php echo esc_attr( (int) $e['status'] ); ?>"> */ ?>
			<tr class="st-<?php echo esc_attr( (int) $e['status'] ); ?><?php echo $stripe % 2 ? ' is-odd' : ''; ?>" data-id="<?php echo (int) $e['id']; ?>">
				<?php /* <td class="c-status"><span class="trp-eg-st st-<?php echo esc_attr( (int) $e['status'] ); ?>" title="<?php echo esc_attr( $statuses[ $e['status'] ] ); ?>"><b><?php echo esc_html( $e['status'] ); ?></b> <?php echo esc_html( $statuses[ $e['status'] ] ); ?></span></td> */ ?>
				<td class="c-status"><?php echo trp_eagle_status_cell( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<td class="c-name">
					<span class="trp-eg-who">
						<?php
						/*
						<?php if ( $photo ) : ?>
							<img src="<?php echo esc_url( $photo ); ?>" alt="" loading="lazy">
						<?php else : ?>
							<span class="trp-eg-nophoto" aria-hidden="true"></span>
						<?php endif; ?>
						*/
						echo trp_eagle_photo_cell( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
						?>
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
				<?php /* Was: echo trp_eagle_dob_cell( $e ) unwrapped (personal details by position, 1.24.0). */ ?>
				<?php // Cell classes and data-label: phones in portrait show each person as a stacked card (0.4.55). ?>
				<td class="c-dob" data-label="<?php esc_attr_e( 'DOB', 'troop_press' ); ?>"><?php echo trp_personal( trp_eagle_dob_cell( $e ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<?php /* <td><?php echo esc_html( $e['hs_class'] ); ?><?php echo $e['high_school'] ? '<br><small class="trp-eg-muted">' . esc_html( $e['high_school'] ) . '</small>' : ''; ?></td> */ ?>
				<td class="c-school" data-label="<?php esc_attr_e( 'School / Class', 'troop_press' ); ?>"><?php echo $e['high_school'] ? esc_html( $e['high_school'] ) . '<br>' : ''; ?><?php echo $e['hs_class'] ? '<span class="trp-eg-muted">' . esc_html( $e['hs_class'] ) . '</span>' : ''; ?></td>
				<?php /* <td><?php echo esc_html( trp_eagle_short_date( $e['life_bor'] ) ); ?></td> */ ?>
				<td class="c-life" data-label="<?php esc_attr_e( 'Life BOR', 'troop_press' ); ?>"><?php echo trp_eagle_life_cell( $e, $prog ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<?php if ( $prog ) : ?>
					<?php
					$c_ok = $prog['camps'] >= $prog['camps_need'];
					$m_ok = $prog['months'] >= $prog['months_need'];
					$p_ok = $prog['por'] >= $prog['por_need'];
					/* translators: 1: months active as Life, 2: needed */
					$c_tip = sprintf( __( 'Campouts since Life BOR. %1$s of %2$d months as Life.', 'troop_press' ), number_format_i18n( $prog['months'], 1 ), $prog['months_need'] );
					?>
					<td class="c-active" data-label="<?php esc_attr_e( 'Active', 'troop_press' ); ?>"><span class="trp-eg-req <?php echo $c_ok && $m_ok ? 'is-ok' : 'is-short'; ?>" title="<?php echo esc_attr( $c_tip ); ?>">
						<?php
						/* translators: 1: campouts, 2: needed */
						echo esc_html( sprintf( __( '%1$d of %2$d', 'troop_press' ), $prog['camps'], $prog['camps_need'] ) ) . ( $c_ok && $m_ok ? ' ✓' : '' );
						?>
					</span></td>
					<td class="c-por" data-label="<?php esc_attr_e( 'POR', 'troop_press' ); ?>"><span class="trp-eg-req <?php echo $p_ok ? 'is-ok' : 'is-short'; ?>" title="<?php esc_attr_e( 'Months in a position of responsibility since Life BOR', 'troop_press' ); ?>">
						<?php
						/* translators: 1: months, 2: needed */
						echo esc_html( sprintf( __( '%1$s of %2$d mo', 'troop_press' ), number_format_i18n( $prog['por'], 1 ), $prog['por_need'] ) ) . ( $p_ok ? ' ✓' : '' );
						?>
					</span></td>
				<?php else : ?>
					<?php /* <td></td><td></td> */ ?>
					<td class="c-active" data-label="<?php esc_attr_e( 'Active', 'troop_press' ); ?>"></td><td class="c-por" data-label="<?php esc_attr_e( 'POR', 'troop_press' ); ?>"></td>
				<?php endif; ?>
				<?php
				/*
				Moved to the details row:
				<?php foreach ( array( 'project_t55', 'project_district', 'smc_date', 'app_received', 'app_submitted' ) as $f ) : ?>
					<td><?php echo esc_html( trp_eagle_short_date( $e[ $f ] ) ); ?></td>
				<?php endforeach; ?>
				*/
				?>
				<?php
				/*
				<td><?php echo esc_html( $e['eagle_bor'] ? trp_eagle_short_date( $e['eagle_bor'] ) : ( $e['eagle_year'] ? $e['eagle_year'] : '' ) ); ?></td>
				<td><?php echo $e['skip_coh'] ? '<span class="trp-eg-muted">' . esc_html__( 'skipped', 'troop_press' ) . '</span>' : esc_html( trp_eagle_short_date( $e['coh_date'] ) ); ?></td>
				<td class="c-email"><?php echo $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : ''; ?></td>
				Board and COH dates are typed in here now (saved as you go); the email moved to the details row.
				*/
				?>
				<td class="c-date c-eagle" data-label="<?php esc_attr_e( 'Eagle BOR', 'troop_press' ); ?>">
					<input type="date" class="trp-eg-inline" data-field="eagle_bor" value="<?php echo esc_attr( (string) $e['eagle_bor'] ); ?>" aria-label="<?php esc_attr_e( 'Eagle BOR', 'troop_press' ); ?>">
					<?php echo ! $e['eagle_bor'] && $e['eagle_year'] ? '<small class="trp-eg-muted" title="' . esc_attr__( 'Eagle year on record (date not known)', 'troop_press' ) . '">' . esc_html( $e['eagle_year'] ) . '</small>' : ''; ?>
				</td>
				<td class="c-date c-coh" data-label="<?php esc_attr_e( 'COH', 'troop_press' ); ?>">
					<?php if ( $e['skip_coh'] ) : ?>
						<span class="trp-eg-muted"><?php esc_html_e( 'skipped', 'troop_press' ); ?></span>
					<?php else : ?>
						<input type="date" class="trp-eg-inline" data-field="coh_date" value="<?php echo esc_attr( (string) $e['coh_date'] ); ?>" aria-label="<?php esc_attr_e( 'Eagle COH', 'troop_press' ); ?>">
					<?php endif; ?>
				</td>
			</tr>
			<?php // Details: the columns nobody sorts by, shown with the person's Details link. ?>
			<tr class="trp-eg-more<?php echo $stripe % 2 ? ' is-odd' : ''; ?>" id="trp-eg-more-<?php echo (int) $e['id']; ?>" hidden>
				<td class="c-pad"></td>
				<?php /* <td colspan="9"> */ ?>
				<td colspan="8">
					<dl class="trp-eg-details">
						<?php
						echo trp_eagle_details_html( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
						/*
						Was:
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
						*/
						?>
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
			// Phones in portrait: the person's card shows School, Eagle BOR and COH while open (0.4.55).
			if ( btn.closest( "tr" ) ) { btn.closest( "tr" ).classList.toggle( "is-open", open ); }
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
	<?php trp_eagle_list_js(); ?>
	<p class="trp-eg-legend">
		<?php foreach ( trp_eagle_statuses() as $n => $label ) : ?>
			<span class="trp-eg-st st-<?php echo esc_attr( $n ); ?>"><b><?php echo esc_html( $n ); ?></b> <?php echo esc_html( $label ); ?></span>
		<?php endforeach; ?>
		<br>
		<?php esc_html_e( 'Dots under the status: project approved by T55, by District, Eagle SMC, application received, application submitted. Filled: done (hollow centre: done, date not known). Click a dot to set it. Eagle BOR and COH dates save as soon as you change them.', 'troop_press' ); ?>
		<?php esc_html_e( 'With no photo, drop one on the grey box (or click it).', 'troop_press' ); ?>
		<br>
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
 * Script for the list: dates saved as they are changed, the step picker,
 * photo drop / upload and the large photo view.
 */
function trp_eagle_list_js() {
	$text = array(
		'failed'    => __( 'That could not be saved. Reload the page and try again.', 'troop_press' ),
		'notImage'  => __( 'That is not a photo (JPEG, PNG, WebP or GIF).', 'troop_press' ),
		/* translators: 1: file size, 2: largest size */
		'tooBig'    => __( 'This photo is %1$s; this server accepts up to %2$s. Please use a smaller copy.', 'troop_press' ),
		'upFailed'  => __( 'The photo could not be uploaded. It may be too large for the server.', 'troop_press' ),
		/* translators: %s: name */
		'photoFor'  => __( 'Photo for %s', 'troop_press' ),
		'dropHere'  => __( 'Drop a photo here', 'troop_press' ),
		'or'        => __( 'or', 'troop_press' ),
		'choose'    => __( 'Choose a photo…', 'troop_press' ),
		'keepNote'  => __( 'The original is kept full size.', 'troop_press' ),
		'close'     => __( 'Close', 'troop_press' ),
		'fullSize'  => __( 'Full size', 'troop_press' ),
		'noDate'    => __( 'Done, date not known', 'troop_press' ),
		'save'      => __( 'Save', 'troop_press' ),
		'clear'     => __( 'Clear', 'troop_press' ),
		'cancel'    => __( 'Cancel', 'troop_press' ),
		'needValue' => __( 'Pick a date, or tick "Done, date not known".', 'troop_press' ),
	);
	?>
	<script>
	( function () {
		var table = document.querySelector( ".trp-eg-table" );
		if ( ! table || ! window.fetch || ! window.FormData ) { return; }
		var T = <?php echo wp_json_encode( $text ); ?>;
		var ajax = table.dataset.ajax, nonce = table.dataset.nonce, maxSize = +table.dataset.max;

		function post( data ) {
			var fd = data instanceof FormData ? data : new FormData();
			if ( ! ( data instanceof FormData ) ) { Object.keys( data ).forEach( function ( k ) { fd.append( k, data[ k ] ); } ); }
			fd.append( "_ajax_nonce", nonce );
			return fetch( ajax, { method: "POST", body: fd, credentials: "same-origin" } ).then( function ( r ) { return r.text(); } ).then( function ( t ) {
				var j = null;
				try { j = JSON.parse( t ); } catch ( e ) {}
				if ( ! j || ! j.success ) { throw new Error( j && j.data && j.data.message ? j.data.message : T.failed ); }
				return j.data;
			} );
		}
		function rowOf( el ) { var tr = el.closest( "tr[data-id]" ); return tr ? tr.getAttribute( "data-id" ) : ""; }
		// New status: badge and dots, row colour, details row.
		function apply( id, d ) {
			var tr = table.querySelector( 'tr[data-id="' + id + '"]' );
			if ( ! tr ) { return; }
			tr.className = tr.className.replace( /\bst--?\d+\b/, "st-" + d.status );
			tr.querySelector( ".c-status" ).innerHTML = d.cell;
			var dl = document.querySelector( "#trp-eg-more-" + id + " .trp-eg-details" );
			if ( dl && d.details ) { dl.innerHTML = d.details; }
		}

		// Eagle BOR / COH: saved when changed.
		table.addEventListener( "change", function ( e ) {
			var input = e.target.closest( ".trp-eg-inline" );
			if ( ! input ) { return; }
			var id = rowOf( input );
			input.disabled = true;
			input.classList.remove( "is-saved" );
			post( { action: "trp_eagle_inline", id: id, field: input.dataset.field, date: input.value } ).then( function ( d ) {
				apply( id, d );
				input.defaultValue = input.value;
				input.classList.add( "is-saved" );
				setTimeout( function () { input.classList.remove( "is-saved" ); }, 1500 );
			} ).catch( function ( err ) {
				alert( err.message );
				input.value = input.defaultValue;
			} ).then( function () { input.disabled = false; } );
		} );

		// The step picker (one, moved to the dot clicked).
		var pop = document.createElement( "div" ), cur = null;
		pop.className = "trp-eg-pop";
		pop.hidden = true;
		pop.setAttribute( "role", "dialog" );
		pop.innerHTML = '<strong class="trp-eg-pop-title"></strong><input type="date"><label><input type="checkbox"> <span></span></label><div class="trp-eg-pop-btns"><button type="button" class="button button-primary button-small" data-act="save"></button> <button type="button" class="button button-small" data-act="clear"></button> <button type="button" class="button-link" data-act="cancel"></button></div>';
		document.body.appendChild( pop );
		var pDate = pop.querySelector( "input[type=date]" ), pDone = pop.querySelector( "input[type=checkbox]" );
		pop.querySelector( "label span" ).textContent = T.noDate;
		pop.querySelector( "[data-act=save]" ).textContent = T.save;
		pop.querySelector( "[data-act=clear]" ).textContent = T.clear;
		pop.querySelector( "[data-act=cancel]" ).textContent = T.cancel;
		function syncDone() { pDone.disabled = !! pDate.value; if ( pDate.value ) { pDone.checked = false; } }
		pDate.addEventListener( "input", syncDone );
		pDate.addEventListener( "change", syncDone );
		function closePop() { pop.hidden = true; if ( cur ) { cur.focus(); } cur = null; }
		function openPop( dot ) {
			cur = dot;
			pop.querySelector( ".trp-eg-pop-title" ).textContent = dot.dataset.label;
			pDate.value = dot.dataset.date || "";
			pDone.checked = dot.dataset.done === "1";
			syncDone();
			pop.hidden = false;
			var r = dot.getBoundingClientRect();
			pop.style.top = ( window.scrollY + r.bottom + 6 ) + "px";
			pop.style.left = Math.max( 8, Math.min( window.scrollX + r.left - 20, window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 8 ) ) + "px";
			pDate.focus();
		}
		function savePop( clear ) {
			if ( ! cur ) { return; }
			var date = clear ? "" : pDate.value, done = clear ? 0 : ( pDone.checked ? 1 : 0 );
			if ( ! clear && ! date && ! done ) { alert( T.needValue ); return; }
			var dot = cur, id = dot.closest( ".trp-eg-dots" ).dataset.id;
			pop.classList.add( "is-busy" );
			post( { action: "trp_eagle_inline", id: id, field: dot.dataset.field, date: date, done: done } ).then( function ( d ) {
				var field = dot.dataset.field;
				closePop();
				apply( id, d );
				var again = table.querySelector( '.trp-eg-dots[data-id="' + id + '"] [data-field="' + field + '"]' );
				if ( again ) { again.focus(); }
			} ).catch( function ( err ) { alert( err.message ); } ).then( function () { pop.classList.remove( "is-busy" ); } );
		}
		pop.addEventListener( "click", function ( e ) {
			var b = e.target.closest( "[data-act]" );
			if ( ! b ) { return; }
			if ( b.dataset.act === "cancel" ) { closePop(); } else { savePop( b.dataset.act === "clear" ); }
		} );
		pop.addEventListener( "keydown", function ( e ) {
			if ( e.key === "Escape" ) { closePop(); }
			if ( e.key === "Enter" && e.target.tagName === "INPUT" ) { e.preventDefault(); savePop( false ); }
		} );
		document.addEventListener( "mousedown", function ( e ) {
			if ( ! pop.hidden && ! pop.contains( e.target ) && ! e.target.closest( ".trp-eg-dot" ) ) { closePop(); }
		} );
		table.addEventListener( "click", function ( e ) {
			var dot = e.target.closest( ".trp-eg-dot" );
			if ( dot ) { if ( cur === dot && ! pop.hidden ) { closePop(); } else { openPop( dot ); } }
		} );

		// Overlay used for the photo view and the upload box.
		var over = document.createElement( "div" );
		over.className = "trp-eg-over";
		over.hidden = true;
		document.body.appendChild( over );
		function closeOver() { over.hidden = true; over.innerHTML = ""; }
		over.addEventListener( "click", function ( e ) {
			if ( e.target === over || e.target.closest( "[data-act=close]" ) || ( e.target.closest( ".trp-eg-view" ) && ! e.target.closest( "a" ) ) ) { closeOver(); }
		} );
		document.addEventListener( "keydown", function ( e ) { if ( e.key === "Escape" && ! over.hidden ) { closeOver(); } } );
		function esc( s ) { var d = document.createElement( "div" ); d.textContent = s; return d.innerHTML; }

		// Large view of a photo.
		table.addEventListener( "click", function ( e ) {
			var pic = e.target.closest( ".trp-eg-pic" );
			if ( ! pic ) { return; }
			over.innerHTML = '<figure class="trp-eg-view"><img alt=""><figcaption><span></span> · <a target="_blank" rel="noopener"></a> · <button type="button" class="button-link" data-act="close"></button></figcaption></figure>';
			over.querySelector( "img" ).src = pic.dataset.large;
			over.querySelector( "figcaption span" ).textContent = pic.dataset.name;
			var a = over.querySelector( "figcaption a" );
			a.href = pic.dataset.full || pic.dataset.large;
			a.textContent = T.fullSize;
			over.querySelector( "[data-act=close]" ).textContent = T.close;
			over.hidden = false;
		} );

		// Photo upload: smaller copies made here (1200px, 300px), the original kept as is.
		function copyAt( bmp, px, name ) {
			var s = Math.min( 1, px / Math.max( bmp.width, bmp.height ) ), c = document.createElement( "canvas" );
			c.width = Math.max( 1, Math.round( bmp.width * s ) );
			c.height = Math.max( 1, Math.round( bmp.height * s ) );
			var g = c.getContext( "2d" );
			g.imageSmoothingQuality = "high";
			g.drawImage( bmp, 0, 0, c.width, c.height );
			return new Promise( function ( ok ) { c.toBlob( function ( b ) { ok( new File( [ b ], name, { type: "image/jpeg" } ) ); }, "image/jpeg", 0.9 ); } );
		}
		function mb( n ) { return ( n / 1048576 ).toFixed( 1 ) + " MB"; }
		function upload( file, box ) {
			if ( ! file ) { return; }
			if ( ! /^image\/(jpeg|png|webp|gif)$/.test( file.type ) ) { alert( T.notImage ); return; }
			if ( maxSize && file.size > maxSize ) { alert( T.tooBig.replace( "%1$s", mb( file.size ) ).replace( "%2$s", mb( maxSize ) ) ); return; }
			var id = box.dataset.id;
			box.classList.add( "is-busy" );
			box.disabled = true;
			var copies = window.createImageBitmap ? createImageBitmap( file ).then( function ( bmp ) {
				return Promise.all( [ copyAt( bmp, 1200, "preview.jpg" ), copyAt( bmp, 300, "thumb.jpg" ) ] ).then( function ( f ) { if ( bmp.close ) { bmp.close(); } return f; } );
			} ).catch( function () { return null; } ) : Promise.resolve( null );
			copies.then( function ( f ) {
				var fd = new FormData();
				fd.append( "action", "trp_eagle_photo" );
				fd.append( "id", id );
				fd.append( "photo", file, file.name );
				if ( f ) { fd.append( "photo_preview", f[0] ); fd.append( "photo_thumb", f[1] ); }
				return post( fd );
			} ).then( function ( d ) {
				var tmp = document.createElement( "div" );
				tmp.innerHTML = d.photo;
				box.replaceWith( tmp.firstElementChild );
			} ).catch( function ( err ) {
				alert( err.message === T.failed ? T.upFailed : err.message );
				box.classList.remove( "is-busy" );
				box.disabled = false;
			} );
		}
		function hasFiles( e ) { return e.dataTransfer && Array.prototype.indexOf.call( e.dataTransfer.types || [], "Files" ) >= 0; }
		// A photo dropped anywhere else on the page must not open in the browser (and leave the list).
		window.addEventListener( "dragover", function ( e ) { if ( hasFiles( e ) ) { e.preventDefault(); } } );
		window.addEventListener( "drop", function ( e ) { if ( hasFiles( e ) ) { e.preventDefault(); } } );
		table.addEventListener( "dragover", function ( e ) {
			var box = e.target.closest( ".trp-eg-drop" );
			if ( box && hasFiles( e ) ) { e.preventDefault(); e.dataTransfer.dropEffect = "copy"; box.classList.add( "is-over" ); }
		} );
		table.addEventListener( "dragleave", function ( e ) {
			var box = e.target.closest( ".trp-eg-drop" );
			if ( box && ! box.contains( e.relatedTarget ) ) { box.classList.remove( "is-over" ); }
		} );
		table.addEventListener( "drop", function ( e ) {
			var box = e.target.closest( ".trp-eg-drop" );
			if ( ! box ) { return; }
			e.preventDefault();
			box.classList.remove( "is-over" );
			upload( e.dataTransfer.files[0], box );
		} );
		// Clicking an empty photo: an upload box to drop on or choose from.
		table.addEventListener( "click", function ( e ) {
			var box = e.target.closest( ".trp-eg-drop" );
			if ( ! box ) { return; }
			over.innerHTML = '<div class="trp-eg-upbox" role="dialog"><h2></h2><div class="trp-eg-zone"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><p class="trp-eg-zone-drop"></p><p>' + esc( T.or ) + '</p><label class="button"><span></span><input type="file" accept="image/jpeg,image/png,image/webp,image/gif" hidden></label></div><p class="description"></p><p><button type="button" class="button-link" data-act="close"></button></p></div>';
			over.querySelector( "h2" ).textContent = T.photoFor.replace( "%s", box.dataset.name );
			over.querySelector( ".trp-eg-zone-drop" ).textContent = T.dropHere;
			over.querySelector( "label span" ).textContent = T.choose;
			over.querySelector( ".description" ).textContent = T.keepNote;
			over.querySelector( "[data-act=close]" ).textContent = T.close;
			var zone = over.querySelector( ".trp-eg-zone" ), input = over.querySelector( "input[type=file]" );
			function take( f ) { closeOver(); upload( f, box ); }
			input.addEventListener( "change", function () { take( input.files[0] ); } );
			zone.addEventListener( "dragover", function ( ev ) { if ( hasFiles( ev ) ) { ev.preventDefault(); zone.classList.add( "is-over" ); } } );
			zone.addEventListener( "dragleave", function () { zone.classList.remove( "is-over" ); } );
			zone.addEventListener( "drop", function ( ev ) { ev.preventDefault(); take( ev.dataTransfer.files[0] ); } );
			over.hidden = false;
		} );
	} )();
	</script>
	<?php
}

/** Save one milestone from the list (Eagle BOR, COH, or a step from its dot). */
function trp_eagle_ajax_inline() {
	check_ajax_referer( 'trp_eagle_inline' );
	// if ( ! trp_can_eagles() ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'eagles', 'edit' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'troop_press' ) ), 403 );
	}
	global $wpdb;
	$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
	$raw   = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
	$done  = ! empty( $_POST['done'] );
	$e     = trp_eagle_row( $id );
	if ( ! $e ) {
		wp_send_json_error( array( 'message' => __( 'Record not found. It may have been deleted.', 'troop_press' ) ) );
	}
	$date = trp_eagle_parse_date( $raw );
	if ( '' !== $raw && null === $date ) {
		wp_send_json_error( array( 'message' => __( 'That is not a date.', 'troop_press' ) ) );
	}
	$steps = trp_eagle_steps();
	$now   = current_time( 'mysql', true );
	if ( isset( $steps[ $field ] ) ) {
		$wpdb->update(
			trp_eagles_table(),
			array(
				$field             => $date,
				$steps[ $field ][2] => $date ? 0 : ( $done ? 1 : 0 ),
				'updated_at'       => $now,
			),
			array( 'id' => $id )
		);
	} elseif ( 'coh_date' === $field ) {
		$wpdb->update(
			trp_eagles_table(),
			array(
				'coh_date'   => $date,
				'updated_at' => $now,
			),
			array( 'id' => $id )
		);
	} elseif ( 'eagle_bor' === $field || 'life_bor' === $field ) {
		trp_eagle_set_board( $e, $field, $date );
	} else {
		wp_send_json_error( array( 'message' => __( 'Unknown field.', 'troop_press' ) ) );
	}
	$e = trp_eagle_row( $id );
	wp_send_json_success(
		array(
			'status'  => (int) $e['status'],
			'cell'    => trp_eagle_status_cell( $e ),
			'details' => trp_eagle_details_html( $e ),
		)
	);
}
add_action( 'wp_ajax_trp_eagle_inline', 'trp_eagle_ajax_inline' );

/** Upload a photo from the list (dropped on, or chosen for, a row with none). */
function trp_eagle_ajax_photo() {
	check_ajax_referer( 'trp_eagle_inline' );
	// if ( ! trp_can_eagles() ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'eagles', 'edit' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'troop_press' ) ), 403 );
	}
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	if ( empty( $_FILES['photo']['name'] ) ) {
		wp_send_json_error( array( 'message' => __( 'No photo arrived. It may be too large for the server.', 'troop_press' ) ) );
	}
	if ( ! empty( $_FILES['photo']['error'] ) ) {
		wp_send_json_error( array( 'message' => __( 'The photo could not be uploaded. It may be too large for the server.', 'troop_press' ) ) );
	}
	$previews = array();
	foreach ( array( 'large' => 'photo_preview', 'thumbnail' => 'photo_thumb' ) as $size => $field ) {
		if ( ! empty( $_FILES[ $field ]['name'] ) && empty( $_FILES[ $field ]['error'] ) ) {
			$previews[ $size ] = $_FILES[ $field ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by wp_handle_upload().
		}
	}
	$result = trp_eagle_save_photo( $id, $_FILES['photo'], $previews ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by wp_handle_upload().
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( array( 'photo' => trp_eagle_photo_cell( trp_eagle_row( $id ) ) ) );
}
add_action( 'wp_ajax_trp_eagle_photo', 'trp_eagle_ajax_photo' );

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
				'nest_private'  => 0,
				'life_for_life' => 0,
				'status'        => 0,
				'is_archived'   => false,
			)
		);
		foreach ( trp_eagle_steps() as $step ) {
			$e[ $step[2] ] = 0;
		}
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
							// $e['dob'] ? __( 'Born', 'troop_press' ) . ' ' . trp_profile_date( $e['dob'] ) : '', (personal details by position, 1.24.0)
							$e['dob'] && trp_can_personal() ? __( 'Born', 'troop_press' ) . ' ' . trp_profile_date( $e['dob'] ) : '',
							// trim( $e['high_school'] . ' ' . $e['hs_class'] ), Editable below.
							'alumni' === $e['roster_status'] ? __( 'roster: alumni', 'troop_press' ) : '',
							$e['roster_type'] && 'youth' !== $e['roster_type'] ? __( 'roster: adult', 'troop_press' ) : '',
						)
					);
					echo esc_html( implode( ' · ', $bits ) );
					?>
					<?php /* <p class="description"><?php echo esc_html( $admin ? __( 'Names, date of birth, school and class come from the roster: change them on the roster profile.', 'troop_press' ) : __( 'Names, date of birth, school and class come from the roster. Ask a TroopPress admin to change them.', 'troop_press' ) ); ?></p> */ ?>
					<p class="description"><?php echo esc_html( $admin ? __( 'Names, date of birth and BSA ID come from the roster: change them on the roster profile.', 'troop_press' ) : __( 'Names, date of birth and BSA ID come from the roster. Ask a TroopPress admin to change them.', 'troop_press' ) ); ?></p>
				</td></tr>
				<?php
				// School and class: saved to the roster (one place), from here too.
				$text( 'high_school', __( 'High school', 'troop_press' ), 'maxlength="150"' );
				$text( 'hs_class', __( 'HS class year', 'troop_press' ), 'inputmode="numeric" maxlength="4" pattern="[0-9]{4}" style="width:6em"' );
				?>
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
				<tr><td colspan="2" class="description"><?php esc_html_e( 'On saving, they are matched to the roster person they already are, or added to the roster as an alumnus.', 'troop_press' ); ?></td></tr>
			<?php endif; ?>
			<?php $text( 'unit', __( 'Unit', 'troop_press' ), 'maxlength="50"' ); ?>
			<?php if ( $admin ) : ?>
				<tr><th scope="row"><label for="trp-eg-roster"><?php esc_html_e( 'Roster scout', 'troop_press' ); ?></label></th><td>
					<select id="trp-eg-roster" name="roster_id">
						<?php /* <option value="0"><?php esc_html_e( '— Not on the roster —', 'troop_press' ); ?></option> */ ?>
						<option value="0"><?php esc_html_e( '— Not on the roster yet (matched or added as alumni on save) —', 'troop_press' ); ?></option>
						<?php
						// foreach ( trp_eagle_roster( false ) as $rid => $r ) {
						// Adults too: an Eagle linked to an adult leader must stay selected.
						$people = trp_eagle_roster( false, true );
						uasort(
							$people,
							function ( $a, $b ) {
								return strcasecmp( $a['last_name'] . ' ' . $a['first_name'], $b['last_name'] . ' ' . $b['first_name'] );
							}
						);
						foreach ( $people as $rid => $r ) {
							$tags = array_filter( array( $r['grad_year'], 'youth' !== $r['member_type'] ? __( 'adult', 'troop_press' ) : '', 'active' !== $r['status'] ? $r['status'] : '' ) );
							printf( '<option value="%d"%s>%s</option>', (int) $rid, selected( (int) $e['roster_id'], (int) $rid, false ), esc_html( $r['last_name'] . ', ' . $r['first_name'] . ( $tags ? ' (' . implode( ', ', $tags ) . ')' : '' ) ) );
						}
						?>
					</select>
					<p class="description"><?php esc_html_e( 'Scouts are matched automatically. Change this only to fix a wrong match.', 'troop_press' ); ?></p>
				</td></tr>
			<?php endif; ?>
		</table>

		<h2><?php esc_html_e( 'Milestones', 'troop_press' ); ?></h2>
		<?php
		// Two columns: the way to the board, and the board onward. Each step can be marked done without a date.
		$box        = function ( $name, $label, $note = '', $flag = '' ) use ( $e ) {
			echo '<div class="trp-eg-ms-box"><label class="trp-eg-ms-label" for="trp-eg-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
			echo '<input type="date" id="trp-eg-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $e[ $name ] ) . '"' . ( $flag ? ' data-flag="' . esc_attr( $flag ) . '"' : '' ) . '>';
			if ( $flag ) {
				echo ' <label class="trp-eg-nodate"><input type="checkbox" name="' . esc_attr( $flag ) . '" value="1"' . checked( ! empty( $e[ $flag ] ) && empty( $e[ $name ] ), true, false ) . '> ' . esc_html__( 'Done, date not known', 'troop_press' ) . '</label>';
			}
			echo $note ? '<p class="description">' . esc_html( $note ) . '</p>' : '';
			echo '</div>';
		};
		$from_ranks = $linked && $e['bsa_id'] ? __( 'Saved to the rank history.', 'troop_press' ) : '';
		?>
		<div class="trp-eg-ms">
			<fieldset class="trp-eg-ms-col">
				<legend><?php esc_html_e( 'Working on Eagle', 'troop_press' ); ?></legend>
				<?php
				$box( 'life_bor', __( 'Life BOR', 'troop_press' ), $from_ranks );
				foreach ( trp_eagle_steps() as $field => $step ) {
					$box( $field, $step[0], '', $step[2] );
				}
				?>
			</fieldset>
			<fieldset class="trp-eg-ms-col">
				<legend><?php esc_html_e( 'Eagle', 'troop_press' ); ?></legend>
				<?php $box( 'eagle_bor', __( 'Eagle BOR', 'troop_press' ), $from_ranks ); ?>
				<div class="trp-eg-ms-box">
					<label class="trp-eg-ms-label" for="trp-eg-eagle_year"><?php esc_html_e( 'Eagle year (if the date is not known)', 'troop_press' ); ?></label>
					<input type="text" id="trp-eg-eagle_year" name="eagle_year" value="<?php echo esc_attr( $e['eagle_bor'] ? '' : (string) $e['eagle_year'] ); ?>" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" style="width:6em">
				</div>
				<div class="trp-eg-ms-box">
					<label class="trp-eg-ms-label" for="trp-eg-coh_date"><?php esc_html_e( 'Eagle COH', 'troop_press' ); ?></label>
					<input type="date" id="trp-eg-coh_date" name="coh_date" value="<?php echo esc_attr( (string) $e['coh_date'] ); ?>">
					<label class="trp-eg-nodate"><input type="checkbox" name="skip_coh" value="1" <?php checked( (int) $e['skip_coh'], 1 ); ?>> <?php esc_html_e( 'No Court of Honor (skipped)', 'troop_press' ); ?></label>
				</div>
				<div class="trp-eg-ms-box">
					<label><input type="checkbox" name="life_for_life" value="1" <?php checked( (int) $e['life_for_life'], 1 ); ?>> <?php esc_html_e( 'Life for Life (will not finish Eagle)', 'troop_press' ); ?></label>
				</div>
				<div class="trp-eg-ms-box">
					<label class="trp-eg-ms-label" for="trp-eg-archived"><?php esc_html_e( 'Archive', 'troop_press' ); ?></label>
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
								: __( 'Automatic: archived on June 1 of the HS class year. With no class year, alumni and adults are archived; current scouts stay active.', 'troop_press' )
						);
						?>
					</p>
				</div>
			</fieldset>
		</div>
		<script>
		// "Done, date not known" only counts with no date: greyed out while a date is filled in.
		document.querySelectorAll( ".trp-eg-ms input[data-flag]" ).forEach( function ( d ) {
			var box = d.form.querySelector( 'input[name="' + d.dataset.flag + '"]' );
			function sync() { box.disabled = !! d.value; if ( d.value ) { box.checked = false; } }
			d.addEventListener( "input", sync );
			d.addEventListener( "change", sync );
			sync();
		} );
		</script>
		<?php if ( false ) : // The one-column milestones table, before 1.23.0. ?>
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
		<?php endif; ?>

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
			<tr><th scope="row"><?php esc_html_e( 'Eagle privacy', 'troop_press' ); ?></th><td>
				<label><input type="checkbox" name="nest_private" value="1" <?php checked( ! empty( $e['nest_private'] ) ); ?>> <?php esc_html_e( 'On the public Eagles\' Nest page, show only first name and last initial, and no photo', 'troop_press' ); ?></label>
				<?php
				$first = trim( (string) $e['first_name'] );
				$last  = trim( (string) $e['last_name'] );
				if ( '' !== $first && '' !== $last ) :
					?>
					<p class="description">
						<?php
						/* translators: %s: name as shown, e.g. "Mason L." */
						echo esc_html( sprintf( __( 'Shown as: %s', 'troop_press' ), trp_eagles_private_name( $e ) ) );
						?>
					</p>
				<?php endif; ?>
			</td></tr>
			<?php $text( 'deceased', __( 'Deceased', 'troop_press' ), 'maxlength="10" placeholder="YYYY, YYYY-MM or YYYY-MM-DD"' ); ?>
			<tr><th scope="row"><label for="trp-eg-notes"><?php esc_html_e( 'Notes', 'troop_press' ); ?></label></th><td>
				<textarea id="trp-eg-notes" name="notes" rows="4" class="large-text"><?php echo esc_textarea( (string) $e['notes'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Only seen here, not on the Eagles\' Nest page.', 'troop_press' ); ?></p>
			</td></tr>
		</table>
		<?php submit_button( $id ? __( 'Save', 'troop_press' ) : __( 'Add', 'troop_press' ) ); ?>
	</form>
	<?php if ( $linked && function_exists( 'trp_history_admin_list' ) && ( trp_history_can_view_restricted() || trp_history_can_edit() ) ) : // Troop history (0.4.24). ?>
		<h2><?php esc_html_e( 'Troop history', 'troop_press' ); ?></h2>
		<div style="max-width:900px"><?php echo trp_history_admin_list( (int) $e['roster_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped. ?></div>
	<?php endif; ?>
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
	// if ( ! trp_can_eagles() || ! check_admin_referer( 'trp_eagle_save_' . $id ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'eagles', 'edit' ) || ! check_admin_referer( 'trp_eagle_save_' . $id ) ) {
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
		// if ( isset( $post['eagle_year'] ) ) {
		// 	$data['eagle_year'] = absint( $post['eagle_year'] ) ? absint( $post['eagle_year'] ) : null;
		// } Set for everyone below.
		if ( isset( $post['dob'] ) ) {
			$data['dob'] = trp_eagle_parse_date( $post['dob'] );
		}
	}
	// School and class of a linked person are saved to the roster (one place).
	$same_person = $old && $roster_id && (int) $old['roster_id'] === $roster_id;
	if ( $same_person && ( isset( $post['high_school'] ) || isset( $post['hs_class'] ) ) ) {
		$class = isset( $post['hs_class'] ) ? absint( $post['hs_class'] ) : 0;
		$wpdb->update(
			$wpdb->prefix . 'trp_roster',
			array(
				'school'     => '' !== $text( 'high_school', 150 ) ? $text( 'high_school', 150 ) : null,
				'grad_year'  => $class >= 1900 && $class <= 2200 ? $class : null,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $roster_id )
		);
	}
	/*
	foreach ( array_keys( trp_eagle_date_fields() ) as $k ) {
		if ( isset( $post[ $k ] ) ) {
			$data[ $k ] = trp_eagle_parse_date( $post[ $k ] );
		}
	}
	if ( ! empty( $data['eagle_bor'] ) ) {
		$data['eagle_year'] = (int) substr( $data['eagle_bor'], 0, 4 );
	}
	*/
	// Milestones. Board dates of a roster person go to the rank history (or stay here with no BSA ID): after the save, below.
	$boards = array();
	foreach ( array_keys( trp_eagle_date_fields() ) as $k ) {
		if ( ! isset( $post[ $k ] ) ) {
			continue;
		}
		$v = trp_eagle_parse_date( $post[ $k ] );
		if ( 'life_bor' === $k || 'eagle_bor' === $k ) {
			$was = $old ? (string) $old[ $k ] : '';
			if ( ! $roster_id ) {
				$data[ $k ] = $v;
			} elseif ( ( $same_person && (string) $v !== $was ) || ( ! $same_person && $v ) ) {
				$boards[ $k ] = $v;
			}
			continue;
		}
		$data[ $k ] = $v;
	}
	foreach ( trp_eagle_steps() as $k => $step ) {
		$data[ $step[2] ] = ! empty( $data[ $k ] ) || empty( $post[ $step[2] ] ) ? 0 : 1;
	}
	// Eagle year: from the board date, else as typed (for Eagles whose date is not known).
	$bor  = isset( $post['eagle_bor'] ) ? trp_eagle_parse_date( $post['eagle_bor'] ) : ( $old ? $old['eagle_bor'] : null );
	$year = isset( $post['eagle_year'] ) ? absint( $post['eagle_year'] ) : ( $old ? (int) $old['eagle_year'] : 0 );
	$data['eagle_year'] = $bor ? (int) substr( $bor, 0, 4 ) : ( $year >= 1910 && $year <= 2200 ? $year : null );
	$data['unit']          = $text( 'unit', 50 );
	$data['deceased']      = $text( 'deceased', 10 );
	$data['notes']         = isset( $post['notes'] ) ? sanitize_textarea_field( $post['notes'] ) : '';
	$data['skip_coh']      = empty( $post['skip_coh'] ) ? 0 : 1;
	$data['life_for_life'] = empty( $post['life_for_life'] ) ? 0 : 1;
	$data['have_portrait'] = empty( $post['have_portrait'] ) ? 0 : 1;
	$data['nest_private']  = empty( $post['nest_private'] ) ? 0 : 1;
	$arch                  = isset( $post['archived'] ) ? (string) $post['archived'] : 'auto';
	$data['archived']      = '1' === $arch ? 1 : ( '0' === $arch ? 0 : null );
	if ( ! empty( $post['remove_photo'] ) ) {
		$data['photo_id']  = null;
		$data['photo_url'] = null;
	}

	if ( ( ! $old || ! $old['roster_id'] ) && ! $roster_id && ( '' === ( $data['first_name'] ?? '' ) || '' === ( $data['last_name'] ?? '' ) ) ) {
		wp_die( esc_html__( 'First and last name are needed.', 'troop_press' ) );
	}
	// Names are read from the roster (1.23.0), not copied:
	// if ( ! $old && $roster_id ) {
	// 	$r                  = trp_eagle_roster( false );
	// 	$data['first_name'] = isset( $r[ $roster_id ] ) ? $r[ $roster_id ]['first_name'] : ( $data['first_name'] ?? '' );
	// 	$data['last_name']  = isset( $r[ $roster_id ] ) ? $r[ $roster_id ]['last_name'] : ( $data['last_name'] ?? '' );
	// }

	$now                = current_time( 'mysql', true );
	$data['updated_at'] = $now;
	if ( $old ) {
		$wpdb->update( trp_eagles_table(), $data, array( 'id' => $id ) );
	} else {
		$data['created_at'] = $now;
		$wpdb->insert( trp_eagles_table(), $data );
		$id = (int) $wpdb->insert_id;
	}

	/*
	Before 1.23.0: board dates were kept here and copied into the rank history.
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
	*/
	if ( $boards ) {
		$row = trp_eagle_row( $id );
		foreach ( $boards as $k => $v ) {
			trp_eagle_set_board( $row, $k, $v, false ); // The Eagle year was set above.
		}
	}
	if ( ! $roster_id ) {
		trp_eagle_link_all( array( $id ) ); // Match to the roster person they are, or add them as alumni.
	}
	trp_eagle_sync();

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
	<?php /* <p><?php esc_html_e( 'A CSV with a header row. Both of these work, and can be imported one after the other:', 'troop_press' ); ?></p> */ ?>
	<p><?php esc_html_e( 'A CSV with a header row, or a .sql file of INSERT statements (e.g. an export of the old T55Eagles table). Both of these work, and can be imported one after the other:', 'troop_press' ); ?></p>
	<ul class="ul-disc">
		<li><?php esc_html_e( 'The Eagles\' Nest list: EagleID, FirstName, MiddleName, LastName, Suffix, GoesBy, RankYear, RankDate, BSAID, Unit, ImageURL, COHDate, HavePortrait, SkipCOH, DOB, DeceasedYear, HighSchool, HSClass.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'The Eagle Tracker sheet: Archive, Status, BSA ID, First/Middle/Last Name, Suffix, Goes By, Date of Birth, Graduating Class, High School, Life BOR Date, Project Approved by T55 / District, Eagle SMC Date, Application Received…, Application Submit Date, Eagle BOR Date, Eagle COH Date.', 'troop_press' ); ?></li>
	</ul>
	<?php /* <p><?php esc_html_e( 'Rows are matched by EagleID, then BSA ID, then name and date. Blank cells never erase what is already saved. People are matched to roster scouts automatically; roster details win over the file.', 'troop_press' ); ?></p> */ ?>
	<p><?php esc_html_e( 'Rows are matched by EagleID, then BSA ID, then name and date. Blank cells never erase what is already saved. Everyone is matched to the roster person they are, or added to the roster as an alumnus. Roster details and rank dates win over the file; the file only fills blanks. For the project, SMC and application columns, "Yes" or "X" marks the step done with no date.', 'troop_press' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="trp_eagle_import">
		<?php wp_nonce_field( 'trp_eagle_import' ); ?>
		<input type="file" name="csv" accept=".csv,text/csv,.sql" required>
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
		'eagleprivacy'                            => 'nest_private',
		'privacy'                                 => 'nest_private',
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
		'created' => 0,
		'skipped' => array(),
	);
	$now    = current_time( 'mysql', true );

	// Everything already saved, for matching.
	$saved = array();
	// foreach ( (array) $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A ) as $row ) {
	// With the roster's names and the rank history's dates for linked people (1.23.0).
	foreach ( trp_eagle_rows() as $row ) {
		$saved[ (int) $row['id'] ] = $row;
	}
	$ident = array( 'bsa_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'goes_by', 'dob', 'high_school', 'hs_class' );
	// $roster = trp_eagle_roster( false );
	$roster = trp_eagle_roster( false, true ); // Adults too (an Eagle may be a leader now).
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
				$raw   = $value;
				$value = trp_eagle_parse_date( $value );
				if ( null === $value ) {
					// A step ticked off with no date ("Yes", "X", "✓"): done, date not known.
					$steps = trp_eagle_steps();
					if ( isset( $steps[ $col ] ) && in_array( strtolower( trim( $raw ) ), array( '1', 'true', 'yes', 'y', 'x', '✓', '✔', 'done' ), true ) ) {
						$d[ $steps[ $col ][2] ] = 1;
					}
					continue;
				}
			} elseif ( in_array( $col, array( 'legacy_id', 'bsa_id', 'eagle_year', 'hs_class' ), true ) ) {
				$value = absint( preg_replace( '/\D/', '', $value ) );
				if ( ! $value ) {
					continue;
				}
			} elseif ( in_array( $col, array( 'have_portrait', 'skip_coh', 'archived', 'nest_private' ), true ) ) {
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
			$set    = array();
			$have   = $saved[ $found ];
			$filled = false;
			if ( $have['roster_id'] ) {
				// A roster person: the file only fills what the roster and rank history lack.
				$filled = trp_eagle_fill_roster( (int) $have['roster_id'], $d );
				foreach ( array( 'life_bor', 'eagle_bor' ) as $k ) {
					if ( ! empty( $d[ $k ] ) && empty( $have[ $k ] ) ) {
						trp_eagle_set_board( $have, $k, $d[ $k ], false );
						$filled = true;
					}
				}
				if ( ! empty( $have['eagle_bor'] ) ) {
					unset( $d['eagle_year'] );
				}
				$d = array_diff_key( $d, array_flip( array_merge( $ident, array( 'life_bor', 'eagle_bor' ) ) ) );
			}
			foreach ( $d as $k => $v ) {
				if ( ! array_key_exists( $k, $saved[ $found ] ) || (string) $saved[ $found ][ $k ] !== (string) $v ) {
					$set[ $k ] = $v;
				}
			}
			if ( $set ) {
				$set['updated_at'] = $now;
				$wpdb->update( $table, $set, array( 'id' => $found ) );
				$saved[ $found ] = array_merge( $saved[ $found ], $set );
			}
			if ( $set || $filled ) {
				++$report['updated'];
			}
		}
	}

	// 1.23.0: every row is linked to a roster person: the one they clearly are, else added as alumni.
	$linked            = trp_eagle_link_all();
	$report['linked']  = $linked['matched'];
	$report['created'] = $linked['created'];
	trp_eagle_sync();
	return $report;

	// Before 1.23.0 (unmatched rows stayed off the roster):
	/*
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
	*/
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
	// $records = trp_eagle_read_csv( $tmp );
	// A .sql dump of the old T55Eagles table (INSERT statements) works too (0.4.23).
	$name    = isset( $_FILES['csv']['name'] ) ? strtolower( (string) $_FILES['csv']['name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$records = '.sql' === substr( $name, -4 ) ? trp_eagle_read_sql( $tmp ) : trp_eagle_read_csv( $tmp );
	if ( ! $records ) {
		wp_die( esc_html__( 'No rows found in that file. Use a CSV with a header row, or a .sql file of INSERT statements.', 'troop_press' ) );
	}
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

/**
 * Read a .sql dump (INSERT INTO t (col, ...) VALUES (...), (...); as many
 * statements as it has) into rows keyed by column name, like a CSV. NULL
 * becomes ''. Nothing in the file is run: it is only read as text.
 *
 * @param string $path File.
 * @return array[]
 */
function trp_eagle_read_sql( $path ) {
	$sql = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$sql = preg_replace( '/^\xEF\xBB\xBF/', '', $sql );
	$len = strlen( $sql );
	$out = array();
	$pos = 0;
	while ( preg_match( '/INSERT\s+INTO\s+[^(]+?\(([^)]*)\)\s*VALUES\s*/i', $sql, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
		$cols = array_map(
			function ( $c ) {
				return trim( $c, " \t\r\n`\"[]" );
			},
			explode( ',', $m[1][0] )
		);
		$i    = $m[0][1] + strlen( $m[0][0] );
		// Tuples until the closing semicolon.
		while ( $i < $len ) {
			while ( $i < $len && false !== strpos( " \t\r\n,", $sql[ $i ] ) ) {
				++$i;
			}
			if ( $i >= $len || ';' === $sql[ $i ] || '(' !== $sql[ $i ] ) {
				break;
			}
			++$i;
			$vals = array();
			while ( $i < $len ) {
				while ( $i < $len && false !== strpos( " \t\r\n", $sql[ $i ] ) ) {
					++$i;
				}
				if ( "'" === $sql[ $i ] ) {
					$v = '';
					++$i;
					while ( $i < $len ) {
						$ch = $sql[ $i ];
						if ( '\\' === $ch && $i + 1 < $len ) {
							$v .= $sql[ $i + 1 ];
							$i += 2;
							continue;
						}
						if ( "'" === $ch ) {
							if ( $i + 1 < $len && "'" === $sql[ $i + 1 ] ) { // '' is a quote.
								$v .= "'";
								$i += 2;
								continue;
							}
							++$i;
							break;
						}
						$v .= $ch;
						++$i;
					}
				} else {
					$start = $i;
					while ( $i < $len && ',' !== $sql[ $i ] && ')' !== $sql[ $i ] ) {
						++$i;
					}
					$v = trim( substr( $sql, $start, $i - $start ) );
					$v = 'NULL' === strtoupper( $v ) ? '' : $v;
				}
				$vals[] = $v;
				while ( $i < $len && false !== strpos( " \t\r\n", $sql[ $i ] ) ) {
					++$i;
				}
				if ( $i < $len && ',' === $sql[ $i ] ) {
					++$i;
					continue;
				}
				++$i; // The tuple's ")".
				break;
			}
			$row = array();
			foreach ( $cols as $n => $c ) {
				$row[ $c ] = isset( $vals[ $n ] ) ? (string) $vals[ $n ] : '';
			}
			$out[] = $row;
		}
		$pos = $i;
	}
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
		/*
		.trp-eg-st.st-6 { background: #1d6b3a; color: #fff; }
		.trp-eg-st.st-5 { background: #3c8c57; color: #fff; }
		.trp-eg-st.st-4, .trp-eg-st.st-3 { background: #cfe8d6; color: #10381f; }
		.trp-eg-st.st-2, .trp-eg-st.st-1 { background: #dbe7f6; color: #143a66; }
		.trp-eg-st.st--1 { background: #ececec; color: #50575e; }
		*/
		/* Status colours: Awarded blue, BOR red, Submitted green, Life for Life black; the earlier steps light tints. */
		/* Renumbered with Eagle SMC as 3 (0.4.25): same colours moved up one; SMC a pale teal between District and Received.
		.trp-eg { --eg6: #1f5fae; --eg5: #c62828; --eg4: #1e8a3c; --eg3: #b7e2c3; --eg2: #f9d29a; --eg1: #fbecb0; --eg0: #e4e6e8; --egm1: #1d2327; }
		*/
		.trp-eg { --eg7: #1f5fae; --eg6: #c62828; --eg5: #1e8a3c; --eg4: #b7e2c3; --eg3: #c4e6e6; --eg2: #f9d29a; --eg1: #fbecb0; --eg0: #e4e6e8; --egm1: #1d2327; }
		.trp-eg-st.st-7 { background: var(--eg7); color: #fff; }
		.trp-eg-st.st-6 { background: var(--eg6); color: #fff; }
		.trp-eg-st.st-5 { background: var(--eg5); color: #fff; }
		.trp-eg-st.st-4 { background: var(--eg4); color: #0b3d1a; }
		.trp-eg-st.st-3 { background: var(--eg3); color: #0d3b3b; }
		.trp-eg-st.st-2 { background: var(--eg2); color: #4d2a00; }
		.trp-eg-st.st-1 { background: var(--eg1); color: #4a3b00; }
		.trp-eg-st.st-0 { background: var(--eg0); color: #2c3338; }
		.trp-eg-st.st--1 { background: var(--egm1); color: #fff; }
		.trp-eg-table > tbody > tr > td.c-status { box-shadow: inset 5px 0 0 var(--eg0); padding-left: 12px; }
		.trp-eg-table > tbody > tr.st-7 > td.c-status { box-shadow: inset 5px 0 0 var(--eg7); }
		.trp-eg-table > tbody > tr.st-6 > td.c-status { box-shadow: inset 5px 0 0 var(--eg6); }
		.trp-eg-table > tbody > tr.st-5 > td.c-status { box-shadow: inset 5px 0 0 var(--eg5); }
		.trp-eg-table > tbody > tr.st-4 > td.c-status { box-shadow: inset 5px 0 0 #6cc488; }
		.trp-eg-table > tbody > tr.st-3 > td.c-status { box-shadow: inset 5px 0 0 #5fb3b3; }
		.trp-eg-table > tbody > tr.st-2 > td.c-status { box-shadow: inset 5px 0 0 #f0a64a; }
		.trp-eg-table > tbody > tr.st-1 > td.c-status { box-shadow: inset 5px 0 0 #e8c840; }
		.trp-eg-table > tbody > tr.st--1 > td.c-status { box-shadow: inset 5px 0 0 var(--egm1); }
		.trp-eg-table > tbody > tr.st-7 { background-image: linear-gradient(90deg, rgba(31,95,174,.07), rgba(31,95,174,0) 40%); }
		.trp-eg-table > tbody > tr.st-6 { background-image: linear-gradient(90deg, rgba(198,40,40,.08), rgba(198,40,40,0) 40%); }
		.trp-eg-table > tbody > tr.st-5 { background-image: linear-gradient(90deg, rgba(30,138,60,.08), rgba(30,138,60,0) 40%); }
		.trp-eg-table > tbody > tr.st--1 { background-image: linear-gradient(90deg, rgba(29,35,39,.07), rgba(29,35,39,0) 40%); }
		.trp-eg-legend .trp-eg-st { margin: 0 4px 4px 0; }
		/* Step dots. */
		.trp-eg-dots { display: flex; gap: 4px; margin-top: 4px; }
		.trp-eg-dot { width: 13px; height: 13px; padding: 0; border-radius: 50%; border: 2px solid #8c8f94; background: #fff; cursor: pointer; }
		.trp-eg-dot:hover, .trp-eg-dot:focus { border-color: #2271b1; box-shadow: 0 0 0 2px rgba(34,113,177,.3); outline: 0; }
		.trp-eg-dot.is-done { background: #1e8a3c; border-color: #1e8a3c; }
		.trp-eg-dot.is-nodate { background: radial-gradient(circle, #fff 0 2px, #1e8a3c 2.5px); }
		.trp-eg-pop { position: absolute; z-index: 100000; background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; box-shadow: 0 4px 16px rgba(0,0,0,.18); padding: 10px 12px; display: flex; flex-direction: column; gap: 8px; min-width: 220px; }
		.trp-eg-pop[hidden] { display: none; }
		.trp-eg-pop.is-busy { opacity: .6; pointer-events: none; }
		.trp-eg-pop-btns { display: flex; gap: 6px; align-items: center; }
		/* Board / COH dates typed in the list. */
		.trp-eg-inline { font-size: 12px; min-height: 26px; padding: 0 4px; border-color: transparent; background: transparent; }
		.trp-eg-inline:hover, .trp-eg-inline:focus { border-color: #8c8f94; background: #fff; }
		.trp-eg-inline:invalid, .trp-eg-inline[value=""] { color: #8c8f94; }
		.trp-eg-inline.is-saved { border-color: #1e8a3c; background: #edfaef; }
		.trp-eg-table .c-school { white-space: normal; min-width: 120px; }
		/* Photos in the list. */
		.trp-eg-pic, .trp-eg-drop { padding: 0; border: 0; background: none; cursor: pointer; flex: none; }
		.trp-eg-pic img { display: block; }
		.trp-eg-drop { display: flex; align-items: center; justify-content: center; color: #8c8f94; border: 1px dashed #a7aaad; }
		.trp-eg-drop .dashicons { font-size: 16px; width: 16px; height: 16px; }
		.trp-eg-drop:hover, .trp-eg-drop:focus, .trp-eg-drop.is-over { border-color: #2271b1; color: #2271b1; background: #e7f0f8; outline: 0; }
		.trp-eg-drop.is-busy { cursor: progress; }
		.trp-eg-drop.is-busy .dashicons { animation: trp-eg-spin 1s linear infinite; }
		.trp-eg-drop.is-busy .dashicons::before { content: "\f463"; }
		@keyframes trp-eg-spin { to { transform: rotate(360deg); } }
		.trp-eg-over { position: fixed; inset: 0; z-index: 100001; background: rgba(0,0,0,.72); display: flex; align-items: center; justify-content: center; padding: 30px; }
		.trp-eg-over[hidden] { display: none; }
		.trp-eg-view { margin: 0; text-align: center; cursor: zoom-out; }
		.trp-eg-view img { max-width: calc(100vw - 60px); max-height: calc(100vh - 110px); border-radius: 4px; box-shadow: 0 6px 30px rgba(0,0,0,.5); background: #fff; }
		.trp-eg-view figcaption { color: #fff; margin-top: 10px; font-size: 14px; }
		.trp-eg-view figcaption a, .trp-eg-view figcaption .button-link { color: #9ec2e6; }
		.trp-eg-upbox { background: #fff; border-radius: 6px; padding: 18px 22px; width: min(420px, 100%); box-shadow: 0 6px 30px rgba(0,0,0,.4); }
		.trp-eg-upbox h2 { margin: 0 0 12px; font-size: 16px; }
		.trp-eg-zone { border: 2px dashed #a7aaad; border-radius: 6px; padding: 22px; text-align: center; color: #50575e; }
		.trp-eg-zone.is-over { border-color: #2271b1; background: #e7f0f8; }
		.trp-eg-zone .dashicons { font-size: 40px; width: 40px; height: 40px; color: #8c8f94; }
		.trp-eg-zone p { margin: 6px 0; }
		/* Milestones on the edit page: two columns of compact boxes. */
		.trp-eg-ms { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; max-width: 980px; margin-bottom: 10px; }
		.trp-eg-ms-col { border: 1px solid #dcdcde; border-radius: 6px; background: #fff; padding: 6px 14px 10px; margin: 0; }
		.trp-eg-ms-col legend { font-weight: 600; padding: 0 6px; font-size: 14px; }
		.trp-eg-ms-box { padding: 8px 0; border-bottom: 1px solid #f0f0f1; display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; }
		.trp-eg-ms-box:last-child { border-bottom: 0; }
		.trp-eg-ms-label { flex: 0 0 100%; font-weight: 600; font-size: 13px; }
		.trp-eg-ms-box .description { flex: 0 0 100%; margin: 0; }
		.trp-eg-nodate { font-size: 12px; color: #50575e; }
		.trp-eg-nodate input:disabled + * , .trp-eg-nodate:has(input:disabled) { opacity: .55; }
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
		.trp-eg-table > tbody > tr.is-odd { background-color: #f6f7f7; }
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
		/* Phones in portrait (0.4.55): each person is a stacked card, no scrolling sideways.
		   Status | Photo + name, DOB | Life BOR, Active | POR; School, Eagle BOR, COH and the details show with Details. */
		@media (max-width: 782px) and (orientation: portrait) {
			.trp-eg-scrollbox .trp-eg-scroll { overflow-x: visible; }
			.trp-eg-hbar, .trp-eg-hbar.is-needed { display: none; }
			.trp-eg-table, .trp-eg-table > tbody { display: block; width: 100%; }
			.trp-eg-table > thead { display: none; }
			.trp-eg-table > tbody > tr { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); border-top: 1px solid #dcdcde; }
			.trp-eg-table > tbody > tr.trp-eg-more { display: block; border-top: 0; }
			.trp-eg-table > tbody > tr.trp-eg-more[hidden] { display: none; }
			.trp-eg-table > tbody > tr > td { display: block; min-width: 0; white-space: normal; padding: 6px 8px; border: 0; }
			.trp-eg-table .c-name, .trp-eg-table .c-status, .trp-eg-table .c-school { min-width: 0; }
			.trp-eg-table td[data-label]::before { content: attr(data-label); display: block; font-size: 11px; color: #646970; font-weight: 400; }
			.trp-eg-table .c-status { order: 1; } .trp-eg-table .c-name { order: 2; }
			.trp-eg-table .c-dob { order: 3; } .trp-eg-table .c-life { order: 4; }
			.trp-eg-table .c-active { order: 5; } .trp-eg-table .c-por { order: 6; }
			.trp-eg-table .c-school { order: 7; } .trp-eg-table .c-eagle { order: 8; } .trp-eg-table .c-coh { order: 9; }
			.trp-eg-table > tbody > tr:not(.is-open) > td.c-school,
			.trp-eg-table > tbody > tr:not(.is-open) > td.c-eagle,
			.trp-eg-table > tbody > tr:not(.is-open) > td.c-coh { display: none; }
			.trp-eg-table > tbody > tr > td.c-school { grid-column: 1 / -1; }
			.trp-eg-table > tbody > tr.trp-eg-more > td.c-pad { display: none; }
			.trp-eg-table > tbody > tr.trp-eg-more > td { padding: 0 8px 10px; }
			.trp-eg-table .c-date input[type=date] { max-width: 100%; }
			.trp-eg-details { gap: 4px 14px; }
			.trp-eg-tools select { max-width: 100%; }
			.trp-eg-tools input[type=search] { flex: 1 1 100%; width: 100%; min-width: 0; }
		}
	</style>
	<?php
}
