<?php
/**
 * Calendar feeds (iCal / .ics, e.g. a Google Calendar's "address in iCal
 * format"): read, cached and expanded into dated occurrences. Read-only:
 * events stay in Google; nothing is copied into TroopPress tables.
 *
 * trp_ical_occurrences( $url, $from, $to ) is the one call to use. It is the
 * first step towards TroopPress showing its own calendar (in place of The
 * Events Calendar); the Join page uses it now (includes/join.php).
 *
 * Handles what Google sends: all-day and timed events (UTC or with a time
 * zone), repeating events (RRULE: daily, weekly, monthly, yearly; INTERVAL,
 * UNTIL, COUNT, BYDAY incl. "1TH" / "-1FR", BYMONTHDAY), skipped dates
 * (EXDATE), single changed dates (RECURRENCE-ID) and cancelled events.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a feed is kept before it is read again. */
define( 'TRP_ICAL_CACHE', HOUR_IN_SECONDS );

/**
 * The feed's events, parsed (from the cache when fresh). If Google cannot be
 * reached, the last copy that was read is used.
 *
 * @param string $url   Feed address (webcal:// works too).
 * @param bool   $fresh Read it again now.
 * @return array array( events => parsed events, fetched => GMT time read, error => '' or message )
 */
function trp_ical_feed( $url, $fresh = false ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return array( 'events' => array(), 'fetched' => '', 'error' => '' );
	}
	$url  = preg_replace( '#^webcal://#i', 'https://', $url );
	$key  = 'trp_ical_' . md5( $url );
	$data = $fresh ? false : get_transient( $key );
	if ( is_array( $data ) ) {
		return $data;
	}
	$res  = wp_safe_remote_get(
		$url,
		array(
			'timeout'    => 15,
			'user-agent' => 'TroopPress/' . TRP_VERSION . '; ' . home_url( '/' ),
		)
	);
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$body = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
	if ( 200 !== $code || false === strpos( $body, 'BEGIN:VCALENDAR' ) ) {
		$last  = get_option( $key . '_last' );
		$error = is_wp_error( $res ) ? $res->get_error_message() : sprintf( /* translators: %d: HTTP status */ __( 'The calendar address answered with status %d, not a calendar.', 'troop_press' ), $code );
		$data  = is_array( $last ) ? array_merge( $last, array( 'error' => $error ) ) : array( 'events' => array(), 'fetched' => '', 'error' => $error );
		set_transient( $key, $data, 10 * MINUTE_IN_SECONDS ); // Try again in a while, not on every page view.
		return $data;
	}
	$data = array(
		'events'  => trp_ical_parse( $body, gmdate( 'Y-m-d', time() - 31 * DAY_IN_SECONDS ) ),
		'fetched' => gmdate( 'Y-m-d H:i:s' ),
		'error'   => '',
	);
	set_transient( $key, $data, TRP_ICAL_CACHE );
	update_option( $key . '_last', $data, false );
	return $data;
}

/**
 * Forget a feed's cached copy (e.g. when its address changes).
 *
 * @param string $url Feed address.
 */
function trp_ical_forget( $url ) {
	$url = preg_replace( '#^webcal://#i', 'https://', trim( (string) $url ) );
	delete_transient( 'trp_ical_' . md5( $url ) );
}

/**
 * Parse iCal text into events. Events that ended before $keep_from (and
 * do not repeat past it) are dropped, to keep the cache small.
 *
 * @param string $text      iCal text.
 * @param string $keep_from Y-m-d.
 * @return array[] Each: uid, summary, description, location, status, start, end (see trp_ical_time()), rrule (array), exdates (local 'Y-m-d H:i' or 'Y-m-d'), recurrence_id ('' or local).
 */
