<?php
/**
 * Merit badge counselor survey (0.4.53, DB 1.45.0).
 *
 * Each counselor gets a personal link (no login): ?trp_mbcs={roster_id}.{code},
 * the code kept in trp_mbc.link_code. The page asks:
 *  - "Are you actively counseling MBs for {unit} Scouts?" (trp_mbc.active).
 *    No: hidden from the finder page, the badge questions skipped.
 *  - For each of their badges: a status (Do Not List, Open for Requests,
 *    For Partial Completion, Group Classes), "Have you taught this yet?",
 *    and, when not yet, "Would you like to shadow another MBC?". For Group
 *    Classes: ideal class size, number of classes and class length.
 *  - "Anything to add?" (trp_mbc.survey_note).
 *
 * Statuses are for leaders for now: Do Not List hides the badge on the finder
 * (counseling = 0); the other three show it as before (counseling = 1, status).
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/* ----- Statuses ----- */

/**
 * Badge statuses, in survey order. '' = not asked yet (admin only).
 *
 * @return array
 */
function trp_mbc_status_labels() {
	return array(
		'hide'    => __( 'Do Not List', 'troop_press' ),
		'open'    => __( 'Open for Requests', 'troop_press' ),
		'partial' => __( 'For Partial Completion', 'troop_press' ),
		'group'   => __( 'Group Classes', 'troop_press' ),
	);
}

/**
 * A badge link's status: hide, open, partial, group, or '' (not asked).
 * "Do Not List" is kept as counseling = 0, the others as counseling = 1 plus status.
 *
 * @param array $l Link row.
 * @return string
 */
function trp_mbc_link_status( $l ) {
	if ( '0' === (string) $l['counseling'] ) {
		return 'hide';
	}
	$s = isset( $l['status'] ) ? (string) $l['status'] : '';
	if ( in_array( $s, array( 'open', 'partial', 'group' ), true ) ) {
		return $s;
	}
	return '1' === (string) $l['counseling'] ? 'open' : '';
}

/**
 * Set a badge link's status.
 *
 * @param int    $link_id Link.
 * @param string $status  hide, open, partial, group or ''.
 */
