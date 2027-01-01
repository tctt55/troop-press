<?php
/**
 * Patrols pages, 0.4.59: sections with names and an order, patrols hidden
 * from the pages, and a new look.
 *
 * Sections: a patrol's Section is an acronym (RSP, OSP, …). Settings >
 * Patrol roster gives each a name and puts them in order
 * (trp_settings.patrol_sections); acronyms used by patrols but not listed
 * there come last. "Display by section" groups both pages under headings.
 *
 * Hidden: a patrol with "Hide from Patrols page" (trp_patrols.hide_public)
 * is left off both pages; everything else still uses it.
 *
 * Styles: assets/patrols-v2.css, printed in the page with the first
 * shortcode, so no theme or optimizer can leave them out.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/* ----- Sections ----- */

/**
 * @param string $code Acronym as typed.
 * @return string Compared form: upper case, trimmed.
 */
function trp_patrol_section_key( $code ) {
	return strtoupper( trim( (string) $code ) );
}

/**
 * Sections in order: the saved list, then any acronym used by a patrol but
 * not listed (by name).
 *
 * @return array KEY => { code, name, used (patrols) }
 */
function trp_patrol_sections() {
	global $wpdb;
	$used = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $wpdb->get_results( "SELECT section, COUNT(*) AS n FROM {$wpdb->prefix}trp_patrols WHERE section IS NOT NULL AND TRIM(section) <> '' GROUP BY section", ARRAY_A ) as $r ) {
		$k                    = trp_patrol_section_key( $r['section'] );
		$used[ $k ]['code']   = $used[ $k ]['code'] ?? trim( $r['section'] );
		$used[ $k ]['n']      = ( $used[ $k ]['n'] ?? 0 ) + (int) $r['n'];
	}
	$out = array();
	foreach ( (array) trp_get_setting( 'patrol_sections' ) as $row ) {
		$code = is_array( $row ) ? trim( (string) ( $row[0] ?? '' ) ) : '';
		$k    = trp_patrol_section_key( $code );
		if ( '' === $k || isset( $out[ $k ] ) ) {
			continue;
		}
		$out[ $k ] = array(
			'code' => $code,
			'name' => trim( (string) ( $row[1] ?? '' ) ),
			'used' => $used[ $k ]['n'] ?? 0,
		);
	}
	ksort( $used );
	foreach ( $used as $k => $u ) {
		if ( ! isset( $out[ $k ] ) ) {
			$out[ $k ] = array(
				'code' => $u['code'],
				'name' => '',
				'used' => $u['n'],
			);
		}
	}
	return $out;
}

/**
 * A section's name ("Regular Scout Patrols"), else its acronym.
 *
 * @param string $code Acronym.
 * @return string
 */
function trp_patrol_section_name( $code ) {
	$all = trp_patrol_sections();
	$k   = trp_patrol_section_key( $code );
	return isset( $all[ $k ] ) && '' !== $all[ $k ]['name'] ? $all[ $k ]['name'] : trim( (string) $code );
}

/**
 * Settings: clean the posted sections (parallel code[] / name[] / was[] in
 * the order shown). An acronym changed here is changed on its patrols too.
 *
 * @param array $in Posted.
 * @return array[] [ code, name ]
 */
function trp_patrol_sections_clean( $in ) {
	global $wpdb;
	$codes = array_values( (array) ( $in['code'] ?? array() ) );
	$names = array_values( (array) ( $in['name'] ?? array() ) );
	$was   = array_values( (array) ( $in['was'] ?? array() ) );
	$out   = array();
	$seen  = array();
	foreach ( $codes as $i => $code ) {
		$code = mb_substr( trim( sanitize_text_field( (string) $code ) ), 0, 50 );
		$name = mb_substr( trim( sanitize_text_field( (string) ( $names[ $i ] ?? '' ) ) ), 0, 100 );
		$old  = trim( sanitize_text_field( (string) ( $was[ $i ] ?? '' ) ) );
		$k    = trp_patrol_section_key( $code );
		if ( '' === $k ) {
			continue; // A blank acronym drops the row (its patrols keep their Section).
		}
		if ( isset( $seen[ $k ] ) ) {
			continue;
		}
		$seen[ $k ] = true;
		if ( '' !== $old && trp_patrol_section_key( $old ) !== $k ) {
			// Renamed: move its patrols to the new acronym.
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}trp_patrols SET section = %s WHERE UPPER(TRIM(section)) = %s", $code, trp_patrol_section_key( $old ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$out[] = array( $code, $name );
	}
	return $out;
}

