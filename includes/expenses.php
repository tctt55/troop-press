<?php
/**
 * Expenses (1.22.0): reimbursement requests from two WS Form forms, reviewed
 * in TroopPress.
 *
 *   Scouts  "Grubmaster / Quartermaster / Other Expense Submission": one
 *           expense, for a campout month and a patrol.
 *   Adults  "Expense Reimbursement Request": any number of line items.
 *
 * The requests themselves stay in WS Form and are read from its tables
 * (trp_exp_items()). TroopPress keeps only the review:
 *
 *   trp_expenses  One row per reviewed submission (submit_id). Status
 *                 (pending, approved, partial, denied, paid), the amount
 *                 approved, the event it belongs to, the patrol (grubmaster
 *                 requests), when and how it was paid, and a note.
 *                 No row = pending.
 *
 * Field IDs for each form are in trp_exp_forms(); the form IDs and the grub
 * allowance per person are in Settings > Expenses.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_exp_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_expenses';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_expense_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_exp_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  submit_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'pending',
  requested decimal(10,2) DEFAULT NULL,
  approved_amount decimal(10,2) DEFAULT NULL,
  event_id bigint(20) unsigned DEFAULT NULL,
  patrol_id bigint(20) unsigned DEFAULT NULL,
  paid_date date DEFAULT NULL,
  paid_ref varchar(100) DEFAULT NULL,
  note text,
  reviewed_by bigint(20) unsigned DEFAULT NULL,
  reviewed_by_name varchar(100) DEFAULT NULL,
  reviewed_at datetime DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY submit_id (submit_id),
  KEY status (status),
  KEY event_id (event_id)
) {$charset};"
	);
}

/* ----- Forms ----- */

/**
 * The two forms and their field IDs.
 *
 * @return array[] 'scout' and 'adult'.
 */
function trp_exp_forms() {
	$s = trp_get_settings();
	return apply_filters(
		'trp_exp_forms',
		array(
			'scout' => array(
				'form_id'  => (int) $s['expense_form_scout'],
				'label'    => __( 'Scouts', 'troop_press' ),
				'name'     => 594,
				'email'    => 595,
				'phone'    => 596,
				'type'     => 617, // Grubmaster / Quartermaster / Youth Leadership.
				'month'    => 618,
				'year'     => 619,
				'patrol'   => 624,
				'members'  => 616, // Number of registered patrol members (as entered).
				'max'      => 709, // Max reimbursement the form worked out.
				'pay_to'   => 613,
				'addr1'    => 597,
				'addr2'    => 598,
				'city'     => 599,
				'state'    => 600,
				'zip'      => 601,
				'notes'    => 608,
				'total'    => 713,
				// One section per expense type; only the chosen one counts.
				'sections' => array(
					'Grubmaster'       => array(
						'category' => 604,
						'amount'   => 712,
						'files'    => 606,
					),
					'Quartermaster'    => array(
						'category' => 627,
						'amount'   => 714,
						'files'    => 629,
					),
					'Youth Leadership' => array(
						'category' => 662,
						'amount'   => 715,
						'other'    => 666,
						'files'    => 664,
					),
				),
				'method'   => 0, // The form says every scout expense is paid by mailed check.
			),
			'adult' => array(
				'form_id' => (int) $s['expense_form_adult'],
				'label'   => __( 'Adults', 'troop_press' ),
				'name'    => 367,
				'email'   => 377,
				'phone'   => 378,
				'method'  => 1229,
				'pay_to'  => 0,
				'addr1'   => 379,
				'addr2'   => 380,
				'city'    => 381,
				'state'   => 382,
				'zip'     => 383,
				'notes'   => 0,
				'total'   => 388,
				// Repeating section: one line per expense.
				'lines'   => array(
					'date'     => 384,
					'vendor'   => 370,
					'category' => 385,
					'other'    => 387,
					'files'    => 372,
					'amount'   => 375,
					'notes'    => 386,
				),
			),
		)
	);
}