function trp_ical_parse( $text, $keep_from = '' ) {
	$text = preg_replace( "/\r\n|\r/", "\n", (string) $text );
	$text = preg_replace( "/\n[ \t]/", '', $text ); // Unfold long lines.
	$cal_tz = preg_match( '/^X-WR-TIMEZONE:(.+)$/m', $text, $m ) ? trim( $m[1] ) : '';
	trp_ical_zone( $cal_tz );
	$out    = array();
	if ( ! preg_match_all( '/^BEGIN:VEVENT$(.*?)^END:VEVENT$/ms', $text, $blocks ) ) {
		return $out;
	}
	foreach ( $blocks[1] as $block ) {
		$ev = array(
			'uid'           => '',
			'summary'       => '',
			'description'   => '',
			'location'      => '',
			'status'        => '',
			'start'         => null,
			'end'           => null,
			'rrule'         => array(),
			'exdates'       => array(),
			'recurrence_id' => '',
			'zone'          => $cal_tz,
		);
		foreach ( explode( "\n", trim( $block ) ) as $line ) {
			if ( ! preg_match( '/^([A-Z-]+)((?:;[^:]*)?):(.*)$/', $line, $p ) ) {
				continue;
			}
			$name   = $p[1];
			$params = trp_ical_params( $p[2] );
			$value  = $p[3];
			switch ( $name ) {
				case 'UID':
					$ev['uid'] = trim( $value );
					break;
				case 'SUMMARY':
				case 'DESCRIPTION':
				case 'LOCATION':
					$ev[ strtolower( $name ) ] = trp_ical_unescape( $value );
					break;
				case 'STATUS':
					$ev['status'] = strtoupper( trim( $value ) );
					break;
				case 'DTSTART':
				case 'DTEND':
					$ev[ 'DTSTART' === $name ? 'start' : 'end' ] = trp_ical_time( $value, $params, $cal_tz );
					break;
				case 'RRULE':
					foreach ( explode( ';', $value ) as $part ) {
						$kv = explode( '=', $part, 2 );
						if ( 2 === count( $kv ) ) {
							$ev['rrule'][ strtoupper( $kv[0] ) ] = strtoupper( $kv[1] );
						}
					}
					break;
				case 'EXDATE':
					foreach ( explode( ',', $value ) as $v ) {
						$t = trp_ical_time( $v, $params, $cal_tz );
						if ( $t ) {
							$ev['exdates'][] = $t['key'];
						}
					}
					break;
				case 'RECURRENCE-ID':
					$t                   = trp_ical_time( $value, $params, $cal_tz );
					$ev['recurrence_id'] = $t ? $t['key'] : '';
					break;
			}
		}
		if ( ! $ev['start'] || '' === $ev['uid'] ) {
			continue;
		}
		if ( ! $ev['end'] ) {
			$ev['end'] = $ev['start']['all_day'] ? trp_ical_shift( $ev['start'], '+1 day' ) : $ev['start'];
		}
		if ( $keep_from && $ev['end']['date'] < $keep_from ) {
			// Over: a one-off event, or a repeating one whose UNTIL has passed.
			// (Repeats with no end, or a COUNT, are kept.)
			$until = isset( $ev['rrule']['UNTIL'] ) ? substr( $ev['rrule']['UNTIL'], 0, 4 ) . '-' . substr( $ev['rrule']['UNTIL'], 4, 2 ) . '-' . substr( $ev['rrule']['UNTIL'], 6, 2 ) : '';
			if ( ! $ev['rrule'] || ( '' !== $until && $until < $keep_from ) ) {
				continue;
			}
		}
		$out[] = $ev;
	}
	return $out;
}

/**
 * Zone times are shown in: the site's, unless the site is left on UTC (the
 * WordPress default) and the calendar has its own; then the calendar's.
 *
 * @param string|null $cal_tz Set the calendar's zone (as read from the feed).
 * @return DateTimeZone
 */
