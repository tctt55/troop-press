<?php
/**
 * Join page visit counts (0.4.61, DB 1.51.0).
 *
 * Counts only, per day and source, in trp_join_stats: page views, visitors
 * (first visit that day in that browser, from a flag the browser keeps),
 * plans viewed ("See your plan") and plans emailed. No IP address, email or
 * other personal detail is stored here.
 *
 * Source: a ?src= tag on the link (flyer, pack55…; utm_source works too),
 * else the site the visitor came from (google, facebook…), else "direct".
 * The page's script remembers it for the visit, so a plan viewed or emailed
 * later counts for the same source.
 *
 * The page's script sends each count after the page loads (admin-ajax:
 * trp_join_hit), so it works with cached pages and skips most bots. People
 * who can see the Join page settings are not counted.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_join_stats_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_join_stats';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_join_stats_table( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_join_stats_table() . " (
  day date NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'direct',
  source varchar(60) NOT NULL DEFAULT '',
  views int(10) unsigned NOT NULL DEFAULT 0,
  visitors int(10) unsigned NOT NULL DEFAULT 0,
  plans int(10) unsigned NOT NULL DEFAULT 0,
  emails int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,kind,source)
) {$charset};"
	);
}

/**
 * Where a visit came from.
 *
 * @param string $tag ?src= value.
 * @param string $ref Referring site's host name, 'self' for this site, '' for none.
 * @return array kind (tag|site|direct), source
 */
function trp_join_stats_source( $tag, $ref ) {
	$tag = substr( preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $tag ) ), 0, 40 );
	if ( '' !== $tag ) {
		return array( 'tag', $tag );
	}
	$ref = strtolower( trim( (string) $ref ) );
	if ( 'self' === $ref ) {
		return array( 'site', 'self' );
	}
	$ref = preg_replace( '/^(www|m|l|lm|mobile)\./', '', $ref );
	if ( '' === $ref || ! preg_match( '/^[a-z0-9.-]{1,60}$/', $ref ) ) {
		return array( 'direct', '' );
	}
	$known = array(
		'google'    => '/(^|\.)google\.[a-z.]+$/',
		'bing'      => '/(^|\.)bing\.com$/',
		'duckduckgo' => '/(^|\.)duckduckgo\.com$/',
		'yahoo'     => '/(^|\.)yahoo\.[a-z.]+$/',
		'facebook'  => '/(^|\.)(facebook\.com|fb\.com|fb\.me)$/',
		'instagram' => '/(^|\.)instagram\.com$/',
		'nextdoor'  => '/(^|\.)nextdoor\.com$/',
		'scouting.org' => '/(^|\.)(scouting\.org|beascout\.scouting\.org)$/',
		'chatgpt'   => '/(^|\.)(chatgpt\.com|openai\.com)$/',
	);
	foreach ( $known as $name => $re ) {
		if ( preg_match( $re, $ref ) ) {
			return array( 'site', $name );
		}
	}
	return array( 'site', $ref );
}

/**
 * Add to today's counts.
 *
 * @param string $kind   tag|site|direct.
 * @param string $source Source.
 * @param array  $add    views, visitors, plans, emails => amount.
 */
function trp_join_stats_add( $kind, $source, $add ) {
	global $wpdb;
	$v = array();
	foreach ( array( 'views', 'visitors', 'plans', 'emails' ) as $col ) {
		$v[ $col ] = max( 0, (int) ( $add[ $col ] ?? 0 ) );
	}
	if ( ! array_sum( $v ) ) {
		return;
	}
	$table = trp_join_stats_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$table} (day, kind, source, views, visitors, plans, emails) VALUES (%s, %s, %s, %d, %d, %d, %d)
			ON DUPLICATE KEY UPDATE views = views + VALUES(views), visitors = visitors + VALUES(visitors), plans = plans + VALUES(plans), emails = emails + VALUES(emails)",
			current_time( 'Y-m-d' ),
			$kind,
			mb_substr( (string) $source, 0, 60 ),
			$v['views'],
			$v['visitors'],
			$v['plans'],
			$v['emails']
		)
	);
}