/** @return array status => label */
function trp_exp_statuses() {
	return array(
		'pending'  => __( 'Pending', 'troop_press' ),
		'approved' => __( 'Approved', 'troop_press' ),
		'partial'  => __( 'Partial', 'troop_press' ),
		'denied'   => __( 'Denied', 'troop_press' ),
		'paid'     => __( 'Paid', 'troop_press' ),
	);
}

/** Statuses whose approved amount counts as approved money. */
function trp_exp_approved_statuses() {
	return array( 'approved', 'partial', 'paid' );
}

/* ----- Reading WS Form ----- */

/** @return bool WS Form's submission tables are here. */
function trp_exp_wsf_available() {
	return (bool) apply_filters( 'trp_exp_wsf_available', function_exists( 'trp_ns_wsf_available' ) && trp_ns_wsf_available() );
}

/**
 * A money amount from a field ("$1,076.40", "122.57"), or null when empty.
 *
 * @param mixed $value Raw value.
 * @return float|null
 */
function trp_exp_money( $value ) {
	$text = trp_ns_text( $value );
	$num  = preg_replace( '/[^0-9.\-]/', '', $text );
	if ( '' === $num || '-' === $num || '.' === $num ) {
		return null;
	}
	return round( (float) $num, 2 );
}

/**
 * Format money.
 *
 * @param float|null $amount Amount.
 * @return string
 */
function trp_exp_fmt( $amount ) {
	if ( null === $amount || '' === $amount ) {
		return '—';
	}
	$amount = (float) $amount;
	return ( $amount < 0 ? '-' : '' ) . '$' . number_format( abs( $amount ), 2 );
}

/**
 * Every submission of both forms, newest first, as expense items (see
 * trp_exp_build_item()), with the review merged in. Cached per request.
 *
 * @param bool $reset Read again.
 * @return array[] submit ID => item
 */
function trp_exp_items( $reset = false ) {
	static $items = null;
	if ( null !== $items && ! $reset ) {
		return $items;
	}
	$items = array();
	if ( ! trp_exp_wsf_available() ) {
		return $items;
	}
	global $wpdb;
	$forms   = trp_exp_forms();
	$by_form = array();
	foreach ( $forms as $key => $form ) {
		if ( $form['form_id'] > 0 ) {
			$by_form[ $form['form_id'] ] = $key;
		}
	}
	if ( ! $by_form ) {
		return $items;
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names and integer IDs.
	$submits = $wpdb->get_results(
		"SELECT id, form_id, date_added, hash, encrypted FROM {$wpdb->prefix}wsf_submit
		WHERE form_id IN (" . implode( ',', array_map( 'intval', array_keys( $by_form ) ) ) . ") AND status = 'publish'
		ORDER BY date_added DESC, id DESC",
		ARRAY_A
	);
	if ( ! $submits ) {
		return $items;
	}

	// Meta for all of them, in chunks: field ID => repeatable index (0 = none) => value.
	$values = array();
	$extra  = array();
	$crypt  = null;
	$enc    = array();
	foreach ( $submits as $s ) {
		$enc[ (int) $s['id'] ] = (int) $s['encrypted'];
	}
	foreach ( array_chunk( array_keys( $enc ), 400 ) as $chunk ) {
		$rows = $wpdb->get_results(
			"SELECT parent_id, field_id, repeatable_index, meta_key, meta_value FROM {$wpdb->prefix}wsf_submit_meta WHERE parent_id IN (" . implode( ',', $chunk ) . ')',
			ARRAY_A
		);
		foreach ( $rows as $m ) {
			$pid = (int) $m['parent_id'];
			$val = $m['meta_value'];
			if ( $enc[ $pid ] && class_exists( 'WS_Form_Encryption' ) ) {
				try {
					if ( null === $crypt ) {
						$crypt = new WS_Form_Encryption();
					}
					$dec = $crypt->decrypt( $val );
					if ( false !== $dec && null !== $dec ) {
						$val = $dec;
					}
				} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- keep the stored value.
				}
			}
			$val = maybe_unserialize( $val );
			$fid = (int) $m['field_id'];
			if ( $fid > 0 ) {
				$values[ $pid ][ $fid ][ (int) $m['repeatable_index'] ] = $val;
			} elseif ( '' !== (string) $m['meta_key'] ) {
				$extra[ $pid ][ $m['meta_key'] ] = $val;
			}
		}
	}
	// phpcs:enable

	$reviews = trp_exp_reviews();
	foreach ( $submits as $s ) {
		$id  = (int) $s['id'];
		$key = $by_form[ (int) $s['form_id'] ];
		$item = trp_exp_build_item(
			$key,
			$forms[ $key ],
			$s,
			isset( $values[ $id ] ) ? $values[ $id ] : array(),
			isset( $extra[ $id ] ) ? $extra[ $id ] : array()
		);
		$items[ $id ] = trp_exp_apply_review( $item, isset( $reviews[ $id ] ) ? $reviews[ $id ] : null );
	}
	return $items;
}