function trp_mbc_set_link_status( $link_id, $status ) {
	global $wpdb;
	$t = trp_mbc_table( 'links' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( 'hide' === $status ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET counseling = 0, status = NULL WHERE id = %d", $link_id ) );
	} elseif ( in_array( $status, array( 'open', 'partial', 'group' ), true ) ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET counseling = 1, status = %s WHERE id = %d", $status, $link_id ) );
	} else {
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET counseling = NULL, status = NULL WHERE id = %d", $link_id ) );
	}
	// phpcs:enable
}

/**
 * The badges a counselor is asked about: still on the council's list, or added by hand. By badge name.
 *
 * @param array $c Counselor (trp_mbc_counselors()).
 * @return array badge_id => link row
 */
function trp_mbc_survey_links( $c ) {
	$badges = trp_mbc_badges();
	$out    = array();
	foreach ( $c['links'] as $bid => $l ) {
		if ( isset( $badges[ $bid ] ) && ( (int) $l['on_latest'] || 'manual' === $l['source'] ) ) {
			$out[ $bid ] = $l;
		}
	}
	uksort(
		$out,
		function ( $a, $b ) use ( $badges ) {
			return strcasecmp( $badges[ $a ]['name'], $badges[ $b ]['name'] );
		}
	);
	return $out;
}

/**
 * One line about a link's survey answers, for leaders: "Group Classes · taught · 6 Scouts, 2 classes, 2 hours".
 *
 * @param array $l Link row.
 * @return string
 */
function trp_mbc_link_summary( $l ) {
	$labels = trp_mbc_status_labels();
	$st     = trp_mbc_link_status( $l );
	$bits   = array( '' === $st ? __( 'Not asked yet', 'troop_press' ) : $labels[ $st ] );
	if ( 'hide' !== $st ) {
		if ( '1' === (string) $l['taught'] ) {
			$bits[] = __( 'has taught it', 'troop_press' );
		} elseif ( '0' === (string) $l['taught'] ) {
			$bits[] = __( 'not taught yet', 'troop_press' );
			if ( '1' === (string) $l['shadow'] ) {
				$bits[] = __( 'would like to shadow', 'troop_press' );
			}
		}
		if ( 'group' === $st ) {
			$cls = array();
			if ( $l['class_size'] ) {
				/* translators: %d: number of Scouts */
				$cls[] = sprintf( _n( '%d Scout', '%d Scouts', (int) $l['class_size'], 'troop_press' ), (int) $l['class_size'] );
			}
			if ( $l['class_count'] ) {
				/* translators: %d: number of classes */
				$cls[] = sprintf( _n( '%d class', '%d classes', (int) $l['class_count'], 'troop_press' ), (int) $l['class_count'] );
			}
			if ( '' !== (string) $l['class_length'] ) {
				$cls[] = (string) $l['class_length'];
			}
			if ( $cls ) {
				$bits[] = implode( ', ', $cls );
			}
		}
	}
	return implode( ' · ', $bits );
}

/* ----- The personal link ----- */

/**
 * A counselor's survey code, made the first time it is needed.
 *
 * @param int  $roster_id Counselor.
 * @param bool $renew     Replace it (the old link stops working).
 * @return string
 */
function trp_mbc_survey_code( $roster_id, $renew = false ) {
	global $wpdb;
	$t    = trp_mbc_table( 'counselors' );
	$code = $renew ? '' : (string) $wpdb->get_var( $wpdb->prepare( "SELECT link_code FROM {$t} WHERE roster_id = %d", $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $code ) ) {
		$code = bin2hex( random_bytes( 16 ) );
		$wpdb->update( $t, array( 'link_code' => $code ), array( 'roster_id' => (int) $roster_id ) );
	}
	return $code;
}

/** @return string The counselor's survey address. */
function trp_mbc_survey_url( $roster_id ) {
	return add_query_arg( 'trp_mbcs', (int) $roster_id . '.' . trp_mbc_survey_code( $roster_id ), home_url( '/' ) );
}

/**
 * The counselor for a link value, or null.
 *
 * @param string $value id.code.
 * @return array|null From trp_mbc_counselors().
 */
function trp_mbc_survey_find( $value ) {
	if ( ! preg_match( '/^(\d+)\.([a-f0-9]{32})$/', (string) $value, $m ) ) {
		return null;
	}
	$all = trp_mbc_counselors( array( 'roster_id' => (int) $m[1] ) );
	$c   = isset( $all[ (int) $m[1] ] ) ? $all[ (int) $m[1] ] : null;
	return $c && preg_match( '/^[a-f0-9]{32}$/', (string) $c['link_code'] ) && hash_equals( (string) $c['link_code'], $m[2] ) ? $c : null;
}

/* ----- Email ----- */

/** The survey email, editable in Settings > Emails. */
function trp_mbc_survey_email_template( $templates ) {
	$templates['mbc_survey'] = array(
		'label'       => __( 'Merit badge counselor survey', 'troop_press' ),
		'description' => __( 'Sent from Merit Badges > Survey, with each counselor\'s personal survey link.', 'troop_press' ),
		'to'          => __( 'The counselor.', 'troop_press' ),
		'subject'     => __( '{first_name}, a quick merit badge counselor survey from {unit}', 'troop_press' ),
		'body'        => __( "Hi {first_name},\n\nThank you for serving as a merit badge counselor for {unit} Scouts. Please take a few minutes to tell us which badges you are counseling now and how you like to work with Scouts:\n\n{link}\n\nIt lists the badges the council has for you: {badges}. You can open the link again later to change your answers.\n\nThis link is just for you, so please don't share it.\n\nThank you,\n{unit}", 'troop_press' ),
		'tags'        => array(
			'first_name' => __( 'The counselor\'s first name', 'troop_press' ),
			'name'       => __( 'The counselor\'s name', 'troop_press' ),
			'badges'     => __( 'Their badges, e.g. Camping, Cooking', 'troop_press' ),
			'link'       => __( 'Their personal survey link', 'troop_press' ),
			'unit'       => __( 'Your unit, e.g. Troop 55', 'troop_press' ),
		),
	);
	return $templates;
}
add_filter( 'trp_email_templates', 'trp_mbc_survey_email_template' );

/**
 * The survey email's tags for one counselor.
 *
 * @param array $c Counselor.
 * @return array
 */
function trp_mbc_survey_vars( $c ) {
	$badges = trp_mbc_badges();
	$names  = array();
	foreach ( array_keys( trp_mbc_survey_links( $c ) ) as $bid ) {
		$names[] = $badges[ $bid ]['name'];
	}
	return array(
		'first_name' => ! empty( $c['goes_by'] ) ? $c['goes_by'] : $c['first_name'],
		'name'       => $c['name'],
		'badges'     => $names ? implode( ', ', $names ) : __( '(none listed yet)', 'troop_press' ),
		'link'       => trp_mbc_survey_url( (int) $c['roster_id'] ),
	);
}

/**
 * A mailto: link with the survey email filled in, to send from your own mail.
 *
 * @param array $c Counselor.
 * @return string '' when there is no email address.
 */
function trp_mbc_survey_mailto( $c ) {
	$to = trp_mbc_counselor_email( (int) $c['roster_id'] );
	if ( ! is_email( $to ) ) {
		return '';
	}
	$mail = trp_email_render( 'mbc_survey', trp_mbc_survey_vars( $c ) );
	$body = str_replace( array( "\r\n", "\r" ), "\n", $mail['body'] );
	return 'mailto:' . str_replace( '%40', '@', rawurlencode( $to ) ) . '?subject=' . rawurlencode( $mail['subject'] ) . '&body=' . str_replace( '%0A', '%0D%0A', rawurlencode( $body ) );
}

/**
 * Email a counselor the survey.
 *
 * @param array $c    Counselor.
 * @param array $opts Sending as (see trp_email_send()).
 * @return string|WP_Error Address.
 */
function trp_mbc_survey_send( $c, $opts = array() ) {
	global $wpdb;
	$to = trp_mbc_counselor_email( (int) $c['roster_id'] );
	if ( ! is_email( $to ) ) {
		return new WP_Error( 'email', __( 'No email address', 'troop_press' ) );
	}
	if ( ! trp_email_send( 'mbc_survey', array( $to ), trp_mbc_survey_vars( $c ), (int) $c['roster_id'], null, $opts ) ) {
		return new WP_Error( 'mail', __( 'The email could not be sent', 'troop_press' ) );
	}
	$wpdb->update( trp_mbc_table( 'counselors' ), array( 'survey_sent_at' => current_time( 'mysql', true ) ), array( 'roster_id' => (int) $c['roster_id'] ) );
	return $to;
}

/* ----- Saving answers ----- */

/**
 * Read posted answers (raw $_POST-shaped array) into clean values.
 *
 * @param array $c    Counselor.
 * @param array $post Posted values (unslashed).
 * @return array active ('1'|'0'|''), note, badges[ bid ] => status, taught, shadow, class_size, class_count, class_length
 */
function trp_mbc_survey_read( $c, $post ) {
	$yn  = function ( $v ) {
		$v = (string) $v;
		return in_array( $v, array( '1', '0' ), true ) ? $v : '';
	};
	$num = function ( $v ) {
		$v = absint( $v );
		return $v >= 1 && $v <= 999 ? $v : null;
	};
	$out = array(
		'active' => $yn( isset( $post['active'] ) ? $post['active'] : '' ),
		'note'   => mb_substr( trim( sanitize_textarea_field( isset( $post['note'] ) ? (string) $post['note'] : '' ) ), 0, 2000 ),
		'badges' => array(),
	);
	$b   = isset( $post['b'] ) && is_array( $post['b'] ) ? $post['b'] : array();
	foreach ( array_keys( trp_mbc_survey_links( $c ) ) as $bid ) {
		$r  = isset( $b[ $bid ] ) && is_array( $b[ $bid ] ) ? $b[ $bid ] : array();
		$st = isset( $r['status'] ) ? (string) $r['status'] : '';
		$out['badges'][ $bid ] = array(
			'status'       => isset( trp_mbc_status_labels()[ $st ] ) ? $st : '',
			'taught'       => $yn( isset( $r['taught'] ) ? $r['taught'] : '' ),
			'shadow'       => $yn( isset( $r['shadow'] ) ? $r['shadow'] : '' ),
			'class_size'   => $num( isset( $r['class_size'] ) ? $r['class_size'] : 0 ),
			'class_count'  => $num( isset( $r['class_count'] ) ? $r['class_count'] : 0 ),
			'class_length' => mb_substr( trim( sanitize_text_field( isset( $r['class_length'] ) ? (string) $r['class_length'] : '' ) ), 0, 40 ),
		);
	}
	return $out;
}

/**
 * Check and save a counselor's answers.
 *
 * @param array $c   Counselor.
 * @param array $ans From trp_mbc_survey_read().
 * @return true|WP_Error
 */
function trp_mbc_survey_save( $c, $ans ) {
	global $wpdb;
	if ( '' === $ans['active'] ) {
		return new WP_Error( 'active', __( 'Please answer the first question: are you actively counseling merit badges?', 'troop_press' ) );
	}
	$badges = trp_mbc_badges();
	if ( '1' === $ans['active'] ) {
		$missing = array();
		foreach ( $ans['badges'] as $bid => $a ) {
			if ( '' === $a['status'] || ( 'hide' !== $a['status'] && '' === $a['taught'] ) ) {
				$missing[] = $badges[ $bid ]['name'];
			}
		}
		if ( $missing ) {
			/* translators: %s: badge names */
			return new WP_Error( 'badges', sprintf( __( 'Please choose a status, and whether you have taught it, for: %s.', 'troop_press' ), implode( ', ', $missing ) ) );
		}
	}
	$rid = (int) $c['roster_id'];
	$wpdb->update(
		trp_mbc_table( 'counselors' ),
		array(
			'active'      => (int) $ans['active'],
			'survey_note' => '' !== $ans['note'] ? $ans['note'] : null,
			'surveyed_at' => current_time( 'mysql', true ),
			'updated_at'  => current_time( 'mysql', true ),
		),
		array( 'roster_id' => $rid )
	);
	if ( '1' === $ans['active'] ) {
		foreach ( $ans['badges'] as $bid => $a ) {
			$l = $c['links'][ $bid ];
			trp_mbc_set_link_status( (int) $l['id'], $a['status'] );
			$hide  = 'hide' === $a['status'];
			$group = 'group' === $a['status'];
			$set   = array(
				'taught'       => $hide || '' === $a['taught'] ? null : (int) $a['taught'],
				'shadow'       => ! $hide && '0' === $a['taught'] && '' !== $a['shadow'] ? (int) $a['shadow'] : null,
				'class_size'   => $group ? $a['class_size'] : null,
				'class_count'  => $group ? $a['class_count'] : null,
				'class_length' => $group && '' !== $a['class_length'] ? $a['class_length'] : null,
			);
			// $wpdb->update() writes '' for null; set NULLs by hand.
			$cols = array();
			$vals = array();
			foreach ( $set as $k => $v ) {
				if ( null === $v ) {
					$cols[] = "{$k} = NULL";
				} else {
					$cols[] = "{$k} = " . ( is_int( $v ) ? '%d' : '%s' );
					$vals[] = $v;
				}
			}
			$vals[] = (int) $l['id'];
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . trp_mbc_table( 'links' ) . ' SET ' . implode( ', ', $cols ) . ' WHERE id = %d', $vals ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- column names are fixed above.
		}
	}
	do_action( 'trp_mbc_survey_saved', $rid, $ans );
	return true;
}

/* ----- The counselor's page ----- */

/** Opening a survey link, or saving from it. */
function trp_mbc_survey_page() {
	if ( empty( $_GET['trp_mbcs'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$value = sanitize_text_field( wp_unslash( $_GET['trp_mbcs'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$c     = trp_mbc_survey_find( $value );
	nocache_headers();
	if ( ! $c ) {
		trp_mbc_survey_render( null, array( 'error' => __( 'This link doesn\'t work. It may have been replaced by a newer one: check your email, or ask the troop\'s Advancement Chair.', 'troop_press' ) ) );
		exit;
	}
	global $wpdb;
	$state = array();
	// The code in the link is the key (no account), so it is checked again on save.
	if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && isset( $_POST['trp_mbcs_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$posted = isset( $_POST['trp_mbcs'] ) ? sanitize_text_field( wp_unslash( $_POST['trp_mbcs'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ans    = trp_mbc_survey_read( $c, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the link code is the key; each value is cleaned in trp_mbc_survey_read().
		if ( ! hash_equals( $value, $posted ) ) {
			$state['error'] = __( 'Please try again.', 'troop_press' );
		} else {
			$saved = trp_mbc_survey_save( $c, $ans );
			if ( is_wp_error( $saved ) ) {
				$state['error'] = $saved->get_error_message();
				$state['ans']   = $ans;
			} else {
				wp_safe_redirect( add_query_arg( array( 'trp_mbcs' => $value, 'saved' => 1 ), home_url( '/' ) ) );
				exit;
			}
		}
	}
	if ( empty( $c['survey_opened_at'] ) ) {
		$wpdb->update( trp_mbc_table( 'counselors' ), array( 'survey_opened_at' => current_time( 'mysql', true ) ), array( 'roster_id' => (int) $c['roster_id'] ) );
	}
	$state['saved'] = ! empty( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	trp_mbc_survey_render( $c, $state, $value );
	exit;
}
add_action( 'template_redirect', 'trp_mbc_survey_page', 1 );

/**
 * The survey page (its own page, not the theme's: it works on phones).
 *
 * @param array|null $c     Counselor.
 * @param array      $state error, saved, ans (posted answers to show again).
 * @param string     $value The link value.
 */
function trp_mbc_survey_render( $c, $state, $value = '' ) {
	$unit   = trp_unit_name();
	$badges = trp_mbc_badges();
	$labels = trp_mbc_status_labels();
	$links  = $c ? trp_mbc_survey_links( $c ) : array();
	// What to show: posted answers after an error, else what is saved.
	if ( ! empty( $state['ans'] ) ) {
		$ans = $state['ans'];
	} else {
		$ans = array(
			'active' => $c && null !== $c['active'] ? (string) (int) $c['active'] : '',
			'note'   => $c ? (string) $c['survey_note'] : '',
			'badges' => array(),
		);
		foreach ( $links as $bid => $l ) {
			$asked                 = ! empty( $c['surveyed_at'] );
			$ans['badges'][ $bid ] = array(
				'status'       => $asked ? trp_mbc_link_status( $l ) : '',
				'taught'       => null === $l['taught'] ? '' : (string) (int) $l['taught'],
				'shadow'       => null === $l['shadow'] ? '' : (string) (int) $l['shadow'],
				'class_size'   => $l['class_size'] ? (int) $l['class_size'] : null,
				'class_count'  => $l['class_count'] ? (int) $l['class_count'] : null,
				'class_length' => (string) $l['class_length'],
			);
		}
	}
	$first = $c ? ( ! empty( $c['goes_by'] ) ? $c['goes_by'] : $c['first_name'] ) : '';
	if ( ! headers_sent() ) {
		header( 'Content-Type: text/html; charset=utf-8' );
	}
	$radio = function ( $name, $val, $cur, $label, $extra = '' ) {
		return '<label class="mbcs-opt"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '"' . checked( (string) $cur, (string) $val, false ) . $extra . '> ' . esc_html( $label ) . '</label>';
	};
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: unit */ __( 'Merit badge counselor survey – %s', 'troop_press' ), $unit ) ); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f3f5f8;color:#17202b;font:16px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif}
.mbcs{max-width:760px;margin:0 auto;padding:18px 14px 40px}
.mbcs h1{font-size:1.45em;margin:6px 0 4px;color:#1d3f73}
.mbcs-sub{color:#55606e;margin:0 0 16px}
.mbcs-card{background:#fff;border:1px solid #dde3ea;border-radius:12px;padding:16px 18px;margin:0 0 14px}
.mbcs-q{font-weight:700;margin:0 0 8px;font-size:1.05em}
.mbcs-opt{display:inline-flex;align-items:center;gap:6px;margin:4px 18px 4px 0;cursor:pointer}
.mbcs-opt input{width:20px;height:20px;margin:0}
.mbcs-help{color:#55606e;font-size:.92em;margin:4px 0 0}
.mbcs-badge{border-top:1px solid #e7ebf0;padding:14px 0}
.mbcs-badge:first-of-type{border-top:0;padding-top:4px}
.mbcs-bname{display:flex;align-items:center;gap:10px;font-weight:700;font-size:1.05em;margin:0 0 8px}
.mbcs-bname .trp-mbc-ico{display:inline-flex;line-height:0;border-radius:50%}
.mbcs-row{display:flex;flex-wrap:wrap;align-items:center;gap:6px 12px;margin:6px 0}
.mbcs-row>.mbcs-lab{font-weight:600;min-width:12em}
.mbcs select,.mbcs input[type=number],.mbcs input[type=text],.mbcs textarea{font:inherit;padding:8px 10px;border:1px solid #b8c2cf;border-radius:8px;background:#fff;max-width:100%}
.mbcs select{min-width:14em}
.mbcs input[type=number]{width:6em}
.mbcs input[type=text]{width:12em}
.mbcs textarea{width:100%}
.mbcs-class{background:#f5f8fc;border-radius:8px;padding:8px 12px;margin-top:8px}
.mbcs-class label{display:inline-flex;flex-direction:column;gap:2px;margin:4px 14px 4px 0;font-weight:600;font-size:.92em}
.mbcs-msg{border-radius:10px;padding:12px 14px;margin:0 0 14px;font-weight:600}
.mbcs-msg.is-ok{background:#e6f4ea;color:#1e6b34}.mbcs-msg.is-err{background:#fbe5e5;color:#a12626}
.mbcs-send{font:inherit;font-weight:700;background:#2c5aa0;color:#fff;border:0;border-radius:10px;padding:12px 26px;cursor:pointer}
.mbcs-send:hover{background:#234a85}
[hidden]{display:none!important}
</style>
</head>
<body>
<main class="mbcs">
	<h1><?php esc_html_e( 'Merit badge counselor survey', 'troop_press' ); ?></h1>
	<?php if ( ! $c ) : ?>
		<div class="mbcs-msg is-err"><?php echo esc_html( $state['error'] ); ?></div>
	<?php else : ?>
		<p class="mbcs-sub">
			<?php
			/* translators: 1: first name, 2: unit */
			echo esc_html( sprintf( __( 'Hi %1$s, thank you for counseling %2$s Scouts. Your answers go to the troop\'s leaders and help Scouts find the right counselor.', 'troop_press' ), $first, $unit ) );
			?>
		</p>
		<?php if ( ! empty( $state['saved'] ) ) : ?>
			<div class="mbcs-msg is-ok"><?php esc_html_e( 'Thank you! Your answers are saved. You can change them here any time.', 'troop_press' ); ?></div>
		<?php elseif ( ! empty( $state['error'] ) ) : ?>
			<div class="mbcs-msg is-err" role="alert"><?php echo esc_html( $state['error'] ); ?></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( add_query_arg( 'trp_mbcs', $value, home_url( '/' ) ) ); ?>" id="mbcs-form">
			<input type="hidden" name="trp_mbcs" value="<?php echo esc_attr( $value ); ?>">
			<input type="hidden" name="trp_mbcs_save" value="1">
			<div class="mbcs-card">
				<p class="mbcs-q">
					<?php
					/* translators: %s: unit */
					echo esc_html( sprintf( __( 'Are you actively counseling merit badges for %s Scouts?', 'troop_press' ), $unit ) );
					?>
				</p>
				<?php echo $radio( 'active', '1', $ans['active'], __( 'Yes', 'troop_press' ) ) . $radio( 'active', '0', $ans['active'], __( 'No, not right now', 'troop_press' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped. ?>
			</div>

			<div class="mbcs-card" id="mbcs-badges"<?php echo '1' === $ans['active'] ? '' : ' hidden'; ?>>
				<p class="mbcs-q"><?php esc_html_e( 'Your merit badges', 'troop_press' ); ?></p>
				<p class="mbcs-help"><?php esc_html_e( 'These are the badges the council has for you. For each, choose how you would like to counsel it. "Do Not List" keeps it off the troop\'s counselor list for now.', 'troop_press' ); ?></p>
				<?php if ( ! $links ) : ?>
					<p><?php esc_html_e( 'We don\'t have any badges listed for you yet. Tell us which ones under "Anything to add?" below.', 'troop_press' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $links as $bid => $l ) : ?>
					<?php
					$a = isset( $ans['badges'][ $bid ] ) ? $ans['badges'][ $bid ] : array( 'status' => '', 'taught' => '', 'shadow' => '', 'class_size' => null, 'class_count' => null, 'class_length' => '' );
					$p = 'b[' . (int) $bid . ']';
					?>
					<div class="mbcs-badge" data-badge="<?php echo (int) $bid; ?>">
						<div class="mbcs-bname"><?php echo trp_mbc_icon( $badges[ $bid ], 34 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <span><?php echo esc_html( $badges[ $bid ]['name'] ); ?></span></div>
						<div class="mbcs-row">
							<label class="mbcs-lab" for="mbcs-st-<?php echo (int) $bid; ?>"><?php esc_html_e( 'Status', 'troop_press' ); ?></label>
							<select id="mbcs-st-<?php echo (int) $bid; ?>" name="<?php echo esc_attr( $p ); ?>[status]" class="mbcs-status">
								<option value=""><?php esc_html_e( 'Choose…', 'troop_press' ); ?></option>
								<?php foreach ( $labels as $k => $lab ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $a['status'], $k ); ?>><?php echo esc_html( $lab ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="mbcs-row mbcs-taught"<?php echo 'hide' === $a['status'] ? ' hidden' : ''; ?>>
							<span class="mbcs-lab"><?php esc_html_e( 'Have you taught this yet?', 'troop_press' ); ?></span>
							<?php echo $radio( $p . '[taught]', '1', $a['taught'], __( 'Yes', 'troop_press' ) ) . $radio( $p . '[taught]', '0', $a['taught'], __( 'Not yet', 'troop_press' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
						<div class="mbcs-row mbcs-shadow"<?php echo 'hide' !== $a['status'] && '0' === $a['taught'] ? '' : ' hidden'; ?>>
							<span class="mbcs-lab"><?php esc_html_e( 'Would you like to shadow another merit badge counselor for it?', 'troop_press' ); ?></span>
							<?php echo $radio( $p . '[shadow]', '1', $a['shadow'], __( 'Yes', 'troop_press' ) ) . $radio( $p . '[shadow]', '0', $a['shadow'], __( 'No', 'troop_press' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
						<div class="mbcs-class"<?php echo 'group' === $a['status'] ? '' : ' hidden'; ?>>
							<label><?php esc_html_e( 'Ideal class size', 'troop_press' ); ?> <input type="number" min="1" max="999" name="<?php echo esc_attr( $p ); ?>[class_size]" value="<?php echo esc_attr( (string) $a['class_size'] ); ?>" placeholder="<?php esc_attr_e( 'Scouts', 'troop_press' ); ?>"></label>
							<label><?php esc_html_e( 'Number of classes', 'troop_press' ); ?> <input type="number" min="1" max="999" name="<?php echo esc_attr( $p ); ?>[class_count]" value="<?php echo esc_attr( (string) $a['class_count'] ); ?>"></label>
							<label><?php esc_html_e( 'Class length', 'troop_press' ); ?> <input type="text" maxlength="40" name="<?php echo esc_attr( $p ); ?>[class_length]" value="<?php echo esc_attr( $a['class_length'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. 2 hours', 'troop_press' ); ?>"></label>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="mbcs-card">
				<p class="mbcs-q"><label for="mbcs-note"><?php esc_html_e( 'Anything to add?', 'troop_press' ); ?></label></p>
				<textarea id="mbcs-note" name="note" rows="4" maxlength="2000" placeholder="<?php esc_attr_e( 'e.g. other badges you counsel, days that work best, anything the troop should know', 'troop_press' ); ?>"><?php echo esc_textarea( $ans['note'] ); ?></textarea>
			</div>
			<p><button type="submit" class="mbcs-send"><?php esc_html_e( 'Save my answers', 'troop_press' ); ?></button></p>
		</form>
		<script>
		(function(){
			var f=document.getElementById('mbcs-form'),box=document.getElementById('mbcs-badges');
			function sync(){
				var act=f.querySelector('input[name="active"]:checked');box.hidden=!act||act.value!=='1';
				box.querySelectorAll('.mbcs-badge').forEach(function(b){
					var st=b.querySelector('.mbcs-status').value,t=b.querySelector('.mbcs-taught input:checked');
					b.querySelector('.mbcs-taught').hidden=st==='hide';
					b.querySelector('.mbcs-shadow').hidden=st==='hide'||!t||t.value!=='0';
					b.querySelector('.mbcs-class').hidden=st!=='group';
				});
			}
			f.addEventListener('change',sync);sync();
		})();
		</script>
	<?php endif; ?>
</main>
</body>
</html>
	<?php
}
