<?php
/**
 * Patrols module: front-end patrol list and patrol roster.
 *
 *   [trp_patrols roster="/patrols/roster/"]
 *       Public: one card per active patrol (logo, name, section, scout count),
 *       linking to the roster page if roster= is given. No names.
 *   [trp_patrol_roster]  [trp_patrol_roster term="next"]
 *       Logged-in visitors only: each patrol's PASMs and scouts (rank,
 *       position, unit email), with email buttons for the patrol's group
 *       addresses. ?patrol=<slug> shows one patrol.
 *
 * Group addresses come from the patrol (Patrols > Edit), or else from the
 * patterns in Settings > Patrol roster.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_PATROLS_URL', plugin_dir_url( __FILE__ ) );

function trp_patrols_register_assets() {
	wp_register_style(
		'trp-patrols',
		TRP_PATROLS_URL . 'assets/patrols.css',
		array(),
		TRP_VERSION . '.' . (int) @filemtime( __DIR__ . '/assets/patrols.css' ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	);
}
add_action( 'init', 'trp_patrols_register_assets' ); // assets/patrols.css: the old styles (0.4.59 prints patrols-v2.css in the page instead).

/* ----- Addresses ----- */

/**
 * Patrol name as used in address patterns: lower case, letters and digits only.
 *
 * @param string $name Patrol name.
 * @return string
 */
function trp_patrol_email_name( $name ) {
	return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $name ) ) );
}

/**
 * A patrol's group addresses: its own, or else from the Settings patterns.
 *
 * @param array $patrol Patrol row.
 * @return array email, pl, scouts, pasms => address ('' if none).
 */
function trp_patrol_emails( $patrol ) {
	$out = array();
	foreach ( array(
		'email'  => 'email',
		'pl'     => 'email_pl',
		'scouts' => 'email_scouts',
		'pasms'  => 'email_pasms',
	) as $key => $column ) {
		$own = isset( $patrol[ $column ] ) ? trim( (string) $patrol[ $column ] ) : '';
		if ( '' === $own ) {
			$pattern = (string) trp_get_setting( 'patrol_' . $column );
			$own     = '' !== $pattern ? str_replace( '{patrol}', trp_patrol_email_name( $patrol['name'] ), $pattern ) : '';
		}
		$out[ $key ] = is_email( $own ) ? $own : '';
	}
	return $out;
}

/**
 * A scout's unit address from the Settings pattern ('' if there is none).
 *
 * @param array $person Roster row (first_name, last_name).
 * @return string
 */
function trp_scout_unit_email( $person ) {
	// A saved address (roster Edit > Unit email) wins over the pattern.
	$rid = isset( $person['roster_id'] ) ? (int) $person['roster_id'] : ( isset( $person['id'] ) ? (int) $person['id'] : 0 );
	if ( $rid && function_exists( 'trp_unit_email_saved' ) && '' !== trp_unit_email_saved( $rid ) ) {
		return trp_unit_email_saved( $rid );
	}
	$pattern = (string) trp_get_setting( 'scout_email' );
	if ( '' === $pattern ) {
		return '';
	}
	$clean   = function ( $name ) {
		return preg_replace( '/[^a-z0-9-]/', '', strtolower( remove_accents( (string) $name ) ) );
	};
	$address = str_replace( array( '{first}', '{last}' ), array( $clean( $person['first_name'] ), $clean( $person['last_name'] ) ), $pattern );
	return is_email( $address ) ? $address : '';
}

/**
 * Patrols > Edit: addresses typed in must be valid.
 *
 * @param array $data Field values.
 * @param int   $id   Patrol ID.
 * @return string[] Errors.
 */
function trp_patrols_validate( $data, $id ) {
	$errors = array();
	foreach ( array( 'email', 'email_pl', 'email_scouts', 'email_pasms' ) as $field ) {
		$value = isset( $data[ $field ] ) ? trim( (string) $data[ $field ] ) : '';
		if ( '' !== $value && ! is_email( $value ) ) {
			/* translators: %s: the address entered */
			$errors[] = sprintf( __( '"%s" is not a valid email address.', 'troop_press' ), $value );
		}
	}
	return $errors;
}

function trp_patrols_entity( $entities ) {
	if ( isset( $entities['patrols'] ) ) {
		$entities['patrols']['validate'] = 'trp_patrols_validate';
	}
	return $entities;
}
add_filter( 'trp_admin_entities', 'trp_patrols_entity' );

/* ----- Data ----- */