/**
 * One value of a submission: the plain field, or a repeating row.
 *
 * @param array $vals  field ID => index => value.
 * @param int   $field Field ID (0 = none).
 * @param int   $index Repeatable index (0 = not repeating).
 * @return mixed
 */
function trp_exp_val( $vals, $field, $index = 0 ) {
	if ( ! $field || ! isset( $vals[ $field ] ) ) {
		return '';
	}
	if ( isset( $vals[ $field ][ $index ] ) ) {
		return $vals[ $field ][ $index ];
	}
	if ( 0 === $index ) {
		return reset( $vals[ $field ] ); // A repeating field read as one value: its first row.
	}
	return '';
}

/**
 * Files in a file field's value.
 *
 * @param mixed $value Raw value.
 * @param int   $field Field ID.
 * @param int   $index Repeatable index.
 * @return array[] { name, type, size, field, index, n, object }
 */
function trp_exp_files( $value, $field, $index ) {
	$out = array();
	if ( ! is_array( $value ) ) {
		return $out;
	}
	foreach ( array_values( $value ) as $n => $f ) {
		$f = (array) $f;
		if ( empty( $f['name'] ) && empty( $f['attachment_id'] ) && empty( $f['url'] ) ) {
			continue;
		}
		$out[] = array(
			'name'   => isset( $f['name'] ) ? (string) $f['name'] : __( 'Receipt', 'troop_press' ),
			'type'   => isset( $f['type'] ) ? (string) $f['type'] : '',
			'field'  => (int) $field,
			'index'  => (int) $index,
			'n'      => (int) $n,
			'object' => $f,
		);
	}
	return $out;
}

/**
 * A receipt's URL (WS Form's download link; it works for logged-in admins).
 *
 * @param array  $file File from trp_exp_files().
 * @param string $hash Submission hash.
 * @return string '' when it cannot be built.
 */
function trp_exp_file_url( $file, $hash ) {
	$f = $file['object'];
	if ( ! empty( $f['url'] ) ) {
		return (string) $f['url'];
	}
	if ( ! empty( $f['attachment_id'] ) ) {
		$url = wp_get_attachment_url( (int) $f['attachment_id'] );
		if ( $url ) {
			return $url;
		}
	}
	if ( class_exists( 'WS_Form_File_Handler' ) ) {
		$handler = isset( $f['handler'] ) ? $f['handler'] : 'wsform';
		if ( isset( WS_Form_File_Handler::$file_handlers[ $handler ] ) ) {
			try {
				return (string) WS_Form_File_Handler::$file_handlers[ $handler ]->get_url( $f, $file['field'], $file['n'], $hash, $file['index'] );
			} catch ( Throwable $e ) {
				return '';
			}
		}
	}
	return '';
}

/**
 * The month number at the start of "January (NSCO)" etc.
 *
 * @param string $text Month text.
 * @return int 1-12, or 0.
 */
function trp_exp_month_num( $text ) {
	$text = strtolower( trim( (string) $text ) );
	for ( $m = 1; $m <= 12; $m++ ) {
		$name = strtolower( gmdate( 'F', gmmktime( 0, 0, 0, $m, 1, 2001 ) ) );
		if ( 0 === strpos( $text, $name ) || 0 === strpos( $text, substr( $name, 0, 3 ) ) ) {
			return $m;
		}
	}
	return 0;
}