function trp_ical_zone( $cal_tz = null ) {
	static $cal = '';
	if ( null !== $cal_tz ) {
		$cal = (string) $cal_tz;
	}
	$site = wp_timezone();
	if ( '' !== $cal && in_array( $site->getName(), array( 'UTC', '+00:00', 'Etc/UTC' ), true ) ) {
		try {
			return new DateTimeZone( $cal );
		} catch ( Exception $e ) {
			return $site;
		}
	}
	return $site;
}

/**
 * @param string $raw ";TZID=America/Chicago;VALUE=DATE".
 * @return array NAME => value
 */
function trp_ical_params( $raw ) {
	$out = array();
	foreach ( explode( ';', ltrim( (string) $raw, ';' ) ) as $part ) {
		$kv = explode( '=', $part, 2 );
		if ( 2 === count( $kv ) ) {
			$out[ strtoupper( $kv[0] ) ] = trim( $kv[1], '"' );
		}
	}
	return $out;
}

/**
 * @param string $value Escaped text.
 * @return string
 */
function trp_ical_unescape( $value ) {
	return strtr(
		(string) $value,
		array(
			'\\n' => "\n",
			'\\N' => "\n",
			'\\,' => ',',
			'\\;' => ';',
			'\\\\' => '\\',
		)
	);
}

/**
 * A date or time, in the site's time zone.
 *
 * @param string $value  20270109T180000Z, 20270105T190000 (with TZID) or 20270110.
 * @param array  $params TZID, VALUE.
 * @param string $cal_tz The calendar's own time zone (floating times).
 * @return array|null all_day, date (Y-m-d), time (H:i, '' all day), key (match key for EXDATE / RECURRENCE-ID), tz (zone to repeat in), ts.
 */
function trp_ical_time( $value, $params, $cal_tz = '' ) {
	$value = trim( (string) $value );
	if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $m ) || ( isset( $params['VALUE'] ) && 'DATE' === strtoupper( $params['VALUE'] ) && preg_match( '/^(\d{4})(\d{2})(\d{2})/', $value, $m ) ) ) {
		$date = $m[1] . '-' . $m[2] . '-' . $m[3];
		return array(
			'all_day' => true,
			'date'    => $date,
			'time'    => '',
			'key'     => $date,
			'tz'      => '',
			'ts'      => strtotime( $date . ' 00:00:00 UTC' ),
		);
	}
	if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/', $value, $m ) ) {
		return null;
	}
	$site = trp_ical_zone();
	try {
		if ( 'Z' === $m[7] ) {
			$zone = new DateTimeZone( 'UTC' );
		} elseif ( ! empty( $params['TZID'] ) ) {
			$zone = new DateTimeZone( $params['TZID'] );
		} else {
			$zone = '' !== $cal_tz ? new DateTimeZone( $cal_tz ) : $site;
		}
	} catch ( Exception $e ) {
		$zone = $site;
	}
	$dt = new DateTime( "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}", $zone );
	// return trp_ical_local( $dt, 'UTC' === $zone->getName() ? $site->getName() : $zone->getName() );
	return trp_ical_local( $dt, $zone->getName() ); // A UTC start repeats in UTC (RFC 5545); Google gives repeating events a zone.
}

/**
 * @param DateTime $dt   Moment.
 * @param string   $zone Zone repeats are worked out in (keeps 7:00 pm at 7:00 pm across daylight saving).
 * @return array
 */
function trp_ical_local( $dt, $zone ) {
	$local = clone $dt;
	$local->setTimezone( trp_ical_zone() );
	return array(
		'all_day' => false,
		'date'    => $local->format( 'Y-m-d' ),
		'time'    => $local->format( 'H:i' ),
		'key'     => $local->format( 'Y-m-d H:i' ),
		'tz'      => $zone,
		'ts'      => $dt->getTimestamp(),
	);
}

/**
 * Move a time by a relative amount, keeping its wall-clock time in its zone.
 *
 * @param array  $t      From trp_ical_time().
 * @param string $modify e.g. '+1 day'.
 * @return array
 */
