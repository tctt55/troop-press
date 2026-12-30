<?php
/**
 * Merit Badges > Survey tab (send the counselor survey, see answers) and the
 * coverage report as a PDF (0.4.53).
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/** Counselors asked in the survey: on the latest list (or added by hand) and active on the roster. */
function trp_mbc_survey_people() {
	return array_filter(
		trp_mbc_counselors(),
		function ( $c ) {
			return ( (int) $c['on_latest'] || 'manual' === $c['source'] ) && 'active' === $c['status'];
		}
	);
}

/* ----- The Survey tab ----- */

function trp_mbc_tab_survey() {
	$people   = trp_mbc_survey_people();
	$badges   = trp_mbc_badges();
	$edit     = trp_can( 'merit', 'edit' );
	$answered = 0;
	$yes      = 0;
	$sent     = 0;
	foreach ( $people as $c ) {
		$sent     += $c['survey_sent_at'] ? 1 : 0;
		$answered += $c['surveyed_at'] ? 1 : 0;
		$yes      += $c['surveyed_at'] && '1' === (string) $c['active'] ? 1 : 0;
	}
	$fmt = function ( $gmt ) {
		return $gmt ? mysql2date( 'M j', get_date_from_gmt( $gmt ) ) : '';
	};
	?>
	<p class="trp-mbc-sum">
		<?php
		/* translators: 1: counselors, 2: emailed, 3: answered, 4: actively counseling */
		echo esc_html( sprintf( __( '%1$d counselors · %2$d emailed · %3$d answered · %4$d actively counseling', 'troop_press' ), count( $people ), $sent, $answered, $yes ) );
		?>
	</p>
	<p class="trp-mbc-muted" style="max-width:900px">
		<?php esc_html_e( 'Each counselor gets a personal link (no login) to say whether they are counseling now, a status for each badge (Do Not List, Open for Requests, For Partial Completion, Group Classes), whether they have taught it, and class details. "Not counseling" and "Do Not List" take them or that badge off the finder page; the other statuses are for leaders only for now. They can open the link again to change their answers.', 'troop_press' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#emails' ) ); ?>"><?php esc_html_e( 'Edit the email wording', 'troop_press' ); ?></a>
	</p>
	<p class="trp-mbc-muted" style="max-width:900px"><?php esc_html_e( 'Click a counselor\'s email address to send the same email from your own mail instead (if the site\'s email may be landing in junk), or use Copy link.', 'troop_press' ); ?></p>
	<?php if ( ! $people ) : ?>
		<p><?php esc_html_e( 'No counselors yet.', 'troop_press' ); ?></p>
		<?php
		return;
	endif;
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_mbc_survey_send">
		<?php wp_nonce_field( 'trp_mbc_survey_send' ); ?>
		<div class="trp-mbc-tools">
			<select id="trp-mbcs-f">
				<option value=""><?php esc_html_e( 'Everyone', 'troop_press' ); ?></option>
				<option value="none"><?php esc_html_e( 'Not answered yet', 'troop_press' ); ?></option>
				<option value="yes"><?php esc_html_e( 'Actively counseling', 'troop_press' ); ?></option>
				<option value="no"><?php esc_html_e( 'Not counseling now', 'troop_press' ); ?></option>
				<option value="shadow"><?php esc_html_e( 'Would like to shadow', 'troop_press' ); ?></option>
				<option value="group"><?php esc_html_e( 'Offers group classes', 'troop_press' ); ?></option>
			</select>
			<span id="trp-mbcs-n" class="trp-mbc-muted"></span>
		</div>
		<table class="widefat striped trp-mbcs-table">
			<thead><tr>
				<td class="check-column"><input type="checkbox" class="trp-mbcs-all" aria-label="<?php esc_attr_e( 'Select everyone', 'troop_press' ); ?>"></td>
				<th><?php esc_html_e( 'Counselor', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Emailed', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Opened', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Answered', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Answers', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $people as $rid => $c ) : ?>
				<?php
				$email  = trp_mbc_counselor_email( $rid );
				$mailto = $email ? trp_mbc_survey_mailto( $c ) : '';
				$links  = trp_mbc_survey_links( $c );
				$tags   = array( $c['surveyed_at'] ? ( '1' === (string) $c['active'] ? 'yes' : 'no' ) : 'none' );
				foreach ( $links as $l ) {
					if ( '1' === (string) $l['shadow'] && '0' === (string) $l['taught'] ) {
						$tags[] = 'shadow';
					}
					if ( 'group' === trp_mbc_link_status( $l ) ) {
						$tags[] = 'group';
					}
				}
				?>
				<tr data-tags="<?php echo esc_attr( implode( ' ', array_unique( $tags ) ) ); ?>">
					<th scope="row" class="check-column">
						<?php if ( $email ) : ?>
							<input type="checkbox" name="send[]" value="<?php echo (int) $rid; ?>" <?php checked( ! $c['surveyed_at'] && ! $c['survey_sent_at'] ); ?> <?php disabled( ! $edit ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'Email %s', 'troop_press' ), $c['name'] ) ); ?>">
						<?php endif; ?>
					</th>
					<td>
						<a href="<?php echo esc_url( trp_profile_url( $rid ) ); ?>"><strong><?php echo esc_html( $c['name'] ); ?></strong></a>
						<div class="trp-mbc-muted">
							<?php
							if ( ! $email ) {
								esc_html_e( 'No email address', 'troop_press' );
							} elseif ( ! trp_can_personal() ) {
								echo trp_personal( '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							} else {
								echo '<a href="' . esc_attr( $mailto ) . '" title="' . esc_attr__( 'Email the survey from your own mail: opens a message with the same subject and wording as the site sends', 'troop_press' ) . '">' . esc_html( $email ) . '</a>';
							}
							?>
							<?php if ( $edit ) : ?>
								· <button type="button" class="button-link trp-mbcs-copy" data-copy="<?php echo esc_attr( trp_mbc_survey_url( $rid ) ); ?>"><?php esc_html_e( 'Copy link', 'troop_press' ); ?></button>
							<?php endif; ?>
						</div>
					</td>
					<td><?php echo esc_html( $fmt( $c['survey_sent_at'] ) ); ?></td>
					<td><?php echo esc_html( $fmt( $c['survey_opened_at'] ) ); ?></td>
					<td>
						<?php if ( $c['surveyed_at'] ) : ?>
							<?php echo esc_html( $fmt( $c['surveyed_at'] ) ); ?><br>
							<?php echo '1' === (string) $c['active'] ? '<span class="trp-mbc-pill is-ok">' . esc_html__( 'Counseling', 'troop_press' ) . '</span>' : '<span class="trp-mbc-pill is-bad">' . esc_html__( 'Not now', 'troop_press' ) . '</span>'; ?>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $c['surveyed_at'] ) : ?>
							<details>
								<summary>
									<?php
									/* translators: %d: badges */
									echo esc_html( '1' === (string) $c['active'] ? sprintf( _n( '%d badge', '%d badges', count( $links ), 'troop_press' ), count( $links ) ) : __( 'Comments', 'troop_press' ) );
									echo '' !== (string) $c['survey_note'] ? ' · ' . esc_html__( 'has a note', 'troop_press' ) : '';
									?>
								</summary>
								<?php if ( '1' === (string) $c['active'] ) : ?>
									<ul class="trp-mbcs-ans">
									<?php foreach ( $links as $bid => $l ) : ?>
										<li><strong><?php echo esc_html( $badges[ $bid ]['name'] ); ?>:</strong> <?php echo esc_html( trp_mbc_link_summary( $l ) ); ?></li>
									<?php endforeach; ?>
									</ul>
								<?php endif; ?>
								<?php if ( '' !== (string) $c['survey_note'] ) : ?>
									<div class="trp-mbc-msg"><?php echo nl2br( esc_html( (string) $c['survey_note'] ) ); ?></div>
								<?php endif; ?>
							</details>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $edit ) : ?>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Email the survey to the ticked counselors', 'troop_press' ); ?></button>
				<span class="trp-mbc-muted"><?php esc_html_e( 'Ticked to start: everyone not emailed and not answered yet. Tick others to send it again (same link).', 'troop_press' ); ?></span></p>
		<?php endif; ?>
	</form>
	<style>
	.trp-mbcs-table{max-width:1200px}
	.trp-mbcs-ans{margin:6px 0 0 1.1em;list-style:disc}
	.trp-mbcs-ans li{margin:2px 0}
	</style>
	<script>
	(function(){
		var f=document.getElementById('trp-mbcs-f'),n=document.getElementById('trp-mbcs-n'),all=document.querySelector('.trp-mbcs-all');
		f.addEventListener('change',function(){var v=f.value,c=0,t=0;document.querySelectorAll('.trp-mbcs-table tbody tr').forEach(function(tr){t++;var ok=!v||(' '+tr.getAttribute('data-tags')+' ').indexOf(' '+v+' ')>-1;tr.hidden=!ok;if(ok){c++;}});n.textContent=v?c+' / '+t:'';});
		if(all){all.addEventListener('change',function(){document.querySelectorAll('.trp-mbcs-table tbody tr:not([hidden]) input[name="send[]"]:not(:disabled)').forEach(function(x){x.checked=all.checked;});});}
		document.querySelectorAll('.trp-mbcs-copy').forEach(function(b){b.addEventListener('click',function(){var u=b.getAttribute('data-copy'),t=b.textContent;function done(){b.textContent=<?php echo wp_json_encode( __( 'Copied', 'troop_press' ) ); ?>;setTimeout(function(){b.textContent=t;},1500);}if(navigator.clipboard){navigator.clipboard.writeText(u).then(done,function(){window.prompt('',u);});}else{window.prompt('',u);}});});
	})();
	</script>
	<?php
}