/**
 * An expense item from a submission.
 *
 * @param string $key    'scout' or 'adult'.
 * @param array  $form   Form from trp_exp_forms().
 * @param array  $submit { id, form_id, date_added (GMT), hash }.
 * @param array  $vals   field ID => index => value.
 * @param array  $extra  Other meta (e.g. e-commerce totals).
 * @return array
 */
function trp_exp_build_item( $key, $form, $submit, $vals, $extra ) {
	$t    = function ( $field, $index = 0 ) use ( $vals ) {
		return trp_ns_text( trp_exp_val( $vals, $field, $index ) );
	};
	$date = get_date_from_gmt( $submit['date_added'] );

	$city_line = trim( $t( $form['city'] ) . ( '' !== $t( $form['state'] ) ? ', ' . $t( $form['state'] ) : '' ) . '  ' . $t( $form['zip'] ) );
	$address   = array_values( array_filter( array( $t( $form['addr1'] ), $t( $form['addr2'] ), trim( $city_line, ' ,' ) ), 'strlen' ) );

	$item = array(
		'id'        => (int) $submit['id'],
		'kind'      => $key,
		'form_id'   => (int) $submit['form_id'],
		'hash'      => (string) $submit['hash'],
		'date'      => $date,
		'year'      => (int) substr( $date, 0, 4 ),
		'name'      => $t( $form['name'] ),
		'email'     => strtolower( trim( $t( $form['email'] ) ) ),
		'phone'     => $t( $form['phone'] ),
		'method'    => $form['method'] ? $t( $form['method'] ) : __( 'Check (via Mail)', 'troop_press' ),
		'pay_to'    => $form['pay_to'] ? $t( $form['pay_to'] ) : '',
		'address'   => $address,
		'notes'     => $form['notes'] ? $t( $form['notes'] ) : '',
		'type'      => 'scout' === $key ? '' : __( 'Adult', 'troop_press' ),
		'month'     => 0,
		'camp_year' => 0,
		'patrol'    => '',
		'members'   => null,
		'max'       => null,
		'lines'     => array(),
		'requested' => null,
	);

	if ( 'scout' === $key ) {
		$type          = $t( $form['type'] );
		$item['type']  = '' !== $type ? $type : __( 'Scout', 'troop_press' );
		$sec           = isset( $form['sections'][ $type ] ) ? $form['sections'][ $type ] : reset( $form['sections'] );
		$item['month']     = trp_exp_month_num( $t( $form['month'] ) );
		$item['month_txt'] = $t( $form['month'] );
		$item['camp_year'] = (int) $t( $form['year'] );
		$item['patrol']    = $t( $form['patrol'] );
		$item['members']   = '' !== $t( $form['members'] ) ? (int) $t( $form['members'] ) : null;
		$item['max']       = trp_exp_money( trp_exp_val( $vals, $form['max'] ) );
		$amount            = trp_exp_money( trp_exp_val( $vals, $sec['amount'] ) );
		$item['lines'][]   = array(
			'date'     => '',
			'vendor'   => '',
			'category' => $t( $sec['category'] ),
			'other'    => isset( $sec['other'] ) ? $t( $sec['other'] ) : '',
			'amount'   => $amount,
			'notes'    => '',
			'files'    => trp_exp_files( trp_exp_val( $vals, $sec['files'] ), $sec['files'], 0 ),
		);
		$item['requested'] = trp_exp_money( trp_exp_val( $vals, $form['total'] ) );
		if ( null === $item['requested'] ) {
			$item['requested'] = $amount;
		}
	} else {
		$l       = $form['lines'];
		$indexes = array();
		foreach ( $l as $field ) {
			if ( isset( $vals[ $field ] ) ) {
				$indexes = array_merge( $indexes, array_keys( $vals[ $field ] ) );
			}
		}
		$indexes = array_unique( $indexes );
		sort( $indexes );
		$sum = 0.0;
		foreach ( $indexes as $i ) {
			$line = array(
				'date'     => (string) trp_ns_date( $t( $l['date'], $i ) ),
				'vendor'   => $t( $l['vendor'], $i ),
				'category' => $t( $l['category'], $i ),
				'other'    => $t( $l['other'], $i ),
				'amount'   => trp_exp_money( trp_exp_val( $vals, $l['amount'], $i ) ),
				'notes'    => $t( $l['notes'], $i ),
				'files'    => trp_exp_files( trp_exp_val( $vals, $l['files'], $i ), $l['files'], $i ),
			);
			if ( '' === $line['vendor'] && ! (float) $line['amount'] && ! $line['files'] && '' === $line['notes'] ) {
				continue; // An empty row ("Add" pressed, nothing entered).
			}
			$sum            += (float) $line['amount'];
			$item['lines'][] = $line;
		}
		$item['requested'] = trp_exp_money( trp_exp_val( $vals, $form['total'] ) );
		if ( null === $item['requested'] && $item['lines'] ) {
			$item['requested'] = round( $sum, 2 );
		}
	}

	// Older submissions kept the total in WS Form's e-commerce fields.
	if ( null === $item['requested'] ) {
		foreach ( $extra as $mk => $mv ) {
			if ( preg_match( '/cart_total$/', $mk ) ) {
				$item['requested'] = trp_exp_money( $mv );
				break;
			}
		}
	}

	$item['receipts'] = 0;
	foreach ( $item['lines'] as $line ) {
		$item['receipts'] += count( $line['files'] );
	}
	return $item;
}