function trp_ical_shift( $t, $modify ) {
	if ( $t['all_day'] ) {
		$date = gmdate( 'Y-m-d', strtotime( $t['date'] . ' ' . $modify . ' UTC' ) );
		return trp_ical_time( str_replace( '-', '', $date ), array() );
	}
	$dt = new DateTime( '@' . $t['ts'] );
	$dt->setTimezone( new DateTimeZone( $t['tz'] ) );
	$dt->modify( $modify );
	return trp_ical_local( $dt, $t['tz'] );
}

/**
 * Event times on one date (for repeats): the start's wall-clock time on $date.
 *
 * @param array  $start From trp_ical_time().
 * @param string $date  Y-m-d in the start's zone.
 * @return array
 */
function trp_ical_on_date( $start, $date ) {
	if ( $start['all_day'] ) {
		return trp_ical_time( str_replace( '-', '', $date ), array() );
	}
	$zone = new DateTimeZone( $start['tz'] );
	$orig = new DateTime( '@' . $start['ts'] );
	$orig->setTimezone( $zone );
	$dt = new DateTime( $date . ' ' . $orig->format( 'H:i:s' ), $zone );
	return trp_ical_local( $dt, $start['tz'] );
}

/**
 * Dates a repeating event falls on, from its start up to $to.
 *
 * @param array  $ev Parsed event.
 * @param string $to Y-m-d.
 * @return string[] Y-m-d dates in the event's own zone, start included.
 */