/** Email the survey to the ticked counselors. */
function trp_mbc_handle_survey_send() {
	trp_mbc_require();
	check_admin_referer( 'trp_mbc_survey_send' );
	$people = trp_mbc_survey_people();
	$ids    = isset( $_POST['send'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['send'] ) ) : array();
	$ok     = 0;
	$fail   = array();
	foreach ( $ids as $rid ) {
		if ( ! isset( $people[ $rid ] ) ) {
			continue;
		}
		$r = trp_mbc_survey_send( $people[ $rid ] );
		if ( is_wp_error( $r ) ) {
			$fail[] = $people[ $rid ]['name'];
		} else {
			++$ok;
		}
	}
	$msgs = array();
	/* translators: %d: count */
	$msgs[] = sprintf( _n( 'Survey emailed to %d counselor.', 'Survey emailed to %d counselors.', $ok, 'troop_press' ), $ok );
	if ( $fail ) {
		/* translators: %s: names */
		$msgs[] = sprintf( __( 'Not sent (no email address, or the site\'s email failed): %s.', 'troop_press' ), implode( ', ', $fail ) );
	}
	trp_mbc_back( array( 'tab' => 'survey' ), array( 'type' => $fail ? 'warning' : 'success', 'html' => esc_html( implode( ' ', $msgs ) ) ) );
}
add_action( 'admin_post_trp_mbc_survey_send', 'trp_mbc_handle_survey_send' );