/* ----- Reviews ----- */

/** @return array[] submit ID => review row */
function trp_exp_reviews() {
	global $wpdb;
	$out = array();
	foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . trp_exp_table(), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out[ (int) $r['submit_id'] ] = $r;
	}
	return $out;
}

/**
 * Add the review to an item: status, approved, event_id, patrol_id, paid_*, note.
 *
 * @param array      $item   Item.
 * @param array|null $review Review row.
 * @return array
 */
function trp_exp_apply_review( $item, $review ) {
	$item['review']    = $review;
	$item['status']    = $review ? $review['status'] : 'pending';
	$item['event_id']  = $review && $review['event_id'] ? (int) $review['event_id'] : 0;
	$item['patrol_id'] = $review && $review['patrol_id'] ? (int) $review['patrol_id'] : 0;
	$item['approved']  = null;
	if ( $review && in_array( $review['status'], trp_exp_approved_statuses(), true ) ) {
		$item['approved'] = null !== $review['approved_amount'] ? (float) $review['approved_amount'] : (float) $item['requested'];
	} elseif ( $review && 'denied' === $review['status'] ) {
		$item['approved'] = 0.0;
	}
	return $item;
}

/**
 * Save a review.
 *
 * @param array $item Item.
 * @param array $in   status, amount, event_id, patrol_id, paid_date, paid_ref, note.
 * @return array { ok: bool, status: string, message: string }
 */
