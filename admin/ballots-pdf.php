<?php
/**
 * Ballots as a PDF (admin-post.php?action=trp_el_pdf&election=N[&patrol=N][&blank=1]).
 *
 * The same ballots as the printable page (trp_el_handle_print), one per
 * page, drawn with FPDF (vendor/fpdf). The layout here mirrors
 * trp_el_print_ballot() / trp_el_print_section(): change both together.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text for FPDF's core fonts, which use Windows-1252 (covers accents, – and ·).
 *
 * @param string $text UTF-8 text.
 * @return string
 */
function trp_pdf_text( $text ) {
	$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$out  = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'windows-1252//TRANSLIT', $text ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unconvertible characters.
	return false !== $out ? $out : mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' );
}

/**
 * Position description (HTML) as plain lines.
 *
 * @param string $html Description.
 * @return string
 */
function trp_pdf_plain( $html ) {
	$html = preg_replace( '#<li[^>]*>#i', "\n• ", (string) $html );
	$html = preg_replace( '#<br\s*/?>|</p>|</li>|</h\d>|</div>#i', "\n", $html );
	$text = wp_strip_all_tags( $html );
	$text = preg_replace( "/[ \t]+/", ' ', $text );
	return trim( preg_replace( "/\n\s*\n+/", "\n", $text ) );
}

/**
 * Download the ballots as one PDF.
 */
function trp_el_handle_pdf() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only download.
	$election = trp_el_get( isset( $_GET['election'] ) ? absint( $_GET['election'] ) : 0 );
	if ( ! $election ) {
		wp_die( esc_html__( 'Election not found.', 'troop_press' ) );
	}
	$blank  = ! empty( $_GET['blank'] );
	$patrol = isset( $_GET['patrol'] ) ? absint( $_GET['patrol'] ) : 0;
	// phpcs:enable

	$pages = trp_el_ballot_pages( $election, $blank, $patrol );
	if ( ! $pages ) {
		wp_die( esc_html__( 'No ballots to print. Load voters on the Candidates & voters tab.', 'troop_press' ) );
	}

	$pdf  = trp_el_ballots_pdf( $election, $pages, trp_el_candidates( (int) $election['id'] ), trp_el_ballot_positions() );
	$name = $election['title'] . ' - ' . ( $blank ? 'Blank ballot' : 'Ballots' );
	if ( $patrol ) {
		global $wpdb;
		$name .= ' - ' . $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}trp_patrols WHERE id = %d", $patrol ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	$pdf->Output( 'D', sanitize_file_name( $name ) . '.pdf', true );
	exit;
}
add_action( 'admin_post_trp_el_pdf', 'trp_el_handle_pdf' );

/**
 * Build the PDF: US Letter, one ballot per page.
 *
 * @param array   $election  Election.
 * @param array[] $pages     From trp_el_ballot_pages().
 * @param array   $cands     Candidates.
 * @param array   $positions From trp_el_ballot_positions().
 * @return FPDF
 */
function trp_el_ballots_pdf( $election, $pages, $cands, $positions ) {
	if ( ! class_exists( 'FPDF' ) ) {
		if ( ! defined( 'FPDF_FONTPATH' ) ) {
			define( 'FPDF_FONTPATH', TRP_PATH . 'vendor/fpdf/font/' );
		}
		require_once TRP_PATH . 'vendor/fpdf/fpdf.php';
	}

	$pdf = new FPDF( 'P', 'pt', 'Letter' );
	$pdf->SetTitle( trp_pdf_text( $election['title'] ) );
	$pdf->SetCreator( 'TroopPress' );
	$pdf->SetAutoPageBreak( false ); // One ballot per page; each is drawn to fit.
	$pdf->SetMargins( 36, 36, 36 );
	$pdf->SetDrawColor( 0 );
	$pdf->SetLineWidth( 0.8 );

	foreach ( $pages as $page ) {
		$pdf->AddPage();
		trp_el_pdf_ballot( $pdf, $election, $page, $cands, $positions );
	}
	return $pdf;
}

