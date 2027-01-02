<?php
/**
 * Public Positions of Responsibility page (0.4.61).
 *
 * [trp_positions roster="/youth-leadership/por-roster/" apply="/positions-of-responsibility/apply/"]
 *
 * One card per active youth position (main positions; sub-positions are listed
 * inside their parent): job description, expectations, qualifications (the
 * application requirements plus free text), who it reports to, who reports to
 * it, adult mentor positions with whoever holds them now, and resources.
 * No youth names: the roster page link is for that.
 *
 * Looks: the patrols styles (trp_patrols_css(), same colour setting) plus
 * assets/positions.css, printed in the page.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Youth positions, for "Reports to".
 *
 * @return array id => label
 */
function trp_por_page_youth_options() {
	$out = array();
	foreach ( trp_app_all_positions() as $id => $row ) {
		if ( 'youth' === $row['category'] && (int) $row['is_active'] ) {
			$out[ $id ] = $row['label'];
		}
	}
	return $out;
}

/**
 * Adult positions, for "Adult mentors".
 *
 * @return array id => label
 */
function trp_por_page_adult_options() {
	$out = array();
	foreach ( trp_app_all_positions() as $id => $row ) {
		if ( 'adult' === $row['category'] && (int) $row['is_active'] ) {
			$out[ $id ] = $row['label'];
		}
	}
	return $out;
}

/**
 * A text box for the page: HTML as typed, or plain lines as a list
 * (one line = a paragraph). Bare web addresses become links.
 *
 * @param string $text Saved value.
 * @return string Safe HTML ('' when empty).
 */
function trp_por_page_text( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return '';
	}
	if ( $text === wp_strip_all_tags( $text ) ) {
		$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $text ) ), 'strlen' ) );
		if ( count( $lines ) > 1 ) {
			$items = array();
			foreach ( $lines as $line ) {
				$items[] = '<li>' . make_clickable( esc_html( preg_replace( '/^[-*•]\s*/u', '', $line ) ) ) . '</li>';
			}
			$text = '<ul>' . implode( '', $items ) . '</ul>';
		} else {
			$text = '<p>' . make_clickable( esc_html( $lines[0] ) ) . '</p>';
		}
	} else {
		$text = make_clickable( wpautop( $text ) );
	}
	return wp_kses_post( $text );
}

/**
 * Who holds these adult positions now (a main position includes its sub-positions).
 *
 * @param int[] $ids Position IDs.
 * @return array position id => names[]
 */
function trp_por_page_holders( $ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
	if ( ! $ids ) {
		return array();
	}
	$P   = $wpdb->prefix;
	$in  = implode( ',', $ids );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are ints; the now-condition is prepared.
	$rows = $wpdb->get_results(
		"SELECT a.position_id, pos.parent_id, r.first_name, r.goes_by, r.last_name
		FROM {$P}trp_assignments a
		JOIN {$P}trp_positions pos ON pos.id = a.position_id
		JOIN {$P}trp_roster r ON r.id = a.roster_id
		WHERE ( a.position_id IN ( {$in} ) OR pos.parent_id IN ( {$in} ) )
			AND r.status = 'active'
			AND " . trp_assignment_now_sql( 'a' ) . '
		ORDER BY r.last_name, r.first_name',
		ARRAY_A
	);
	// phpcs:enable
	$out = array();
	foreach ( (array) $rows as $row ) {
		$name = trp_por_display_name( $row, 'full' );
		foreach ( array( (int) $row['position_id'], (int) $row['parent_id'] ) as $key ) {
			if ( in_array( $key, $ids, true ) && ( ! isset( $out[ $key ] ) || ! in_array( $name, $out[ $key ], true ) ) ) {
				$out[ $key ][] = $name;
			}
		}
	}
	return $out;
}

/**
 * The position's picture, or its abbreviation in a circle.
 *
 * @param array $pos  Position row.
 * @param int   $size Pixels.
 * @return string HTML.
 */
function trp_por_page_badge( $pos, $size = 88 ) {
	if ( ! empty( $pos['image_id'] ) ) {
		$img = wp_get_attachment_image( (int) $pos['image_id'], 'medium', false, array( 'alt' => '', 'loading' => 'lazy' ) );
		if ( $img ) {
			return '<span class="trp-pt-logo" style="--s:' . (int) $size . 'px">' . $img . '</span>';
		}
	}
	$ini = '' !== (string) $pos['abbreviation'] ? $pos['abbreviation'] : mb_substr( (string) $pos['title'], 0, 2 );
	$hue = hexdec( substr( md5( (string) $pos['title'] ), 0, 2 ) ) * 360 / 255;
	return '<span class="trp-pt-logo is-initials trp-pos-ini" style="--s:' . (int) $size . 'px;--h:' . (int) $hue . ';--n:' . max( 2, mb_strlen( $ini ) ) . '" aria-hidden="true">' . esc_html( mb_strtoupper( $ini ) ) . '</span>';
}