function trp_exp_save_review( $item, $in ) {
	global $wpdb;
	$statuses = trp_exp_statuses();
	$status   = isset( $in['status'], $statuses[ $in['status'] ] ) ? $in['status'] : 'pending';
	$amount   = isset( $in['amount'] ) ? trp_exp_money( $in['amount'] ) : null;
	$req      = null !== $item['requested'] ? (float) $item['requested'] : null;
	$message  = '';

	if ( 'approved' === $status ) {
		if ( null !== $amount && null !== $req && abs( $amount - $req ) >= 0.005 ) {
			$status  = 'partial';
			$message = __( 'The amount is not what was requested, so it was saved as Partial.', 'troop_press' );
		} else {
			$amount = $req;
		}
	} elseif ( 'partial' === $status ) {
		if ( null === $amount ) {
			return array(
				'ok'      => false,
				'status'  => $status,
				'message' => __( 'Enter the amount approved for a partial approval.', 'troop_press' ),
			);
		}
	} elseif ( 'paid' === $status ) {
		if ( null === $amount ) {
			$amount = $item['approved'] ? $item['approved'] : $req;
		}
	} elseif ( 'denied' === $status ) {
		$amount = 0;
	} else {
		$amount = null;
	}

	$paid_date = isset( $in['paid_date'] ) ? trp_ns_date( $in['paid_date'] ) : null;
	if ( 'paid' === $status && ! $paid_date && empty( $in['no_paid_date'] ) ) {
		$paid_date = current_time( 'Y-m-d' );
	}
	$user = wp_get_current_user();
	$now  = current_time( 'mysql' );
	$data = array(
		'submit_id'        => (int) $item['id'],
		'form_id'          => (int) $item['form_id'],
		'status'           => $status,
		'requested'        => $req,
		'approved_amount'  => $amount,
		'event_id'         => ! empty( $in['event_id'] ) ? absint( $in['event_id'] ) : null,
		'patrol_id'        => ! empty( $in['patrol_id'] ) ? absint( $in['patrol_id'] ) : null,
		'paid_date'        => 'paid' === $status ? $paid_date : null,
		'paid_ref'         => isset( $in['paid_ref'] ) && '' !== trim( (string) $in['paid_ref'] ) ? mb_substr( sanitize_text_field( $in['paid_ref'] ), 0, 100 ) : null,
		'note'             => isset( $in['note'] ) && '' !== trim( (string) $in['note'] ) ? sanitize_textarea_field( $in['note'] ) : null,
		'reviewed_by'      => $user->ID ? (int) $user->ID : null,
		'reviewed_by_name' => $user->ID ? mb_substr( $user->display_name, 0, 100 ) : null,
		'reviewed_at'      => $now,
		'updated_at'       => $now,
	);
	$existing = $item['review'] ? (int) $item['review']['id'] : 0;
	if ( $existing ) {
		$ok = false !== $wpdb->update( trp_exp_table(), $data, array( 'id' => $existing ) );
	} else {
		$data['created_at'] = $now;
		$ok                 = false !== $wpdb->insert( trp_exp_table(), $data );
	}
	return array(
		'ok'      => $ok,
		'status'  => $status,
		'message' => $ok ? $message : __( 'The review could not be saved.', 'troop_press' ),
	);
}

/* ----- Who asked: matching and totals ----- */

/**
 * Email => roster IDs, from saved contacts.
 *
 * @return array
 */