/**
 * Is this position the Patrol Assistant Scoutmaster?
 *
 * @param array $row title, abbreviation.
 * @return bool
 */
function trp_patrols_is_pasm( $row ) {
	$codes = array_map( 'strtolower', (array) apply_filters( 'trp_patrols_pasm_positions', array( 'PASM', 'Patrol Assistant Scoutmaster' ) ) );
	return in_array( strtolower( (string) $row['abbreviation'] ), $codes, true ) || in_array( strtolower( (string) $row['title'] ), $codes, true );
}

/**
 * Everything the roster shows for one term.
 *
 * @param string $term_start Term.
 * @return array[] patrol ID => patrol row + slug, emails, scouts[], pasms[]
 */
function trp_patrols_data( $term_start ) {
	global $wpdb;
	$patrols_t = $wpdb->prefix . 'trp_patrols';
	$members_t = $wpdb->prefix . 'trp_patrol_members';
	$roster_t  = $wpdb->prefix . 'trp_roster';
	$assign_t  = $wpdb->prefix . 'trp_assignments';
	$pos_t     = $wpdb->prefix . 'trp_positions';
	$ranks_t   = $wpdb->prefix . 'trp_scout_ranks';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	// $patrols = $wpdb->get_results( "SELECT * FROM {$patrols_t} WHERE is_active = 1 ORDER BY name", ARRAY_A );
	$patrols = $wpdb->get_results( "SELECT p.* FROM {$patrols_t} p WHERE " . trp_patrol_active_sql( $term_start, 'p' ) . ' ORDER BY p.name', ARRAY_A ); // Active in this term (0.4.27).
	$order   = trp_name_order_sql( 'r' );
	$scouts  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.patrol_id, r.id, r.first_name, r.last_name, r.goes_by,
				( SELECT MAX(sr.rank_level) FROM {$ranks_t} sr WHERE sr.bsa_id = r.bsa_id ) AS rank_level
			FROM {$members_t} m JOIN {$roster_t} r ON r.id = m.roster_id
			WHERE m.term_start = %s AND r.status = 'active'
			ORDER BY {$order}",
			$term_start
		),
		ARRAY_A
	);
	// Was: a.term_start = %s. Now held in the term, ongoing positions too (includes/ongoing.php).
	$held = $wpdb->get_results(
		"SELECT a.roster_id, a.patrol_id, pos.title, pos.abbreviation, par.title AS parent_title,
			r.first_name, r.last_name, r.goes_by
		FROM {$assign_t} a
		JOIN {$pos_t} pos ON pos.id = a.position_id
		LEFT JOIN {$pos_t} par ON par.id = pos.parent_id
		JOIN {$roster_t} r ON r.id = a.roster_id
		WHERE " . trp_assignment_in_term_sql( $term_start, 'a' ) . "
		ORDER BY COALESCE(par.sort_order, pos.sort_order), pos.sort_order, {$order}",
		ARRAY_A
	);
	// phpcs:enable

	$ranks = trp_ranks( true );
	$out   = array();
	foreach ( $patrols as $p ) {
		$p['slug']   = sanitize_title( $p['name'] );
		$p['emails'] = trp_patrol_emails( $p );
		$p['scouts'] = array();
		$p['pasms']  = array();
		$out[ (int) $p['id'] ] = $p;
	}

	$positions = array(); // roster ID => position titles.
	foreach ( $held as $h ) {
		if ( trp_patrols_is_pasm( $h ) ) {
			if ( $h['patrol_id'] && isset( $out[ (int) $h['patrol_id'] ] ) ) {
				$out[ (int) $h['patrol_id'] ]['pasms'][] = trp_patrols_name( $h );
			}
			continue;
		}
		$positions[ (int) $h['roster_id'] ][] = $h['parent_title'] ? $h['parent_title'] . ' – ' . $h['title'] : $h['title'];
	}

	foreach ( $scouts as $s ) {
		if ( ! isset( $out[ (int) $s['patrol_id'] ] ) ) {
			continue;
		}
		$level = null !== $s['rank_level'] ? (int) $s['rank_level'] : null;
		$out[ (int) $s['patrol_id'] ]['scouts'][] = array(
			'name'      => trp_patrols_name( $s ),
			'rank'      => null !== $level && isset( $ranks[ $level ] ) && $level > 0 ? $ranks[ $level ] : '',
			'positions' => isset( $positions[ (int) $s['id'] ] ) ? array_unique( $positions[ (int) $s['id'] ] ) : array(),
			'email'     => trp_scout_unit_email( $s ),
		);
	}
	return $out;
}