/** Styles for the page, printed once. */
function trp_por_page_css() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	$css  = (string) @file_get_contents( __DIR__ . '/assets/positions.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own file.
	return ( function_exists( 'trp_patrols_css' ) ? trp_patrols_css() : '' ) . ( '' !== $css ? '<style id="trp-pos-css">' . $css . '</style>' : '' );
}

/**
 * [trp_positions]
 *
 * @param array $atts roster (POR roster page URL), apply (application page URL).
 * @return string HTML.
 */
function trp_positions_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'roster' => '',
			'apply'  => '',
		),
		$atts,
		'trp_positions'
	);

	$all     = trp_app_all_positions( true );
	$main    = array();
	$subs    = array();
	$leads   = array(); // id => positions reporting to it.
	$mentors = array();
	foreach ( $all as $id => $pos ) {
		if ( 'youth' !== $pos['category'] || ! (int) $pos['is_active'] ) {
			continue;
		}
		if ( null === $pos['parent_id'] ) {
			$main[ $id ] = $pos;
		} else {
			$subs[ (int) $pos['parent_id'] ][ $id ] = $pos;
		}
		if ( ! empty( $pos['reports_to_id'] ) ) {
			$leads[ (int) $pos['reports_to_id'] ][] = $id;
		}
		foreach ( trp_csv_list( $pos['mentor_ids'] ) as $m ) {
			$mentors[ (int) $m ] = (int) $m;
		}
	}
	if ( ! $main ) {
		return '';
	}
	$holders = trp_por_page_holders( $mentors );
	$methods = trp_selection_methods();
	$open    = trp_app_is_open();
	$apply   = '' !== $atts['apply'] ? esc_url( $atts['apply'] ) : '';

	// A position reached by a link: its main position's card (sub-positions sit inside it).
	$anchor = function ( $id ) use ( $all ) {
		$id = (int) $id;
		if ( ! isset( $all[ $id ] ) ) {
			return '';
		}
		$top = null === $all[ $id ]['parent_id'] ? $all[ $id ] : ( $all[ (int) $all[ $id ]['parent_id'] ] ?? $all[ $id ] );
		return 'por-' . sanitize_title( $top['title'] );
	};
	$link = function ( $id ) use ( $all, $anchor ) {
		$id = (int) $id;
		if ( ! isset( $all[ $id ] ) ) {
			return '';
		}
		$label = esc_html( $all[ $id ]['label'] );
		return 'youth' === $all[ $id ]['category'] && (int) $all[ $id ]['is_active'] ? '<a href="#' . esc_attr( $anchor( $id ) ) . '">' . $label . '</a>' : $label;
	};

	$h = trp_por_page_css() . '<div class="trp-pt trp-pos">';

	if ( $open ) {
		$s     = trp_get_settings();
		$term  = trp_app_term( $s );
		$label = trp_term_label( $term['start'] );
		$h    .= '<div class="trp-pos-notice"><div>';
		if ( '' !== (string) $s['apps_close'] ) {
			/* translators: 1: term, 2: date */
			$h .= esc_html( sprintf( __( 'Applications for %1$s are open until %2$s.', 'troop_press' ), $label, wp_date( get_option( 'date_format' ), strtotime( $s['apps_close'] . ' 12:00:00' ) ) ) );
		} else {
			/* translators: %s: term */
			$h .= esc_html( sprintf( __( 'Applications for %s are open.', 'troop_press' ), $label ) );
		}
		$h .= '</div>' . ( $apply ? '<a class="trp-pt-btn trp-pos-apply" href="' . $apply . '">' . esc_html__( 'Apply now', 'troop_press' ) . '</a>' : '' ) . '</div>';
	}

	// Jump list.
	$h .= '<nav class="trp-pt-nav trp-pos-nav" aria-label="' . esc_attr__( 'Positions', 'troop_press' ) . '">';
	foreach ( $main as $id => $pos ) {
		$h .= '<a class="trp-pt-pill" href="#' . esc_attr( $anchor( $id ) ) . '">' . esc_html( $pos['title'] ) . '</a>';
	}
	$h .= '</nav>';
	if ( '' !== $atts['roster'] ) {
		$h .= '<p class="trp-pos-roster"><a href="' . esc_url( $atts['roster'] ) . '">' . esc_html__( 'See who holds each position on the POR roster', 'troop_press' ) . ' <span aria-hidden="true">→</span></a></p>';
	}

	foreach ( $main as $id => $pos ) {
		$sec = function ( $title, $body, $cls = '' ) {
			return '' === $body ? '' : '<div class="trp-pos-sec ' . esc_attr( $cls ) . '"><h3 class="trp-pos-h">' . esc_html( $title ) . '</h3>' . $body . '</div>';
		};

		// Main column.
		$about = trp_por_page_text( $pos['description'] );
		$expect = trp_por_page_text( $pos['expectations'] );
		$roles = '';
		if ( ! empty( $subs[ $id ] ) ) {
			$items = array();
			foreach ( $subs[ $id ] as $sub ) {
				$txt     = trp_por_page_text( $sub['description'] );
				$items[] = '<li><strong>' . esc_html( $sub['title'] ) . '</strong>' . ( '' !== $txt ? '<div class="trp-pos-role-text">' . $txt . '</div>' : '' ) . '</li>';
			}
			$roles = '<ul class="trp-pos-roles">' . implode( '', $items ) . '</ul>';
		}
		$main_col = $sec( __( 'About the job', 'troop_press' ), $about ) . $sec( __( 'Expectations', 'troop_press' ), $expect ) . $sec( __( 'Roles', 'troop_press' ), $roles );

		// Side column.
		$quals = array();
		foreach ( trp_app_requirements( $pos ) as $req ) {
			$quals[] = '<li' . ( 'preferred' === $req['level'] ? ' class="is-preferred"' : '' ) . '>' . esc_html( $req['text'] ) . '</li>';
		}
		$qual_html = ( $quals ? '<ul>' . implode( '', $quals ) . '</ul>' : '' ) . trp_por_page_text( $pos['qualifications'] );

		$reports = ! empty( $pos['reports_to_id'] ) ? '<p>' . $link( $pos['reports_to_id'] ) . '</p>' : '';
		$led     = array();
		foreach ( array_merge( $leads[ $id ] ?? array(), ...array_map( fn( $sid ) => $leads[ $sid ] ?? array(), array_keys( $subs[ $id ] ?? array() ) ) ) as $lid ) {
			$led[ $lid ] = '<li>' . $link( $lid ) . '</li>';
		}
		$mentor_html = '';
		$mids        = array_map( 'intval', trp_csv_list( $pos['mentor_ids'] ) );
		if ( $mids ) {
			$items = array();
			foreach ( $mids as $mid ) {
				if ( ! isset( $all[ $mid ] ) ) {
					continue;
				}
				$names   = $holders[ $mid ] ?? array();
				$items[] = '<li><span class="trp-pos-mentor-role">' . esc_html( $all[ $mid ]['label'] ) . '</span>' . ( $names ? '<span class="trp-pos-mentor-name">' . esc_html( implode( ', ', $names ) ) . '</span>' : '' ) . '</li>';
			}
			$mentor_html = $items ? '<ul class="trp-pos-mentors">' . implode( '', $items ) . '</ul>' : '';
		}
		$side_col = $sec( __( 'Qualifications', 'troop_press' ), $qual_html )
			. $sec( __( 'Reports to', 'troop_press' ), $reports )
			. $sec( __( 'Leads', 'troop_press' ), $led ? '<ul>' . implode( '', $led ) . '</ul>' : '' )
			. $sec( __( 'Adult mentors', 'troop_press' ), $mentor_html )
			. $sec( __( 'Resources', 'troop_press' ), trp_por_page_text( $pos['resources'] ), 'trp-pos-res' );

		$method = $methods[ $pos['selection_method'] ] ?? '';
		if ( 'coordinator' === $pos['selection_method'] ) {
			$method = __( 'Appointed', 'troop_press' );
		}
		$h .= '<article class="trp-pos-card" id="' . esc_attr( $anchor( $id ) ) . '">';
		$h .= '<header class="trp-pos-head">' . trp_por_page_badge( $pos, 88 ) . '<div class="trp-pos-head-text"><h2 class="trp-pos-title">' . esc_html( $pos['title'] ) . '</h2><div class="trp-pos-meta">';
		if ( '' !== (string) $pos['abbreviation'] ) {
			$h .= '<span class="trp-pt-chip is-strong">' . esc_html( $pos['abbreviation'] ) . '</span>';
		}
		if ( '' !== $method ) {
			$h .= '<span class="trp-pt-chip">' . esc_html( $method ) . '</span>';
		}
		if ( (int) $pos['allows_multiple'] ) {
			$h .= '<span class="trp-pos-multi">' . esc_html__( 'More than one scout', 'troop_press' ) . '</span>';
		}
		$h .= '</div></div>';
		if ( $open && $apply && (int) $pos['accepts_applications'] ) {
			$h .= '<a class="trp-pt-btn trp-pos-apply" href="' . $apply . '">' . esc_html__( 'Apply', 'troop_press' ) . '</a>';
		}
		$h .= '</header>';
		if ( '' !== $main_col || '' !== $side_col ) {
			$h .= '<div class="trp-pos-body' . ( '' === $main_col ? ' is-side-only' : '' ) . ( '' === $side_col ? ' is-main-only' : '' ) . '">';
			$h .= '' !== $main_col ? '<div class="trp-pos-main">' . $main_col . '</div>' : '';
			$h .= '' !== $side_col ? '<aside class="trp-pos-side">' . $side_col . '</aside>' : '';
			$h .= '</div>';
		}
		$h .= '</article>';
	}
	return $h . '</div>';
}
add_shortcode( 'trp_positions', 'trp_positions_shortcode' );