function trp_exp_email_map() {
	static $map = null;
	if ( null === $map ) {
		global $wpdb;
		$map = array();
		foreach ( (array) $wpdb->get_results( "SELECT LOWER(TRIM(value)) AS email, roster_id FROM {$wpdb->prefix}trp_contacts WHERE type = 'email' AND roster_id IS NOT NULL", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$map[ $r['email'] ][ (int) $r['roster_id'] ] = true;
		}
	}
	return $map;
}

/**
 * Roster person an email belongs to, when it belongs to exactly one.
 * (A family email shared by brothers and parents matches nobody.)
 *
 * @param string $email Email.
 * @return int Roster ID or 0.
 */
function trp_exp_roster_for_email( $email ) {
	$map = trp_exp_email_map();
	return isset( $map[ $email ] ) && 1 === count( $map[ $email ] ) ? (int) key( $map[ $email ] ) : 0;
}

/**
 * Who a request is from, for totals: their roster person when the email is
 * theirs alone (so two of their addresses count together), else the email.
 *
 * @param array $item Item.
 * @return string
 */
function trp_exp_person_key( $item ) {
	$rid = trp_exp_roster_for_email( $item['email'] );
	if ( $rid ) {
		return 'r' . $rid;
	}
	return '' !== $item['email'] ? 'e:' . $item['email'] : 'n:' . strtolower( $item['name'] );
}

/**
 * Totals for everyone who asked.
 *
 * @return array person key => { all: totals, years: { year => totals } }
 *               totals = { count, requested, approved, paid, pending }
 */
function trp_exp_person_totals() {
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	$out   = array();
	$blank = array(
		'count'     => 0,
		'requested' => 0.0,
		'approved'  => 0.0,
		'paid'      => 0.0,
		'pending'   => 0,
	);
	foreach ( trp_exp_items() as $item ) {
		$k = trp_exp_person_key( $item );
		if ( ! isset( $out[ $k ] ) ) {
			$out[ $k ] = array(
				'all'   => $blank,
				'years' => array(),
			);
		}
		if ( ! isset( $out[ $k ]['years'][ $item['year'] ] ) ) {
			$out[ $k ]['years'][ $item['year'] ] = $blank;
		}
		$out[ $k ]['all']                   = trp_exp_add_to_totals( $out[ $k ]['all'], $item );
		$out[ $k ]['years'][ $item['year'] ] = trp_exp_add_to_totals( $out[ $k ]['years'][ $item['year'] ], $item );
	}
	return $out;
}

/**
 * Add one request to a set of totals.
 *
 * @param array $t    { count, requested, approved, paid, pending }.
 * @param array $item Item.
 * @return array
 */
function trp_exp_add_to_totals( $t, $item ) {
	++$t['count'];
	$t['requested'] += (float) $item['requested'];
	if ( in_array( $item['status'], trp_exp_approved_statuses(), true ) ) {
		$t['approved'] += (float) $item['approved'];
	}
	if ( 'paid' === $item['status'] ) {
		$t['paid'] += (float) $item['approved'];
	}
	if ( 'pending' === $item['status'] ) {
		++$t['pending'];
	}
	return $t;
}

/* ----- Events ----- */

/** @return array[] All events, oldest first: id, type, title, start_date, end_date, attendance_status. */
function trp_exp_events() {
	static $events = null;
	if ( null === $events ) {
		global $wpdb;
		$events = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, type, title, start_date, end_date, attendance_status FROM ' . trp_ev_table( 'events' ) . ' ORDER BY start_date, id', ARRAY_A ) as $e ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$events[ (int) $e['id'] ] = $e;
		}
	}
	return $events;
}

/**
 * Event label, e.g. "Mar 6–8, 2026 · Double Lake".
 *
 * @param array $e Event.
 * @return string
 */
function trp_exp_event_label( $e ) {
	return trp_event_date_range( $e['start_date'], $e['end_date'] ) . ' · ' . $e['title'];
}

/**
 * The event a request most likely belongs to.
 *   Scouts: the campout (overnight, not a troop meeting) in the month they chose.
 *   Adults: the first event starting on or up to three weeks after the
 *           earliest expense date, or one the date falls in.
 *
 * @param array $item Item.
 * @return int Event ID or 0.
 */
function trp_exp_suggest_event( $item ) {
	$events = trp_exp_events();
	if ( 'scout' === $item['kind'] ) {
		if ( ! $item['month'] || ! $item['camp_year'] ) {
			return 0;
		}
		$ym   = sprintf( '%04d-%02d', $item['camp_year'], $item['month'] );
		$best = 0;
		foreach ( $events as $id => $e ) {
			if ( 'troop_meeting' === $e['type'] || substr( $e['start_date'], 0, 7 ) !== $ym ) {
				continue;
			}
			$overnight = $e['end_date'] && $e['end_date'] > $e['start_date'];
			if ( $overnight ) {
				return $id;
			}
			if ( ! $best ) {
				$best = $id;
			}
		}
		return $best;
	}

	$dates = array_filter( wp_list_pluck( $item['lines'], 'date' ) );
	if ( ! $dates ) {
		return 0;
	}
	sort( $dates );
	$d     = strtotime( $dates[0] . ' UTC' );
	$best  = 0;
	$score = PHP_INT_MAX;
	foreach ( $events as $id => $e ) {
		if ( 'troop_meeting' === $e['type'] ) {
			continue;
		}
		$s   = strtotime( $e['start_date'] . ' UTC' );
		$end = strtotime( ( $e['end_date'] ? $e['end_date'] : $e['start_date'] ) . ' UTC' );
		if ( $d >= $s && $d <= $end ) {
			$sc = 0;
		} elseif ( $d < $s ) {
			$sc = (int) round( ( $s - $d ) / DAY_IN_SECONDS );
			if ( $sc > 21 ) {
				continue;
			}
		} else {
			continue;
		}
		if ( $sc < $score ) {
			$score = $sc;
			$best  = $id;
		}
	}
	return $best;
}