function trp_patrols_name( $row ) {
	return trim( ( ! empty( $row['goes_by'] ) ? $row['goes_by'] : $row['first_name'] ) . ' ' . $row['last_name'] );
}

/**
 * Term for the shortcodes: current (default) or next.
 *
 * @param string $which Attribute.
 * @return array Term (start, label…).
 */
function trp_patrols_term( $which ) {
	return 'next' === strtolower( (string) $which ) ? trp_term_shift( trp_term_current(), 1 ) : trp_term_current();
}

/* ----- [trp_patrols]: public list ----- */

/**
 * Before 0.4.59 (kept, not registered): one grid of cards.
 *
 * @param array $atts Attributes.
 * @return string
 */
function trp_patrols_shortcode_v1( $atts ) {
	$atts = shortcode_atts(
		array(
			'roster' => '',
			'term'   => 'current',
		),
		$atts,
		'trp_patrols'
	);
	$data = trp_patrols_data( trp_patrols_term( $atts['term'] )['start'] );
	if ( ! $data ) {
		return '';
	}
	wp_enqueue_style( 'trp-patrols' );
	$link = trim( (string) $atts['roster'] );
	ob_start();
	?>
	<div class="trp-patrol-cards">
		<?php foreach ( $data as $p ) : ?>
			<?php $url = '' !== $link ? add_query_arg( 'patrol', $p['slug'], $link ) : ''; ?>
			<div class="trp-patrol-card">
				<?php if ( $url ) : ?><a href="<?php echo esc_url( $url ); ?>"><?php endif; ?>
				<?php if ( $p['logo_id'] ) : ?>
					<span class="trp-patrol-logo"><?php echo wp_get_attachment_image( (int) $p['logo_id'], 'thumbnail', false, array( 'alt' => '' ) ); ?></span>
				<?php endif; ?>
				<span class="trp-patrol-name"><?php echo esc_html( $p['name'] ); ?></span>
				<?php if ( $p['section'] ) : ?>
					<span class="trp-patrol-section"><?php echo esc_html( $p['section'] ); ?></span>
				<?php endif; ?>
				<span class="trp-patrol-count">
					<?php
					/* translators: %d: number of scouts */
					echo esc_html( sprintf( _n( '%d scout', '%d scouts', count( $p['scouts'] ), 'troop_press' ), count( $p['scouts'] ) ) );
					?>
				</span>
				<?php if ( $url ) : ?></a><?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
// add_shortcode( 'trp_patrols', 'trp_patrols_shortcode' ); (0.4.59: registered in patrols-v2.php; trp_patrols_shortcode_v1 is the old one)

/* ----- [trp_patrol_roster]: logged-in roster ----- */

/** Pages with the roster are never cached (names and addresses). */
function trp_patrols_no_cache() {
	if ( is_singular() ) {
		$post = get_post();
		if ( $post && has_shortcode( (string) $post->post_content, 'trp_patrol_roster' ) ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
	}
}
add_action( 'template_redirect', 'trp_patrols_no_cache' );

/**
 * Before 0.4.59 (kept, not registered).
 *
 * @param array $atts Attributes.
 * @return string
 */
function trp_patrol_roster_shortcode_v1( $atts ) {
	$atts = shortcode_atts( array( 'term' => 'current' ), $atts, 'trp_patrol_roster' );
	wp_enqueue_style( 'trp-patrols' );

	if ( ! is_user_logged_in() ) {
		return '<p class="trp-patrols-login">' . sprintf(
			/* translators: %s: log in link */
			esc_html__( 'Please %s to see the patrol rosters.', 'troop_press' ),
			'<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'log in', 'troop_press' ) . '</a>'
		) . '</p>';
	}

	$term = trp_patrols_term( $atts['term'] );
	$data = array_filter(
		trp_patrols_data( $term['start'] ),
		function ( $p ) {
			return $p['scouts'] || $p['pasms'];
		}
	);
	if ( ! $data ) {
		/* translators: %s: term label */
		return '<p>' . esc_html( sprintf( __( 'No patrols have been set up for %s yet.', 'troop_press' ), $term['label'] ) ) . '</p>';
	}

	$want = isset( $_GET['patrol'] ) ? sanitize_title( wp_unslash( $_GET['patrol'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$show = $data;
	if ( '' !== $want ) {
		$show = array_filter(
			$data,
			function ( $p ) use ( $want ) {
				return $p['slug'] === $want;
			}
		);
		$show = $show ? $show : $data;
	}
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
	?>
	<div class="trp-patrol-roster">
		<nav class="trp-patrol-nav" aria-label="<?php esc_attr_e( 'Patrols', 'troop_press' ); ?>">
			<a href="<?php echo esc_url( $base ); ?>" class="<?php echo count( $show ) === count( $data ) ? 'is-current' : ''; ?>"><?php esc_html_e( 'All patrols', 'troop_press' ); ?></a>
			<?php foreach ( $data as $p ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'patrol', $p['slug'], $base ) ); ?>" class="<?php echo 1 === count( $show ) && isset( $show[ (int) $p['id'] ] ) ? 'is-current' : ''; ?>"><?php echo esc_html( $p['name'] ); ?></a>
			<?php endforeach; ?>
		</nav>
		<p class="trp-patrol-term"><?php echo esc_html( $term['label'] ); ?></p>

		<?php foreach ( $show as $p ) : ?>
			<section class="trp-patrol" id="patrol-<?php echo esc_attr( $p['slug'] ); ?>">
				<header class="trp-patrol-head">
					<?php if ( $p['logo_id'] ) : ?>
						<span class="trp-patrol-logo"><?php echo wp_get_attachment_image( (int) $p['logo_id'], 'thumbnail', false, array( 'alt' => '' ) ); ?></span>
					<?php endif; ?>
					<div>
						<h2><?php echo esc_html( $p['name'] ); ?></h2>
						<p class="trp-patrol-meta">
							<?php
							$bits = array();
							if ( $p['section'] ) {
								$bits[] = $p['section'];
							}
							/* translators: %d: number of scouts */
							$bits[] = sprintf( _n( '%d scout', '%d scouts', count( $p['scouts'] ), 'troop_press' ), count( $p['scouts'] ) );
							if ( $p['pasms'] ) {
								/* translators: %s: names */
								$bits[] = sprintf( _n( 'PASM: %s', 'PASMs: %s', count( $p['pasms'] ), 'troop_press' ), implode( ', ', $p['pasms'] ) );
							}
							echo esc_html( implode( ' · ', $bits ) );
							?>
						</p>
					</div>
				</header>

				<?php if ( array_filter( $p['emails'] ) ) : ?>
					<div class="trp-patrol-emails">
						<?php foreach ( $p['emails'] as $key => $address ) : ?>
							<?php
							if ( '' === $address ) {
								continue;
							}
							?>
							<span class="trp-patrol-email">
								<a class="trp-patrol-btn" href="<?php echo esc_url( 'mailto:' . $address ); ?>" title="<?php echo esc_attr( $address ); ?>"><?php echo esc_html( $labels[ $key ] ); ?></a><button type="button" class="trp-patrol-copy" data-copy="<?php echo esc_attr( $address ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: address */ __( 'Copy %s', 'troop_press' ), $address ) ); ?>" title="<?php esc_attr_e( 'Copy address', 'troop_press' ); ?>">⧉</button>
							</span>
						<?php endforeach; ?>
						<?php if ( '' !== $note ) : ?>
							<p class="trp-patrol-note"><?php echo esc_html( $note ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $p['scouts'] ) : ?>
					<table class="trp-patrol-table">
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
								<tr>
									<td data-label="<?php esc_attr_e( 'Scout', 'troop_press' ); ?>"><?php echo esc_html( $s['name'] ); ?></td>
									<td data-label="<?php esc_attr_e( 'Rank', 'troop_press' ); ?>"><?php echo esc_html( $s['rank'] ); ?></td>
									<td data-label="<?php esc_attr_e( 'Position', 'troop_press' ); ?>"><?php echo esc_html( implode( ', ', $s['positions'] ) ); ?></td>
									<?php if ( $emails ) : ?>
										<td data-label="<?php esc_attr_e( 'Email', 'troop_press' ); ?>"><?php echo $s['email'] ? '<a href="' . esc_url( 'mailto:' . $s['email'] ) . '">' . esc_html( $s['email'] ) . '</a>' : ''; ?></td>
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
	document.querySelectorAll( ".trp-patrol-copy" ).forEach( function ( b ) {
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
// add_shortcode( 'trp_patrol_roster', 'trp_patrol_roster_shortcode' ); (0.4.59: registered in patrols-v2.php)

require_once __DIR__ . '/patrols-v2.php'; // Sections, hidden patrols and the 0.4.59 layout.