function trp_ical_rrule_dates( $ev, $to ) {
	$r     = $ev['rrule'];
	$freq  = isset( $r['FREQ'] ) ? $r['FREQ'] : '';
	$every = isset( $r['INTERVAL'] ) ? max( 1, (int) $r['INTERVAL'] ) : 1;
	$count = isset( $r['COUNT'] ) ? (int) $r['COUNT'] : 0;
	$until = '';
	if ( isset( $r['UNTIL'] ) && preg_match( '/^(\d{4})(\d{2})(\d{2})(T(\d{2})(\d{2})(\d{2})Z?)?/', $r['UNTIL'], $m ) ) {
		if ( ! empty( $m[4] ) && ! $ev['start']['all_day'] ) {
			$u = new DateTime( "{$m[1]}-{$m[2]}-{$m[3]} {$m[5]}:{$m[6]}:{$m[7]}", new DateTimeZone( 'Z' === substr( $r['UNTIL'], -1 ) ? 'UTC' : $ev['start']['tz'] ) );
			$u->setTimezone( new DateTimeZone( $ev['start']['tz'] ) );
			$until = $u->format( 'Y-m-d' );
		} else {
			$until = "{$m[1]}-{$m[2]}-{$m[3]}";
		}
	}
	if ( ! in_array( $freq, array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ), true ) ) {
		return array();
	}
	// The start date in the event's own zone.
	if ( $ev['start']['all_day'] ) {
		$first = $ev['start']['date'];
	} else {
		$d = new DateTime( '@' . $ev['start']['ts'] );
		$d->setTimezone( new DateTimeZone( $ev['start']['tz'] ) );
		$first = $d->format( 'Y-m-d' );
	}
	$last  = '' !== $until && $until < $to ? $until : $to;
	$names = array( 'SU' => 0, 'MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6 );
	$byday = array();
	if ( ! empty( $r['BYDAY'] ) ) {
		foreach ( explode( ',', $r['BYDAY'] ) as $b ) {
			if ( preg_match( '/^([+-]?\d+)?(SU|MO|TU|WE|TH|FR|SA)$/', $b, $m ) ) {
				$byday[] = array( '' === $m[1] ? 0 : (int) $m[1], $names[ $m[2] ] );
			}
		}
	}
	$bymd = ! empty( $r['BYMONTHDAY'] ) ? array_map( 'intval', explode( ',', $r['BYMONTHDAY'] ) ) : array();

	$dates = array();
	$base  = new DateTime( $first . ' 12:00:00', new DateTimeZone( 'UTC' ) );
	$guard = 0;
	while ( $guard++ < 3000 ) {
		$candidates = array();
		if ( 'DAILY' === $freq ) {
			$candidates[] = $base->format( 'Y-m-d' );
		} elseif ( 'WEEKLY' === $freq ) {
			$week_start = clone $base;
			$week_start->modify( '-' . (int) $week_start->format( 'w' ) . ' days' ); // Sunday of that week.
			$days = $byday ? wp_list_pluck( $byday, 1 ) : array( (int) $base->format( 'w' ) );
			sort( $days );
			foreach ( $days as $dow ) {
				$c = clone $week_start;
				$c->modify( '+' . $dow . ' days' );
				$candidates[] = $c->format( 'Y-m-d' );
			}
		} elseif ( 'MONTHLY' === $freq ) {
			$y   = (int) $base->format( 'Y' );
			$mon = (int) $base->format( 'n' );
			$dim = (int) $base->format( 't' );
			if ( $byday ) {
				foreach ( $byday as $b ) {
					$hits = array();
					for ( $day = 1; $day <= $dim; $day++ ) {
						if ( (int) gmdate( 'w', gmmktime( 12, 0, 0, $mon, $day, $y ) ) === $b[1] ) {
							$hits[] = $day;
						}
					}
					$pick = 0 === $b[0] ? $hits : array( $b[0] > 0 ? ( $hits[ $b[0] - 1 ] ?? null ) : ( $hits[ count( $hits ) + $b[0] ] ?? null ) );
					foreach ( array_filter( $pick ) as $day ) {
						$candidates[] = sprintf( '%04d-%02d-%02d', $y, $mon, $day );
					}
				}
			} else {
				foreach ( $bymd ? $bymd : array( (int) substr( $first, 8, 2 ) ) as $md ) {
					$day = $md < 0 ? $dim + $md + 1 : $md;
					if ( $day >= 1 && $day <= $dim ) {
						$candidates[] = sprintf( '%04d-%02d-%02d', $y, $mon, $day );
					}
				}
			}
			sort( $candidates );
		} else { // YEARLY: same month and day.
			$y = (int) $base->format( 'Y' );
			if ( checkdate( (int) substr( $first, 5, 2 ), (int) substr( $first, 8, 2 ), $y ) ) {
				$candidates[] = $y . substr( $first, 4 );
			}
		}
		foreach ( $candidates as $c ) {
			if ( $c < $first ) {
				continue;
			}
			if ( $c > $last || ( $count && count( $dates ) >= $count ) ) {
				return $dates;
			}
			$dates[] = $c;
		}
		if ( $base->format( 'Y-m-d' ) > $last ) {
			return $dates;
		}
		// Next period (monthly: from the 1st, so short months are not skipped).
		if ( 'DAILY' === $freq ) {
			$base->modify( '+' . $every . ' days' );
		} elseif ( 'WEEKLY' === $freq ) {
			$base->modify( '+' . ( 7 * $every ) . ' days' );
		} elseif ( 'MONTHLY' === $freq ) {
			$base->modify( 'first day of this month' );
			$base->modify( '+' . $every . ' months' );
		} else {
			$base->modify( '+' . $every . ' years' );
		}
	}
	return $dates;
}

/**
 * Occurrences of a feed's events between two dates, in date order.
 *
 * @param string $url  Feed address.
 * @param string $from Y-m-d (an event still going on this day counts).
 * @param string $to   Y-m-d.
 * @return array[] Each: uid, key (uid, plus the date for one date of a repeating event), summary, description, location,
 *                 all_day, start_date, start_time (H:i or ''), end_date (last day), end_time, repeats (bool).
 */
function trp_ical_occurrences( $url, $from, $to ) {
	$feed = trp_ical_feed( $url );
	return trp_ical_expand( $feed['events'], $from, $to );
}