/* ----- Grubmaster check ----- */

/**
 * Patrol name in comparable form: "Tiger Patrol" -> "tiger", "Anteaters" -> "anteater".
 *
 * @param string $name Name.
 * @return string[] Words.
 */
function trp_exp_patrol_words( $name ) {
	$name  = strtolower( preg_replace( '/[^a-z0-9]+/i', ' ', (string) $name ) );
	$words = array();
	foreach ( preg_split( '/\s+/', trim( $name ) ) as $w ) {
		if ( '' === $w || 'patrol' === $w || 'the' === $w ) {
			continue;
		}
		if ( strlen( $w ) > 3 && 's' === substr( $w, -1 ) && 'ss' !== substr( $w, -2 ) ) {
			$w = substr( $w, 0, -1 );
		}
		$words[] = $w;
	}
	return $words;
}

/**
 * The patrol a typed patrol name means.
 *
 * @param string $text What they typed.
 * @return int Patrol ID or 0.
 */
function trp_exp_match_patrol( $text ) {
	global $wpdb;
	static $patrols = null;
	if ( null === $patrols ) {
		$patrols = $wpdb->get_results( "SELECT id, name, is_active FROM {$wpdb->prefix}trp_patrols ORDER BY is_active DESC, name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	$typed = trp_exp_patrol_words( $text );
	if ( ! $typed ) {
		return 0;
	}
	$best     = 0;
	$best_len = 0;
	foreach ( $patrols as $p ) {
		$words = trp_exp_patrol_words( $p['name'] );
		if ( ! $words ) {
			continue;
		}
		if ( $words === $typed ) {
			return (int) $p['id'];
		}
		// Every word of the patrol's name is in what they typed ("OSP anaconda").
		if ( ! array_diff( $words, $typed ) && count( $words ) > $best_len ) {
			$best     = (int) $p['id'];
			$best_len = count( $words );
		}
	}
	return $best;
}

/**
 * Who in the patrol was at the event.
 *
 * @param int $patrol_id Patrol.
 * @param int $event_id  Event.
 * @return array|null { members, present: names[], day_only: names[], recorded: bool, term } or null.
 */
function trp_exp_patrol_attendance( $patrol_id, $event_id ) {
	global $wpdb;
	$events = trp_exp_events();
	if ( ! $patrol_id || ! isset( $events[ $event_id ] ) ) {
		return null;
	}
	$event  = $events[ $event_id ];
	$term   = trp_term_for_date( $event['start_date'] );
	$roster = $wpdb->prefix . 'trp_roster';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT r.id, r.first_name, r.goes_by, r.last_name, a.status
			FROM {$wpdb->prefix}trp_patrol_members pm
			JOIN {$roster} r ON r.id = pm.roster_id
			LEFT JOIN " . trp_ev_table( 'attendance' ) . ' a ON a.roster_id = pm.roster_id AND a.event_id = %d
			WHERE pm.patrol_id = %d AND pm.term_start = %s
			ORDER BY r.last_name, r.first_name',
			$event_id,
			$patrol_id,
			$term['start']
		),
		ARRAY_A
	);
	$recorded = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . trp_ev_table( 'attendance' ) . " WHERE event_id = %d AND status IN ('present','day_only')", $event_id ) ) > 0;
	// phpcs:enable
	$out = array(
		'members'  => count( $rows ),
		'present'  => array(),
		'day_only' => array(),
		'recorded' => $recorded,
		'term'     => $term['label'],
	);
	foreach ( $rows as $r ) {
		$name = ( '' !== (string) $r['goes_by'] ? $r['goes_by'] : $r['first_name'] ) . ' ' . $r['last_name'];
		if ( 'present' === $r['status'] ) {
			$out['present'][] = $name;
		} elseif ( 'day_only' === $r['status'] ) {
			$out['day_only'][] = $name;
		}
	}
	return $out;
}