/* ----- Coverage report PDF ----- */

/** The PDF download link. */
function trp_mbc_pdf_url() {
	return wp_nonce_url( admin_url( 'admin-post.php?action=trp_mbc_pdf' ), 'trp_mbc_pdf' );
}

/** Download the coverage report. */
function trp_mbc_handle_pdf() {
	if ( ! trp_can( 'merit', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_mbc_pdf' );
	$pdf = trp_mbc_coverage_pdf();
	$pdf->Output( 'D', sanitize_file_name( trp_unit_name() . ' merit badge coverage ' . current_time( 'Y-m-d' ) ) . '.pdf', true );
	exit;
}
add_action( 'admin_post_trp_mbc_pdf', 'trp_mbc_handle_pdf' );

/**
 * Lines a text takes in a cell of width $w (FPDF's MultiCell wrapping).
 *
 * @param FPDF   $pdf PDF.
 * @param float  $w   Width.
 * @param string $txt Text (Windows-1252).
 * @return int
 */
function trp_mbc_pdf_lines( $pdf, $w, $txt ) {
	$lines = 0;
	foreach ( explode( "\n", $txt ) as $para ) {
		$words = explode( ' ', $para );
		$line  = '';
		$count = 1;
		foreach ( $words as $word ) {
			$try = '' === $line ? $word : $line . ' ' . $word;
			if ( $pdf->GetStringWidth( $try ) > $w - 4 && '' !== $line ) {
				++$count;
				$line = $word;
			} else {
				$line = $try;
			}
		}
		$lines += $count;
	}
	return max( 1, $lines );
}

/**
 * Build the coverage PDF: US Letter, a summary, then every badge.
 *
 * @return FPDF
 */
function trp_mbc_coverage_pdf() {
	if ( ! function_exists( 'trp_pdf_text' ) ) {
		require_once TRP_PATH . 'admin/ballots-pdf.php';
	}
	require_once TRP_PATH . 'vendor/fpdf/fpdf.php';
	$t      = 'trp_pdf_text';
	$badges = trp_mbc_badges();
	$people = trp_mbc_counselors();
	$cov    = trp_mbc_coverage( $people );
	$labels = array(
		'open'    => __( 'Open', 'troop_press' ),
		'partial' => __( 'Partial', 'troop_press' ),
		'group'   => __( 'Group', 'troop_press' ),
	);
	$who    = function ( $ids, $bid, $with_status ) use ( $people, $labels ) {
		$out = array();
		foreach ( $ids as $id ) {
			$l  = $people[ $id ]['links'][ $bid ];
			$st = trp_mbc_link_status( $l );
			$x  = array();
			if ( $with_status && isset( $labels[ $st ] ) && $people[ $id ]['surveyed_at'] ) {
				$x[] = $labels[ $st ];
			}
			if ( $with_status && '0' === (string) $l['taught'] ) {
				$x[] = __( 'new', 'troop_press' );
			}
			$out[] = $people[ $id ]['name'] . ( $x ? ' (' . implode( ', ', $x ) . ')' : '' );
		}
		return implode( ', ', $out );
	};

	$zero   = array();
	$one    = 0;
	$active = 0;
	$eagle0 = array();
	foreach ( $badges as $id => $b ) {
		if ( (int) $b['discontinued'] ) {
			continue;
		}
		++$active;
		$n = count( $cov[ $id ]['ready'] );
		if ( 0 === $n ) {
			$zero[] = $b['name'];
			if ( (int) $b['eagle'] ) {
				$eagle0[] = $b['name'];
			}
		} elseif ( 1 === $n ) {
			++$one;
		}
	}

	$pdf = new FPDF( 'P', 'pt', 'Letter' );
	$pdf->SetTitle( $t( trp_unit_name() . ' merit badge coverage' ) );
	$pdf->SetAutoPageBreak( false );
	$pdf->SetMargins( 36, 36, 36 );
	$m     = 36;
	$pw    = 612 - 2 * $m;
	$bot   = 792 - 40;
	$cols  = array( 150, 34, 200, $pw - 384 ); // Badge, Ready, Counselors, Not counted.
	$heads = array( __( 'Badge', 'troop_press' ), __( 'Ready', 'troop_press' ), __( 'Ready counselors', 'troop_press' ), __( 'Not counted', 'troop_press' ) );
	$page  = 0;
	$foot  = function () use ( $pdf, $t, &$page ) {
		$pdf->SetFont( 'Helvetica', '', 7.5 );
		$pdf->SetTextColor( 120, 120, 120 );
		$pdf->SetXY( 36, 792 - 28 );
		/* translators: 1: unit, 2: date, 3: page */
		$pdf->Cell( 540, 10, $t( sprintf( __( '%1$s merit badge coverage · %2$s · page %3$d', 'troop_press' ), trp_unit_name(), date_i18n( 'F j, Y' ), $page ) ), 0, 0, 'C' );
		$pdf->SetTextColor( 0, 0, 0 );
	};
	$head  = function () use ( $pdf, $t, $cols, $heads, $m ) {
		$pdf->SetFont( 'Helvetica', 'B', 8.5 );
		$pdf->SetFillColor( 29, 63, 115 );
		$pdf->SetTextColor( 255, 255, 255 );
		$pdf->SetX( $m );
		foreach ( $heads as $i => $h ) {
			$pdf->Cell( $cols[ $i ], 16, $t( $h ), 0, 0, 1 === $i ? 'C' : 'L', true );
		}
		$pdf->Ln( 16 );
		$pdf->SetTextColor( 0, 0, 0 );
	};
	$new_page = function () use ( $pdf, $foot, $head, &$page ) {
		if ( $page ) {
			$foot();
		}
		$pdf->AddPage();
		++$page;
		$head();
	};

	// Title and summary.
	$pdf->AddPage();
	$page = 1;
	$pdf->SetFont( 'Helvetica', 'B', 17 );
	$pdf->SetTextColor( 29, 63, 115 );
	$pdf->Cell( $pw, 22, $t( sprintf( /* translators: %s: unit */ __( '%s Merit Badge Coverage', 'troop_press' ), trp_unit_name() ) ), 0, 1 );
	$pdf->SetTextColor( 0, 0, 0 );
	$pdf->SetFont( 'Helvetica', '', 9.5 );
	$pdf->Cell( $pw, 14, $t( date_i18n( 'F j, Y' ) . ' · ' . __( '"Ready" means on the finder page with current Safeguarding Youth Training.', 'troop_press' ) ), 0, 1 );
	$pdf->Ln( 4 );
	$pdf->SetFont( 'Helvetica', 'B', 10.5 );
	/* translators: 1: badges, 2: with none, 3: with one */
	$pdf->Cell( $pw, 15, $t( sprintf( __( '%1$d badges · %2$d with no ready counselor · %3$d with only one', 'troop_press' ), $active, count( $zero ), $one ) ), 0, 1 );
	$pdf->SetFont( 'Helvetica', '', 9 );
	if ( $eagle0 ) {
		$pdf->SetTextColor( 161, 38, 38 );
		/* translators: %s: badges */
		$pdf->MultiCell( $pw, 12, $t( sprintf( __( 'Eagle-required with no ready counselor: %s', 'troop_press' ), implode( ', ', $eagle0 ) ) ), 0, 'L' );
		$pdf->SetTextColor( 0, 0, 0 );
	}
	if ( $zero ) {
		/* translators: %s: badges */
		$pdf->MultiCell( $pw, 12, $t( sprintf( __( 'No ready counselor: %s', 'troop_press' ), implode( ', ', $zero ) ) ), 0, 'L' );
	}
	$pdf->SetFont( 'Helvetica', '', 7.5 );
	$pdf->SetTextColor( 90, 90, 90 );
	$pdf->MultiCell( $pw, 10, $t( __( 'E = Eagle-required (E* = one of a choice). After a counselor\'s name: Open, Partial or Group (from the counselor survey) and "new" = hasn\'t taught it yet.', 'troop_press' ) ), 0, 'L' );
	$pdf->SetTextColor( 0, 0, 0 );
	$pdf->Ln( 6 );
	$head();

	foreach ( $badges as $id => $b ) {
		if ( (int) $b['discontinued'] ) {
			continue;
		}
		$c     = $cov[ $id ];
		$n     = count( $c['ready'] );
		$other = array();
		if ( $c['expired'] ) {
			/* translators: %s: names */
			$other[] = sprintf( __( 'SYT expired: %s', 'troop_press' ), $who( $c['expired'], $id, false ) );
		}
		if ( $c['inactive'] ) {
			/* translators: %s: names */
			$other[] = sprintf( __( 'Not on finder: %s', 'troop_press' ), $who( $c['inactive'], $id, false ) );
		}
		if ( $c['not_counseling'] ) {
			/* translators: %s: names */
			$other[] = sprintf( __( 'Do Not List: %s', 'troop_press' ), $who( $c['not_counseling'], $id, false ) );
		}
		$cells = array(
			$t( $b['name'] . ( (int) $b['eagle'] ? ( $b['eagle_group'] ? '  E*' : '  E' ) : '' ) ),
			(string) $n,
			$t( $who( $c['ready'], $id, true ) ),
			$t( implode( '; ', $other ) ),
		);
		$pdf->SetFont( 'Helvetica', '', 8 );
		$lh    = 10;
		$lines = 1;
		foreach ( $cells as $i => $txt ) {
			$pdf->SetFont( 'Helvetica', 0 === $i ? 'B' : '', 0 === $i ? 8.5 : ( 3 === $i ? 7.5 : 8 ) );
			$lines = max( $lines, trp_mbc_pdf_lines( $pdf, $cols[ $i ], $txt ) );
		}
		$h = $lines * $lh + 6;
		if ( $pdf->GetY() + $h > $bot ) {
			$new_page();
		}
		$y = $pdf->GetY();
		$x = $m;
		if ( 0 === $n ) {
			$pdf->SetFillColor( 251, 229, 229 );
		} elseif ( 1 === $n ) {
			$pdf->SetFillColor( 252, 240, 216 );
		} else {
			$pdf->SetFillColor( 255, 255, 255 );
		}
		$pdf->Rect( $m, $y, $pw, $h, 'F' );
		$pdf->SetDrawColor( 220, 223, 227 );
		$pdf->Line( $m, $y + $h, $m + $pw, $y + $h );
		foreach ( $cells as $i => $txt ) {
			$pdf->SetFont( 'Helvetica', 0 === $i || 1 === $i ? 'B' : '', 0 === $i ? 8.5 : ( 3 === $i ? 7.5 : 8 ) );
			if ( 3 === $i ) {
				$pdf->SetTextColor( 100, 100, 100 );
			}
			$pdf->SetXY( $x, $y + 3 );
			$pdf->MultiCell( $cols[ $i ], $lh, $txt, 0, 1 === $i ? 'C' : 'L' );
			$pdf->SetTextColor( 0, 0, 0 );
			$x += $cols[ $i ];
		}
		$pdf->SetXY( $m, $y + $h );
	}
	$foot();
	return $pdf;
}