/** Should this request be left out (our own people, bots, too many)? */
function trp_join_stats_skip() {
	if ( is_user_logged_in() && function_exists( 'trp_can' ) && trp_can( 'join', 'view' ) ) {
		return true;
	}
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|preview|headless|lighthouse|pingdom|monitor/i', $ua ) ) {
		return true;
	}
	// At most 60 counts an hour from one address (kept only as a hash, for an hour).
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'trp_join_hit_' . md5( wp_salt() . $ip );
	$n   = (int) get_transient( $key );
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	return $n >= 60;
}

/** Source from a request (src, ref). */
function trp_join_stats_request_source() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- public counter, no nonce (cached pages).
	$tag = isset( $_POST['src'] ) ? sanitize_text_field( wp_unslash( $_POST['src'] ) ) : '';
	$ref = isset( $_POST['ref'] ) ? sanitize_text_field( wp_unslash( $_POST['ref'] ) ) : '';
	// phpcs:enable
	return trp_join_stats_source( $tag, $ref );
}

/** A count from the page (admin-ajax: trp_join_hit): event view (with visitor 0/1) or plan. */
function trp_join_ajax_hit() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	$event   = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( $_POST['event'] ) ) : '';
	$visitor = ! empty( $_POST['visitor'] );
	// phpcs:enable
	if ( in_array( $event, array( 'view', 'plan' ), true ) && ! trp_join_stats_skip() ) {
		list( $kind, $source ) = trp_join_stats_request_source();
		trp_join_stats_add(
			$kind,
			$source,
			'view' === $event ? array(
				'views'    => 1,
				'visitors' => $visitor ? 1 : 0,
			) : array( 'plans' => 1 )
		);
	}
	wp_send_json_success();
}
add_action( 'wp_ajax_trp_join_hit', 'trp_join_ajax_hit' );
add_action( 'wp_ajax_nopriv_trp_join_hit', 'trp_join_ajax_hit' );

/** A plan was emailed: count it for the visit's source (called from trp_join_ajax_email()). */
function trp_join_stats_emailed() {
	if ( is_user_logged_in() && function_exists( 'trp_can' ) && trp_can( 'join', 'view' ) ) {
		return;
	}
	list( $kind, $source ) = trp_join_stats_request_source();
	trp_join_stats_add( $kind, $source, array( 'emails' => 1 ) );
}

/**
 * Totals.
 *
 * @param string $from   First day (Y-m-d), '' for all.
 * @param string $group  '' (one row), day, month or source.
 * @return array[]
 */
function trp_join_stats_totals( $from = '', $group = '' ) {
	global $wpdb;
	$table = trp_join_stats_table();
	$where = '' !== $from ? $wpdb->prepare( 'WHERE day >= %s', $from ) : '';
	$sum   = 'SUM(views) AS views, SUM(visitors) AS visitors, SUM(plans) AS plans, SUM(emails) AS emails';
	switch ( $group ) {
		case 'day':
			$sql = "SELECT day AS k, {$sum} FROM {$table} {$where} GROUP BY day ORDER BY day";
			break;
		case 'month':
			$sql = "SELECT DATE_FORMAT(day, '%Y-%m') AS k, {$sum} FROM {$table} {$where} GROUP BY k ORDER BY k DESC";
			break;
		case 'source':
			$sql = "SELECT kind, source, {$sum} FROM {$table} {$where} GROUP BY kind, source ORDER BY visitors DESC, views DESC";
			break;
		default:
			$sql = "SELECT {$sum} FROM {$table} {$where}";
	}
	$rows = (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	foreach ( $rows as &$r ) {
		foreach ( array( 'views', 'visitors', 'plans', 'emails' ) as $c ) {
			$r[ $c ] = (int) $r[ $c ];
		}
	}
	return $rows;
}

/**
 * A source as shown to admins.
 *
 * @param string $kind   tag|site|direct.
 * @param string $source Source.
 * @return string
 */
function trp_join_stats_source_label( $kind, $source ) {
	if ( 'direct' === $kind ) {
		return __( 'Direct (typed, bookmark, app or unknown)', 'troop_press' );
	}
	if ( 'site' === $kind && 'self' === $source ) {
		return __( 'Your own site (menus, other pages)', 'troop_press' );
	}
	return $source;
}