/**
 * One ballot (mirrors trp_el_print_ballot()).
 *
 * @param FPDF  $pdf       Document.
 * @param array $election  Election.
 * @param array $page      One ballot (see trp_el_ballot_pages()).
 * @param array $cands     Candidates.
 * @param array $positions Positions.
 * @return float Bottom of the ballot (pt).
 */
function trp_el_pdf_ballot( $pdf, $election, $page, $cands, $positions ) {
	$m        = 36;
	$w        = $pdf->GetPageWidth() - 2 * $m;
	$spl_rule = trp_el_spl_rule( $election['spl_method'] );
	$pl_rule  = trp_el_pl_rule( $election['pl_method'] );
	$named    = ! (int) $election['anonymous'];

	// Unit and election, above the box.
	$pdf->SetXY( $m, $m );
	$pdf->SetFont( 'Helvetica', '', 8.5 );
	$pdf->SetTextColor( 70 );
	$pdf->Cell( $w, 12, trp_pdf_text( trim( trp_unit_name() . ' · ' . $election['title'], ' ·' ) ), 0, 1, 'C' );
	$pdf->SetTextColor( 0 );
	$top = $pdf->GetY() + 2;

	// Header: voter's name and patrol, a line to write on when blank.
	$pdf->SetFont( 'Helvetica', 'B', 11 );
	$parts = array();
	if ( $named ) {
		$parts[] = array( trp_pdf_text( __( 'Voter\'s Full Name', 'troop_press' ) ), 0 );
		$parts[] = '' !== $page['name'] ? array( trp_pdf_text( $page['name'] ), 0 ) : array( '', 160 );
	}
	$parts[] = array( trp_pdf_text( __( 'Patrol:', 'troop_press' ) ), 0 );
	$parts[] = '' !== $page['patrol'] ? array( trp_pdf_text( $page['patrol'] ), 0 ) : array( '', 90 );
	$gap     = 14;
	$total   = 0;
	foreach ( $parts as $i => $part ) {
		$parts[ $i ][1] = $part[1] ? $part[1] : $pdf->GetStringWidth( $part[0] );
		$total         += $parts[ $i ][1] + ( $i ? $gap : 0 );
	}
	// Name and patrol as two groups with more room between them.
	$total += $named ? 24 : 0;
	$x      = $m + ( $w - $total ) / 2;
	$base   = $top + 18;
	foreach ( $parts as $i => $part ) {
		if ( '' === $part[0] ) {
			$pdf->Line( $x, $base + 2, $x + $part[1], $base + 2 );
		} else {
			$pdf->Text( $x, $base, $part[0] );
		}
		$x += $part[1] + $gap + ( $named && 1 === $i ? 24 : 0 );
	}
	$y = $top + 28;
	$pdf->Line( $m, $y, $m + $w, $y );

	$sections = array();
	if ( $page['spl'] ) {
		$sections[] = array(
			$positions['spl'],
			__( 'Senior Patrol Leader', 'troop_press' ),
			__( 'One (1) Position Open', 'troop_press' ),
			array_filter(
				$cands,
				function ( $c ) {
					return 'spl' === $c['race'];
				}
			),
			false,
			$spl_rule['count'],
			1,
		);
	}
	if ( null !== $page['pl'] ) {
		$pool       = 'pool' === $pl_rule['scope'];
		$sections[] = array(
			$positions['pl'],
			__( 'Patrol Leader', 'troop_press' ),
			$pool ? __( 'One (1) Position Open per Regular Patrol', 'troop_press' ) : __( 'One (1) Position Open in your patrol', 'troop_press' ),
			array_filter(
				$cands,
				function ( $c ) use ( $page, $pool ) {
					return 'pl' === $c['race'] && ( $pool || (int) $c['patrol_id'] === (int) $page['pl'] );
				}
			),
			$page['osp'],
			$pl_rule['count'],
			(int) $election['pl_seats'],
		);
	}

	foreach ( $sections as $i => $s ) {
		$y = trp_el_pdf_section( $pdf, $m, $w, $y, $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], (int) $election['max_ranks'] );
		if ( $i < count( $sections ) - 1 ) {
			$pdf->Line( $m, $y, $m + $w, $y );
		}
	}
	$pdf->Rect( $m, $top, $w, $y - $top );
	return $y;
}