/** Settings: the sections table (acronym, name, patrols, move up / down). */
function trp_patrol_sections_editor() {
	$rows   = trp_patrol_sections();
	$rows[] = array(
		'code' => '',
		'name' => '',
		'used' => 0,
	);
	?>
	<table class="widefat striped trp-psec" style="max-width:640px">
		<thead><tr>
			<th style="width:64px"><?php esc_html_e( 'Order', 'troop_press' ); ?></th>
			<th style="width:120px"><?php esc_html_e( 'Acronym', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
			<th style="width:80px"><?php esc_html_e( 'Patrols', 'troop_press' ); ?></th>
		</tr></thead>
		<tbody>
			<?php foreach ( array_values( $rows ) as $i => $r ) : ?>
				<tr<?php echo '' === $r['code'] ? ' class="trp-psec-new"' : ''; ?>>
					<td>
						<button type="button" class="button-link trp-psec-up" aria-label="<?php esc_attr_e( 'Move up', 'troop_press' ); ?>" title="<?php esc_attr_e( 'Move up', 'troop_press' ); ?>">▲</button>
						<button type="button" class="button-link trp-psec-down" aria-label="<?php esc_attr_e( 'Move down', 'troop_press' ); ?>" title="<?php esc_attr_e( 'Move down', 'troop_press' ); ?>">▼</button>
					</td>
					<td>
						<input type="hidden" name="trp_settings[patrol_sections][was][]" value="<?php echo esc_attr( $r['code'] ); ?>">
						<input type="text" name="trp_settings[patrol_sections][code][]" value="<?php echo esc_attr( $r['code'] ); ?>" maxlength="50" style="width:100%" placeholder="<?php echo '' === $r['code'] ? esc_attr__( 'Add…', 'troop_press' ) : ''; ?>" aria-label="<?php esc_attr_e( 'Acronym', 'troop_press' ); ?>">
					</td>
					<td><input type="text" name="trp_settings[patrol_sections][name][]" value="<?php echo esc_attr( $r['name'] ); ?>" maxlength="100" style="width:100%" placeholder="<?php esc_attr_e( 'e.g. Regular Scout Patrols', 'troop_press' ); ?>" aria-label="<?php esc_attr_e( 'Name', 'troop_press' ); ?>"></td>
					<td><?php echo (int) $r['used']; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description"><?php esc_html_e( 'Each patrol\'s Section (Patrols > Edit) is an acronym; give it a name here and use ▲▼ to set the order. Changing an acronym here changes it on its patrols. RSP and OSP are also used by online patrol selection and elections, so keep those acronyms.', 'troop_press' ); ?></p>
	<script>
	( function () {
		var t = document.querySelector( ".trp-psec tbody" );
		if ( ! t ) { return; }
		t.addEventListener( "click", function ( e ) {
			var b = e.target.closest( ".trp-psec-up, .trp-psec-down" );
			if ( ! b ) { return; }
			var tr = b.closest( "tr" );
			if ( b.classList.contains( "trp-psec-up" ) && tr.previousElementSibling ) { t.insertBefore( tr, tr.previousElementSibling ); }
			if ( b.classList.contains( "trp-psec-down" ) && tr.nextElementSibling ) { t.insertBefore( tr.nextElementSibling, tr ); }
			b.focus();
		} );
	} )();
	</script>
	<?php
}

/* ----- Layout helpers ----- */

/**
 * Patrols shown on the pages: not hidden; in section order (when by section)
 * then by name.
 *
 * @param array[] $data     From trp_patrols_data().
 * @param bool    $by_sec   Order by section first.
 * @return array[]
 */
function trp_patrols_visible( $data, $by_sec ) {
	$data  = array_filter(
		$data,
		function ( $p ) {
			return empty( $p['hide_public'] );
		}
	);
	$order = array_flip( array_keys( trp_patrol_sections() ) );
	uasort(
		$data,
		function ( $a, $b ) use ( $order, $by_sec ) {
			if ( $by_sec ) {
				$sa = $order[ trp_patrol_section_key( $a['section'] ) ] ?? PHP_INT_MAX;
				$sb = $order[ trp_patrol_section_key( $b['section'] ) ] ?? PHP_INT_MAX;
				if ( $sa !== $sb ) {
					return $sa <=> $sb;
				}
			}
			return strcasecmp( $a['name'], $b['name'] );
		}
	);
	return $data;
}

/**
 * Patrols grouped by section, in order.
 *
 * @param array[] $data Sorted patrols.
 * @return array[] KEY => { code, name, patrols[] }
 */
function trp_patrols_by_section( $data ) {
	$out = array();
	foreach ( $data as $id => $p ) {
		$k = trp_patrol_section_key( $p['section'] );
		if ( ! isset( $out[ $k ] ) ) {
			$out[ $k ] = array(
				'code'    => '' === $k ? '' : trim( $p['section'] ),
				'name'    => '' === $k ? __( 'Other patrols', 'troop_press' ) : trp_patrol_section_name( $p['section'] ),
				'patrols' => array(),
			);
		}
		$out[ $k ]['patrols'][ $id ] = $p;
	}
	return $out;
}

/** The page styles, once per page. */
function trp_patrols_css() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	$css  = (string) @file_get_contents( __DIR__ . '/assets/patrols-v2.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own file.
	if ( '' === $css ) {
		return '';
	}
	// 0.4.60: the colour from Settings, else the CSS falls back to the theme's.
	$accent = (string) sanitize_hex_color( (string) trp_get_setting( 'patrols_accent', '' ) );
	if ( '' !== $accent ) {
		$css .= '.trp-pt{--pt-accent:' . $accent . '}';
	}
	return '<style id="trp-pt-css">' . $css . '</style>';
}

/**
 * Logo, or the patrol's initials in a circle.
 *
 * @param array $p    Patrol.
 * @param int   $size Pixels.
 * @return string HTML.
 */
function trp_patrols_badge( $p, $size = 96 ) {
	if ( ! empty( $p['logo_id'] ) ) {
		$img = wp_get_attachment_image( (int) $p['logo_id'], 'medium', false, array( 'alt' => '', 'loading' => 'lazy' ) );
		if ( $img ) {
			return '<span class="trp-pt-logo" style="--s:' . (int) $size . 'px">' . $img . '</span>';
		}
	}
	$words = preg_split( '/\s+/', trim( (string) $p['name'] ) );
	$ini   = mb_strtoupper( mb_substr( $words[0] ?? '', 0, 1 ) . ( isset( $words[1] ) ? mb_substr( $words[1], 0, 1 ) : '' ) );
	$hue   = hexdec( substr( md5( (string) $p['name'] ), 0, 2 ) ) * 360 / 255;
	return '<span class="trp-pt-logo is-initials" style="--s:' . (int) $size . 'px;--h:' . (int) $hue . '" aria-hidden="true">' . esc_html( $ini ) . '</span>';
}

/**
 * "12 scouts".
 *
 * @param int $n Count.
 * @return string
 */
function trp_patrols_count_text( $n ) {
	/* translators: %d: number of scouts */
	return sprintf( _n( '%d scout', '%d scouts', $n, 'troop_press' ), $n );
}

/* ----- [trp_patrols]: the Patrols page ----- */

/**
 * @param array $atts roster (roster page URL), term (current|next).
 * @return string
 */
function trp_patrols_shortcode( $atts ) {
	$atts   = shortcode_atts(
		array(
			'roster' => '',
			'term'   => 'current',
		),
		$atts,
		'trp_patrols'
	);
	$by_sec = ! empty( trp_get_setting( 'patrols_by_section' ) );
	$data   = trp_patrols_visible( trp_patrols_data( trp_patrols_term( $atts['term'] )['start'] ), $by_sec );
	if ( ! $data ) {
		return '';
	}
	$link   = trim( (string) $atts['roster'] );
	$groups = $by_sec ? trp_patrols_by_section( $data ) : array( '' => array( 'code' => '', 'name' => '', 'patrols' => $data ) );
	$card   = function ( $p ) use ( $link, $by_sec ) {
		$url = '' !== $link ? add_query_arg( 'patrol', $p['slug'], $link ) : '';
		$tag = $url ? 'a href="' . esc_url( $url ) . '"' : 'div';
		$h   = '<' . $tag . ' class="trp-pt-card">';
		$h  .= trp_patrols_badge( $p, 104 );
		$h  .= '<span class="trp-pt-card-name">' . esc_html( $p['name'] ) . '</span>';
		$bits = array();
		if ( ! $by_sec && '' !== trim( (string) $p['section'] ) ) {
			$bits[] = '<span class="trp-pt-chip" title="' . esc_attr( trp_patrol_section_name( $p['section'] ) ) . '">' . esc_html( trim( $p['section'] ) ) . '</span>';
		}
		$bits[] = '<span class="trp-pt-card-count">' . esc_html( trp_patrols_count_text( count( $p['scouts'] ) ) ) . '</span>';
		$h     .= '<span class="trp-pt-card-meta">' . implode( '', $bits ) . '</span>';
		if ( $url ) {
			$h .= '<span class="trp-pt-card-go">' . esc_html__( 'View roster', 'troop_press' ) . ' <span aria-hidden="true">→</span></span>';
		}
		return $h . '</' . ( $url ? 'a' : 'div' ) . '>';
	};
	$out = trp_patrols_css() . '<div class="trp-pt trp-pt-list' . ( $by_sec ? ' is-by-section' : '' ) . '">';
	foreach ( $groups as $g ) {
		$out .= '<section class="trp-pt-group">';
		if ( $by_sec ) {
			$n    = array_sum(
				array_map(
					function ( $p ) {
						return count( $p['scouts'] );
					},
					$g['patrols']
				)
			);
			$out .= '<header class="trp-pt-group-head"><h2 class="trp-pt-group-title">' . esc_html( $g['name'] ) . '</h2>';
			if ( '' !== $g['code'] && 0 !== strcasecmp( $g['code'], $g['name'] ) ) {
				$out .= '<span class="trp-pt-chip is-strong">' . esc_html( $g['code'] ) . '</span>';
			}
			/* translators: 1: patrols, 2: scouts */
			$out .= '<span class="trp-pt-group-count">' . esc_html( sprintf( _n( '%1$d patrol', '%1$d patrols', count( $g['patrols'] ), 'troop_press' ), count( $g['patrols'] ) ) . ' · ' . trp_patrols_count_text( $n ) ) . '</span></header>';
		}
		$out .= '<div class="trp-pt-grid">';
		foreach ( $g['patrols'] as $p ) {
			$out .= $card( $p );
		}
		$out .= '</div></section>';
	}
	return $out . '</div>';
}
add_shortcode( 'trp_patrols', 'trp_patrols_shortcode' );

/* ----- [trp_patrol_roster]: the roster page ----- */

/**
 * @param array $atts term (current|next).
 * @return string
 */
function trp_patrol_roster_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'term' => 'current' ), $atts, 'trp_patrol_roster' );
	$css  = trp_patrols_css();
	if ( ! is_user_logged_in() ) {
		return $css . '<div class="trp-pt"><p class="trp-pt-login">' . sprintf(
			/* translators: %s: log in link */
			esc_html__( 'Please %s to see the patrol rosters.', 'troop_press' ),
			'<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'log in', 'troop_press' ) . '</a>'
		) . '</p></div>';
	}
	$by_sec = ! empty( trp_get_setting( 'patrols_by_section' ) );
	$term   = trp_patrols_term( $atts['term'] );
	$data   = array_filter(
		trp_patrols_visible( trp_patrols_data( $term['start'] ), $by_sec ),
		function ( $p ) {
			return $p['scouts'] || $p['pasms'];
		}
	);
	if ( ! $data ) {
		/* translators: %s: term label */
		return $css . '<div class="trp-pt"><p>' . esc_html( sprintf( __( 'No patrols have been set up for %s yet.', 'troop_press' ), $term['label'] ) ) . '</p></div>';
	}
	$want = isset( $_GET['patrol'] ) ? sanitize_title( wp_unslash( $_GET['patrol'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$one  = null;
	foreach ( $data as $p ) {
		if ( '' !== $want && $p['slug'] === $want ) {
			$one = $p;
		}
	}
	$show   = $one ? array( (int) $one['id'] => $one ) : $data;
	$base   = remove_query_arg( 'patrol' );
	$labels = array(
		'email'  => __( 'Email patrol', 'troop_press' ),
		'pl'     => __( 'Email Patrol Leader', 'troop_press' ),
		'scouts' => __( 'Email scouts', 'troop_press' ),
		'pasms'  => __( 'Email PASMs', 'troop_press' ),
	);
	$note   = (string) trp_get_setting( 'patrols_note' );
	$emails = (bool) trp_get_setting( 'scout_email' );

	ob_start();
	echo $css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- our stylesheet.
	?>
	<div class="trp-pt trp-pt-roster">
		<nav class="trp-pt-nav" aria-label="<?php esc_attr_e( 'Patrols', 'troop_press' ); ?>">
			<a href="<?php echo esc_url( $base ); ?>" class="trp-pt-pill<?php echo $one ? '' : ' is-current'; ?>"><?php esc_html_e( 'All patrols', 'troop_press' ); ?></a>
			<?php foreach ( $by_sec ? trp_patrols_by_section( $data ) : array( '' => array( 'code' => '', 'patrols' => $data ) ) as $g ) : ?>
				<?php if ( $by_sec && '' !== $g['code'] ) : ?>
					<span class="trp-pt-nav-sec" title="<?php echo esc_attr( $g['name'] ); ?>"><?php echo esc_html( $g['code'] ); ?></span>
				<?php endif; ?>
				<?php foreach ( $g['patrols'] as $p ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'patrol', $p['slug'], $base ) ); ?>" class="trp-pt-pill<?php echo $one && (int) $one['id'] === (int) $p['id'] ? ' is-current' : ''; ?>"><?php echo esc_html( $p['name'] ); ?></a>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</nav>
		<p class="trp-pt-term"><?php echo esc_html( $term['label'] ); ?></p>

		<?php $last_sec = null; ?>
		<?php foreach ( $show as $p ) : ?>
			<?php
			$sec = trp_patrol_section_key( $p['section'] );
			if ( $by_sec && ! $one && $sec !== $last_sec ) {
				echo '<h2 class="trp-pt-group-title is-divider">' . esc_html( '' === $sec ? __( 'Other patrols', 'troop_press' ) : trp_patrol_section_name( $p['section'] ) ) . '</h2>';
			}
			$last_sec = $sec;
			?>
			<section class="trp-pt-patrol" id="patrol-<?php echo esc_attr( $p['slug'] ); ?>">
				<header class="trp-pt-hero">
					<?php echo trp_patrols_badge( $p, $one ? 96 : 80 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
					<div class="trp-pt-hero-text">
						<h2 class="trp-pt-hero-name"><?php echo esc_html( $p['name'] ); ?></h2>
						<div class="trp-pt-hero-meta">
							<?php if ( '' !== trim( (string) $p['section'] ) ) : ?>
								<span class="trp-pt-chip is-strong" title="<?php echo esc_attr( trp_patrol_section_name( $p['section'] ) ); ?>"><?php echo esc_html( trim( $p['section'] ) ); ?></span>
								<?php if ( 0 !== strcasecmp( trp_patrol_section_name( $p['section'] ), trim( $p['section'] ) ) ) : ?>
									<span class="trp-pt-hero-sec"><?php echo esc_html( trp_patrol_section_name( $p['section'] ) ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
							<span class="trp-pt-chip"><?php echo esc_html( trp_patrols_count_text( count( $p['scouts'] ) ) ); ?></span>
						</div>
						<?php if ( $p['pasms'] ) : ?>
							<p class="trp-pt-hero-pasm">
								<?php
								/* translators: %s: names */
								echo esc_html( sprintf( _n( 'Patrol Assistant Scoutmaster: %s', 'Patrol Assistant Scoutmasters: %s', count( $p['pasms'] ), 'troop_press' ), implode( ', ', $p['pasms'] ) ) );
								?>
							</p>
						<?php endif; ?>
					</div>
				</header>

				<?php if ( array_filter( $p['emails'] ) ) : ?>
					<div class="trp-pt-emails">
						<?php foreach ( $p['emails'] as $key => $address ) : ?>
							<?php
							if ( '' === $address ) {
								continue;
							}
							?>
							<span class="trp-pt-email">
								<a class="trp-pt-btn" href="<?php echo esc_url( 'mailto:' . $address ); ?>" title="<?php echo esc_attr( $address ); ?>"><?php echo esc_html( $labels[ $key ] ); ?></a><button type="button" class="trp-pt-copy" data-copy="<?php echo esc_attr( $address ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: address */ __( 'Copy %s', 'troop_press' ), $address ) ); ?>" title="<?php esc_attr_e( 'Copy address', 'troop_press' ); ?>">⧉</button>
							</span>
						<?php endforeach; ?>
						<?php if ( '' !== $note ) : ?>
							<p class="trp-pt-note"><?php echo esc_html( $note ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $p['scouts'] ) : ?>
					<table class="trp-pt-table">
						<thead><tr>
							<th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Rank', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Position', 'troop_press' ); ?></th>
							<?php if ( $emails ) : ?>
								<th><?php esc_html_e( 'Email', 'troop_press' ); ?></th>
							<?php endif; ?>
						</tr></thead>
						<tbody>
							<?php foreach ( $p['scouts'] as $s ) : ?>
								<?php $is_pl = (bool) preg_grep( '/(^|\s)Patrol Leader$/i', $s['positions'] ); ?>
								<tr<?php echo $is_pl ? ' class="is-pl"' : ''; ?>>
									<td class="trp-pt-who" data-label="<?php esc_attr_e( 'Scout', 'troop_press' ); ?>"><?php echo esc_html( $s['name'] ); ?></td>
									<td data-label="<?php esc_attr_e( 'Rank', 'troop_press' ); ?>"><?php echo '' !== $s['rank'] ? '<span class="trp-pt-rank">' . esc_html( $s['rank'] ) . '</span>' : ''; ?></td>
									<td data-label="<?php esc_attr_e( 'Position', 'troop_press' ); ?>">
										<?php foreach ( $s['positions'] as $pos ) : ?>
											<span class="trp-pt-pos<?php echo preg_match( '/(^|\s)Patrol Leader$/i', $pos ) ? ' is-pl' : ''; ?>"><?php echo esc_html( $pos ); ?></span>
										<?php endforeach; ?>
									</td>
									<?php if ( $emails ) : ?>
										<td class="trp-pt-mail" data-label="<?php esc_attr_e( 'Email', 'troop_press' ); ?>"><?php echo $s['email'] ? '<a href="' . esc_url( 'mailto:' . $s['email'] ) . '">' . esc_html( $s['email'] ) . '</a>' : ''; ?></td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
	<script>
	document.querySelectorAll( ".trp-pt-copy" ).forEach( function ( b ) {
		b.addEventListener( "click", function () {
			if ( ! navigator.clipboard ) { return; }
			navigator.clipboard.writeText( b.dataset.copy ).then( function () {
				var old = b.textContent;
				b.textContent = "✓";
				setTimeout( function () { b.textContent = old; }, 1500 );
			} );
		} );
	} );
	</script>
	<?php
	return ob_get_clean();
}
add_shortcode( 'trp_patrol_roster', 'trp_patrol_roster_shortcode' );