/**
 * Occurrences of parsed events between two dates (see trp_ical_occurrences()).
 *
 * @param array[] $events From trp_ical_parse().
 * @param string  $from   Y-m-d.
 * @param string  $to     Y-m-d.
 * @return array[]
 */
function trp_ical_expand( $events, $from, $to ) {
	if ( $events ) {
		trp_ical_zone( isset( $events[0]['zone'] ) ? $events[0]['zone'] : '' );
	}
	$overrides = array();
	foreach ( $events as $ev ) {
		if ( '' !== $ev['recurrence_id'] ) {
			$overrides[ $ev['uid'] ][ $ev['recurrence_id'] ] = $ev;
		}
	}
	$out = array();
	$add = function ( $ev, $start, $end, $repeats, $key ) use ( &$out, $from, $to ) {
		if ( 'CANCELLED' === $ev['status'] ) {
			return;
		}
		// All-day ends are the day after; timed events ending at midnight end that day.
		$last = $end['all_day'] || '00:00' === $end['time'] ? gmdate( 'Y-m-d', strtotime( $end['date'] . ' -1 day UTC' ) ) : $end['date'];
		$last = $last < $start['date'] ? $start['date'] : $last;
		if ( $last < $from || $start['date'] > $to ) {
			return;
		}
		$out[] = array(
			'uid'         => $ev['uid'],
			'key'         => $repeats ? $ev['uid'] . '|' . $start['date'] : $ev['uid'],
			'summary'     => $ev['summary'],
			'description' => $ev['description'],
			'location'    => $ev['location'],
			'all_day'     => $start['all_day'],
			'start_date'  => $start['date'],
			'start_time'  => $start['time'],
			'end_date'    => $last,
			'end_time'    => $end['all_day'] ? '' : $end['time'],
			'repeats'     => $repeats,
			'sort'        => $start['ts'],
		);
	};
	foreach ( $events as $ev ) {
		if ( '' !== $ev['recurrence_id'] ) {
			// A changed date of a repeating event: shown in place of that date (below),
			// or on its own if the series is not in the feed.
			$has_series = false;
			foreach ( $events as $s ) {
				if ( $s['uid'] === $ev['uid'] && '' === $s['recurrence_id'] && $s['rrule'] ) {
					$has_series = true;
					break;
				}
			}
			if ( ! $has_series ) {
				$add( $ev, $ev['start'], $ev['end'], true, $ev['uid'] );
			}
			continue;
		}
		if ( ! $ev['rrule'] ) {
			$add( $ev, $ev['start'], $ev['end'], false, $ev['uid'] );
			continue;
		}
		$length = $ev['end']['ts'] - $ev['start']['ts'];
		foreach ( trp_ical_rrule_dates( $ev, $to ) as $date ) {
			$start = trp_ical_on_date( $ev['start'], $date );
			if ( in_array( $start['key'], $ev['exdates'], true ) ) {
				continue;
			}
			if ( isset( $overrides[ $ev['uid'] ][ $start['key'] ] ) ) {
				$o = $overrides[ $ev['uid'] ][ $start['key'] ];
				$add( $o, $o['start'], $o['end'], true, $ev['uid'] );
				continue;
			}
			$end = $start['all_day'] ? trp_ical_shift( $start, '+' . max( 1, (int) round( $length / DAY_IN_SECONDS ) ) . ' days' ) : trp_ical_local( new DateTime( '@' . ( $start['ts'] + $length ) ), $start['tz'] );
			$add( $ev, $start, $end, true, $ev['uid'] );
		}
	}
	usort(
		$out,
		function ( $a, $b ) {
			return $a['start_date'] === $b['start_date'] ? strcmp( $a['start_time'], $b['start_time'] ) : strcmp( $a['start_date'], $b['start_date'] );
		}
	);
	return $out;
}