/**
 * One section: SPL or PL (mirrors trp_el_print_section()).
 *
 * @return float Y below the section.
 */
function trp_el_pdf_section( $pdf, $m, $w, $y, $position, $fallback_title, $open, $cands, $osp, $count, $seats, $max_ranks ) {
	$inner   = $w - 24;
	$columns = 'plurality' === $count ? 1 : max( 1, $max_ranks );

	$pdf->SetXY( $m, $y + 8 );
	$pdf->SetFont( 'Helvetica', 'B', 13 );
	$pdf->Cell( $w, 16, trp_pdf_text( $position ? $position['title'] : $fallback_title ), 0, 1, 'C' );
	$pdf->SetFont( 'Helvetica', '', 10 );
	$pdf->SetX( $m );
	$pdf->Cell( $w, 13, trp_pdf_text( $open ), 0, 1, 'C' );

	$pdf->SetFont( 'Helvetica', '', 9 );
	if ( $position && $position['description'] ) {
		$pdf->SetXY( $m + 12, $pdf->GetY() + 3 );
		$pdf->MultiCell( $inner, 11, trp_pdf_text( trp_pdf_plain( $position['description'] ) ), 0, 'C' );
	}
	if ( $osp ) {
		$pdf->SetXY( $m + 12, $pdf->GetY() + 3 );
		$pdf->MultiCell( $inner, 11, trp_pdf_text( __( 'If you wish to move to an Older Scout Patrol (OSP), you may select that as a preference.', 'troop_press' ) ), 0, 'C' );
	}

	// Candidate table: names on the left, a box per choice.
	$rows = array();
	foreach ( $cands as $c ) {
		$rows[] = trp_pdf_text( trp_el_name( $c ) );
	}
	if ( $osp ) {
		$rows[] = trp_pdf_text( __( 'Move to OS Patrol', 'troop_press' ) );
	}
	$pdf->SetFont( 'Helvetica', '', 10 );
	$name_w = 110;
	foreach ( $rows as $label ) {
		$name_w = max( $name_w, $pdf->GetStringWidth( $label ) + 12 );
	}
	$col_w = 62;
	$x0    = $m + ( $w - ( $name_w + $columns * $col_w ) ) / 2;
	$ty    = $pdf->GetY() + 8;

	$pdf->SetFont( 'Helvetica', '', 9 );
	for ( $i = 1; $i <= $columns; $i++ ) {
		$pdf->SetXY( $x0 + $name_w + ( $i - 1 ) * $col_w, $ty );
		$pdf->Cell( $col_w, 12, trp_pdf_text( 1 === $columns ? __( 'Vote', 'troop_press' ) : trp_el_ordinal( $i ) ), 0, 0, 'C' );
	}
	$ty += 14;
	$pdf->SetFont( 'Helvetica', '', 10 );
	$pdf->SetLineWidth( 0.6 );
	foreach ( $rows as $label ) {
		$pdf->SetXY( $x0, $ty );
		$pdf->Cell( $name_w - 8, 17, $label, 0, 0, 'R' );
		for ( $i = 1; $i <= $columns; $i++ ) {
			$cx = $x0 + $name_w + ( $i - 0.5 ) * $col_w;
			$pdf->Rect( $cx - 5.5, $ty + 3, 11, 11 );
		}
		$ty += 17;
	}
	$pdf->SetLineWidth( 0.8 );

	$pdf->SetFont( 'Helvetica', '', 8.5 );
	$pdf->SetXY( $m + 12, $ty + 6 );
	$pdf->MultiCell( $inner, 10.5, trp_pdf_text( trp_el_count_explained( $count, $seats ) ), 0, 'C' );
	if ( 'seats' === $count ) {
		$pdf->SetFont( 'Helvetica', 'B', 8.5 );
		$pdf->SetX( $m + 12 );
		$pdf->MultiCell( $inner, 10.5, trp_pdf_text( __( 'EVERY ATTEMPT WILL BE MADE TO ASSIGN SCOUTS TO THEIR FIRST CHOICE PATROL LEADER', 'troop_press' ) ), 0, 'C' );
	}
	return $pdf->GetY() + 8;
}
