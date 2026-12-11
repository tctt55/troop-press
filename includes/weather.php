<?php
/**
 * Weather for the event page (1.17.0).
 *
 *   Upcoming / in progress: the National Weather Service forecast (about 7
 *   days ahead) for each day and camping night, and any active alerts for
 *   the spot (storms, heat, red flag, freeze…). api.weather.gov, no key.
 *   Past events: what the weather was, from Open-Meteo (no key).
 *
 * Where: the event's coordinates, else its saved location's, else the
 * location's map link, else the location's address looked up with the US
 * Census geocoder. Coordinates can be typed ("30.21, -95.42") or be a pasted
 * Google Maps link. Only the coordinates are sent to the weather services.
 *
 * Results are cached (transients), so the page does not wait on them often.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Latitude / longitude from text: "lat, lng", or a map link containing them
 * (Google Maps "!3d…!4d…", "@lat,lng", "q=" / "query=" / "ll=").
 * Google short links (maps.app.goo.gl) are followed once.
 *
 * @param string $text Text or URL.
 * @return float[]|null array( lat, lng )
 */
function trp_weather_parse_coords( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return null;
	}
	$num = '(-?\d{1,3}(?:\.\d+)?)';
	$try = array(
		'/!3d' . $num . '!4d' . $num . '/',               // Google place pin (most exact).
		'/@' . $num . ',\s*' . $num . '/',                // Google map view.
		'/[?&](?:q|query|ll|destination|center)=' . $num . '(?:,|%2C)\s*' . $num . '/i',
		'/^\s*' . $num . '\s*[, ]\s*' . $num . '\s*$/',   // Plain "lat, lng".
	);
	foreach ( $try as $re ) {
		if ( preg_match( $re, $text, $m ) ) {
			$lat = (float) $m[1];
			$lng = (float) $m[2];
			if ( abs( $lat ) <= 90 && abs( $lng ) <= 180 && ( $lat || $lng ) ) {
				return array( $lat, $lng );
			}
		}
	}
	// Short link: read where it goes.
	if ( preg_match( '#^https?://(maps\.app\.goo\.gl|goo\.gl/maps)/#i', $text ) ) {
		$key  = 'trp_wx_link_' . md5( $text );
		$dest = get_transient( $key );
		if ( false === $dest ) {
			$r    = wp_remote_head( $text, array( 'redirection' => 0, 'timeout' => 5 ) );
			$dest = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'location' );
			set_transient( $key, $dest, $dest ? MONTH_IN_SECONDS : DAY_IN_SECONDS );
		}
		if ( $dest && ! preg_match( '#^https?://(maps\.app\.goo\.gl|goo\.gl)/#i', $dest ) ) {
			return trp_weather_parse_coords( $dest );
		}
	}
	return null;
}

/**
 * Look up an address with the US Census geocoder (cached).
 *
 * @param string $address Street address.
 * @return float[]|null
 */
function trp_weather_geocode( $address ) {
	$address = trim( (string) $address );
	if ( '' === $address ) {
		return null;
	}
	$key = 'trp_wx_geo_' . md5( strtolower( $address ) );
	$hit = get_transient( $key );
	if ( false !== $hit ) {
		return is_array( $hit ) ? $hit : null;
	}
	$url  = add_query_arg(
		array(
			'address'   => rawurlencode( $address ),
			'benchmark' => 'Public_AR_Current',
			'format'    => 'json',
		),
		'https://geocoding.geo.census.gov/geocoder/locations/onelineaddress'
	);
	$data = trp_weather_fetch( $url );
	$c    = isset( $data['result']['addressMatches'][0]['coordinates'] ) ? $data['result']['addressMatches'][0]['coordinates'] : null;
	$out  = $c ? array( (float) $c['y'], (float) $c['x'] ) : null;
	set_transient( $key, $out ? $out : 'none', $out ? YEAR_IN_SECONDS : DAY_IN_SECONDS );
	return $out;
}

/**
 * Coordinates for an event (from trp_event_with_location()).
 *
 * @param array $e Event.
 * @return float[]|null
 */
function trp_weather_coords( $e ) {
	foreach ( array( 'coords', 'loc_coords', 'loc_map_url' ) as $k ) {
		$c = ! empty( $e[ $k ] ) ? trp_weather_parse_coords( $e[ $k ] ) : null;
		if ( $c ) {
			return $c;
		}
	}
	return ! empty( $e['loc_address'] ) ? trp_weather_geocode( $e['loc_address'] ) : null;
}

/**
 * GET a JSON URL (no caching here).
 *
 * @param string $url URL.
 * @return array|null
 */
function trp_weather_fetch( $url ) {
	$r = wp_remote_get(
		$url,
		array(
			'timeout' => 6,
			'headers' => array(
				// api.weather.gov asks every client for a User-Agent.
				'User-Agent' => 'TroopPress/' . TRP_VERSION . ' (WordPress plugin; weather for event pages)',
				'Accept'     => 'application/geo+json, application/json',
			),
		)
	);
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return null;
	}
	$data = json_decode( wp_remote_retrieve_body( $r ), true );
	return is_array( $data ) ? $data : null;
}

/**
 * GET a JSON URL with caching; failures are remembered briefly so a slow
 * service does not slow every page view.
 *
 * @param string $url URL.
 * @param int    $ttl Seconds to keep a good answer.
 * @return array|null
 */
function trp_weather_cached( $url, $ttl ) {
	$key = 'trp_wx_' . md5( $url );
	$hit = get_transient( $key );
	if ( false !== $hit ) {
		return is_array( $hit ) ? $hit : null;
	}
	$data = trp_weather_fetch( $url );
	set_transient( $key, $data ? $data : 'fail', $data ? $ttl : 15 * MINUTE_IN_SECONDS );
	return $data;
}

/**
 * Emoji for a forecast ("Chance Showers And Thunderstorms", "Mostly Clear"…).
 *
 * @param string $text  Short forecast.
 * @param bool   $night Night period.
 * @return string
 */
function trp_weather_icon_text( $text, $night = false ) {
	$t = strtolower( (string) $text );
	$map = array(
		'thunder' => '⛈️',
		'snow'    => '❄️',
		'flurr'   => '❄️',
		'sleet'   => '🌨️',
		'freezing' => '🌨️',
		'rain'    => '🌧️',
		'shower'  => '🌧️',
		'drizzle' => '🌦️',
		'fog'     => '🌫️',
		'haze'    => '🌫️',
		'smoke'   => '🌫️',
	);
	foreach ( $map as $word => $icon ) {
		if ( false !== strpos( $t, $word ) ) {
			return $icon;
		}
	}
	if ( preg_match( '/partly|mostly sunny|mostly clear/', $t ) ) {
		return $night ? '☁️' : '⛅';
	}
	if ( false !== strpos( $t, 'cloud' ) || false !== strpos( $t, 'overcast' ) ) {
		return '☁️';
	}
	if ( false !== strpos( $t, 'wind' ) || false !== strpos( $t, 'breez' ) ) {
		return '💨';
	}
	return $night ? '🌙' : '☀️';
}

/**
 * Emoji and words for a WMO weather code (Open-Meteo).
 *
 * @param int $code Code.
 * @return string[] array( icon, words )
 */
function trp_weather_wmo( $code ) {
	$code = (int) $code;
	if ( 0 === $code ) {
		return array( '☀️', __( 'Clear', 'troop_press' ) );
	}
	if ( $code <= 2 ) {
		return array( '⛅', __( 'Partly cloudy', 'troop_press' ) );
	}
	if ( 3 === $code ) {
		return array( '☁️', __( 'Cloudy', 'troop_press' ) );
	}
	if ( $code <= 48 ) {
		return array( '🌫️', __( 'Fog', 'troop_press' ) );
	}
	if ( $code <= 57 ) {
		return array( '🌦️', __( 'Drizzle', 'troop_press' ) );
	}
	if ( $code <= 67 || ( $code >= 80 && $code <= 82 ) ) {
		return array( '🌧️', __( 'Rain', 'troop_press' ) );
	}
	if ( $code <= 77 || 85 === $code || 86 === $code ) {
		return array( '❄️', __( 'Snow', 'troop_press' ) );
	}
	return array( '⛈️', __( 'Thunderstorms', 'troop_press' ) );
}

/**
 * Dates of an event, start to end.
 *
 * @param array $e Event.
 * @return string[] Y-m-d
 */
function trp_weather_dates( $e ) {
	$out = array();
	$end = $e['end_date'] ? $e['end_date'] : $e['start_date'];
	for ( $d = $e['start_date']; $d <= $end; $d = gmdate( 'Y-m-d', strtotime( $d . ' +1 day UTC' ) ) ) {
		$out[] = $d;
	}
	return $out;
}

/**
 * NWS forecast for the event's dates.
 *
 * @param float[] $c Coordinates.
 * @param array   $e Event.
 * @return array|null days => array( date => day ), alerts => list, updated
 */
function trp_weather_forecast( $c, $e ) {
	$ll     = round( $c[0], 4 ) . ',' . round( $c[1], 4 );
	$points = trp_weather_cached( 'https://api.weather.gov/points/' . $ll, MONTH_IN_SECONDS );
	$url    = isset( $points['properties']['forecast'] ) ? $points['properties']['forecast'] : '';
	$fc     = $url ? trp_weather_cached( $url, HOUR_IN_SECONDS ) : null;
	if ( ! isset( $fc['properties']['periods'] ) ) {
		return null;
	}
	$nights = trp_event_nights( $e );
	$days   = array();
	foreach ( trp_weather_dates( $e ) as $d ) {
		$days[ $d ] = array(
			'day'   => null,
			'night' => null,
		);
	}
	foreach ( $fc['properties']['periods'] as $p ) {
		$d = substr( (string) $p['startTime'], 0, 10 );
		if ( ! isset( $days[ $d ] ) ) {
			continue;
		}
		$slot = ! empty( $p['isDaytime'] ) ? 'day' : 'night';
		if ( 'night' === $slot && $nights && ! in_array( $d, $nights, true ) ) {
			continue; // Home by then.
		}
		$days[ $d ][ $slot ] = array(
			'temp' => (int) $p['temperature'],
			'text' => (string) $p['shortForecast'],
			'pop'  => isset( $p['probabilityOfPrecipitation']['value'] ) ? (int) $p['probabilityOfPrecipitation']['value'] : null,
			'wind' => isset( $p['windSpeed'] ) ? (string) $p['windSpeed'] : '',
			'icon' => trp_weather_icon_text( $p['shortForecast'], 'night' === $slot ),
		);
	}
	$alerts = array();
	$al     = trp_weather_cached( 'https://api.weather.gov/alerts/active?point=' . $ll, 30 * MINUTE_IN_SECONDS );
	foreach ( isset( $al['features'] ) ? (array) $al['features'] : array() as $f ) {
		$p = isset( $f['properties'] ) ? $f['properties'] : array();
		if ( ! empty( $p['event'] ) ) {
			$alerts[] = array(
				'event'    => (string) $p['event'],
				'headline' => isset( $p['headline'] ) ? (string) $p['headline'] : '',
				'severity' => isset( $p['severity'] ) ? strtolower( (string) $p['severity'] ) : '',
			);
		}
	}
	return array(
		'days'    => $days,
		'alerts'  => $alerts,
		'updated' => isset( $fc['properties']['updateTime'] ) ? (string) $fc['properties']['updateTime'] : ( isset( $fc['properties']['updated'] ) ? (string) $fc['properties']['updated'] : '' ),
	);
}

/**
 * What the weather was during a past event (Open-Meteo): each day's high,
 * rain and conditions, and each camping night's low (6 pm to 8 am).
 *
 * @param float[] $c Coordinates.
 * @param array   $e Event.
 * @return array|null date => array( high, low (that night, or null), rain, icon, text )
 */
function trp_weather_history( $c, $e ) {
	$dates = trp_weather_dates( $e );
	$last  = end( $dates );
	$after = gmdate( 'Y-m-d', strtotime( $last . ' +1 day UTC' ) ); // Morning after the last night.
	$today = current_time( 'Y-m-d' );
	// The forecast service keeps the last ~3 months; older dates are in the archive.
	$recent = $dates[0] >= gmdate( 'Y-m-d', strtotime( $today . ' -80 days UTC' ) );
	$args   = array(
		'latitude'           => round( $c[0], 4 ),
		'longitude'          => round( $c[1], 4 ),
		'start_date'         => $dates[0],
		'end_date'           => min( $after, $today ),
		'daily'              => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum',
		'hourly'             => 'temperature_2m',
		'temperature_unit'   => 'fahrenheit',
		'precipitation_unit' => 'inch',
		'timezone'           => 'auto',
	);
	$url  = add_query_arg( $args, $recent ? 'https://api.open-meteo.com/v1/forecast' : 'https://archive-api.open-meteo.com/v1/archive' );
	$data = trp_weather_cached( $url, $last < gmdate( 'Y-m-d', strtotime( $today . ' -7 days UTC' ) ) ? MONTH_IN_SECONDS : 6 * HOUR_IN_SECONDS );
	if ( empty( $data['daily']['time'] ) ) {
		return null;
	}
	$hourly = array();
	if ( ! empty( $data['hourly']['time'] ) ) {
		foreach ( $data['hourly']['time'] as $i => $t ) {
			if ( null !== $data['hourly']['temperature_2m'][ $i ] ) {
				$hourly[ $t ] = (float) $data['hourly']['temperature_2m'][ $i ];
			}
		}
	}
	$nights = trp_event_nights( $e );
	$out    = array();
	foreach ( $data['daily']['time'] as $i => $d ) {
		if ( ! in_array( $d, $dates, true ) || null === $data['daily']['temperature_2m_max'][ $i ] ) {
			continue;
		}
		$low = null;
		if ( in_array( $d, $nights, true ) ) {
			$from = $d . 'T18:00';
			$to   = gmdate( 'Y-m-d', strtotime( $d . ' +1 day UTC' ) ) . 'T08:00';
			foreach ( $hourly as $t => $temp ) {
				if ( $t >= $from && $t <= $to && ( null === $low || $temp < $low ) ) {
					$low = $temp;
				}
			}
		}
		$w         = trp_weather_wmo( $data['daily']['weather_code'][ $i ] );
		$out[ $d ] = array(
			'high' => (int) round( $data['daily']['temperature_2m_max'][ $i ] ),
			'low'  => null === $low ? null : (int) round( $low ),
			'rain' => (float) $data['daily']['precipitation_sum'][ $i ],
			'icon' => $w[0],
			'text' => $w[1],
		);
	}
	return $out ? $out : null;
}

/**
 * The Weather section for the event page ('' when there is nothing to show).
 *
 * @param array $e Event from trp_event_with_location().
 * @return string HTML.
 */
function trp_weather_section( $e ) {
	$c = trp_weather_coords( $e );
	if ( ! $c ) {
		return '';
	}
	$today = current_time( 'Y-m-d' );
	$end   = $e['end_date'] ? $e['end_date'] : $e['start_date'];

	// Past: what it was.
	if ( $end < $today ) {
		$hist = trp_weather_history( $c, $e );
		if ( ! $hist ) {
			return '';
		}
		$h = '<section class="trp-event-weather is-past" aria-label="' . esc_attr__( 'Weather during the event', 'troop_press' ) . '"><div class="trp-wx-days">';
		foreach ( $hist as $d => $w ) {
			$h .= trp_weather_card(
				$d,
				$w['icon'],
				$w['text'],
				$w['high'],
				$w['low'],
				/* translators: %s: inches */
				$w['rain'] >= 0.01 ? sprintf( __( 'Rain %s in', 'troop_press' ), number_format_i18n( $w['rain'], 2 ) ) : ''
			);
		}
		return $h . '</div><p class="trp-wx-src">' . esc_html__( 'Weather during the event · Open-Meteo', 'troop_press' ) . '</p></section>';
	}

	// Upcoming or now: the forecast, once it reaches the event.
	$first = gmdate( 'Y-m-d', strtotime( $e['start_date'] . ' -6 days UTC' ) );
	if ( $today < $first ) {
		return '<section class="trp-event-weather"><p class="trp-wx-later">'
			/* translators: %s: date */
			. esc_html( sprintf( __( 'The weather forecast will show here from about %s.', 'troop_press' ), date_i18n( 'l, M j', strtotime( $first ) ) ) )
			. '</p></section>';
	}
	$fc = trp_weather_forecast( $c, $e );
	if ( ! $fc || ! array_filter( $fc['days'], function ( $x ) { return $x['day'] || $x['night']; } ) ) {
		return '';
	}
	$h = '<section class="trp-event-weather" aria-label="' . esc_attr__( 'Weather forecast', 'troop_press' ) . '">';
	foreach ( $fc['alerts'] as $a ) {
		$h .= '<p class="trp-wx-alert is-' . esc_attr( $a['severity'] ) . '"><strong>' . esc_html( $a['event'] ) . '</strong>' . ( $a['headline'] ? ' ' . esc_html( $a['headline'] ) : '' ) . '</p>';
	}
	$h .= '<div class="trp-wx-days">';
	foreach ( $fc['days'] as $d => $w ) {
		$main = $w['day'] ? $w['day'] : $w['night'];
		if ( ! $main ) {
			$h .= trp_weather_card( $d, '', __( 'Not in the forecast yet', 'troop_press' ), null, null, '' );
			continue;
		}
		$pop = max( (int) ( $w['day'] ? $w['day']['pop'] : 0 ), (int) ( $w['night'] ? $w['night']['pop'] : 0 ) );
		$h  .= trp_weather_card(
			$d,
			$main['icon'],
			$main['text'],
			$w['day'] ? $w['day']['temp'] : null,
			$w['night'] ? $w['night']['temp'] : null,
			/* translators: %d: percent */
			$pop ? sprintf( __( 'Rain %d%%', 'troop_press' ), $pop ) : ''
		);
	}
	$h .= '</div><p class="trp-wx-src">' . esc_html__( 'National Weather Service', 'troop_press' );
	if ( $fc['updated'] ) {
		/* translators: %s: time */
		$h .= ' · ' . esc_html( sprintf( __( 'updated %s', 'troop_press' ), wp_date( 'D g:i a', strtotime( $fc['updated'] ) ) ) );
	}
	return $h . '</p></section>';
}

/**
 * One day's card. Every card has the same slots in the same places (an
 * empty slot keeps its space), so the temperatures and rain line up across
 * the row however long each day's description is.
 *
 * @param string   $d    Y-m-d.
 * @param string   $icon Emoji.
 * @param string   $text Description.
 * @param int|null $high High.
 * @param int|null $low  Night low (camping nights).
 * @param string   $rain Rain line.
 * @return string HTML.
 */
function trp_weather_card( $d, $icon, $text, $high, $low, $rain ) {
	$slot = function ( $class, $html ) {
		return '<span class="' . $class . '">' . ( '' === $html ? '&nbsp;' : $html ) . '</span>';
	};
	return '<div class="trp-wx-day">'
		. '<span class="trp-wx-date"><strong>' . esc_html( date_i18n( 'D', strtotime( $d ) ) ) . '</strong> ' . esc_html( date_i18n( 'M j', strtotime( $d ) ) ) . '</span>'
		. '<span class="trp-wx-icon" aria-hidden="true">' . ( '' === $icon ? '&nbsp;' : $icon ) . '</span>'
		. '<span class="trp-wx-text" title="' . esc_attr( $text ) . '">' . esc_html( $text ) . '</span>'
		/* translators: %d: degrees F */
		. $slot( 'trp-wx-high', null === $high ? '' : esc_html( sprintf( __( 'High %d°', 'troop_press' ), $high ) ) )
		/* translators: %d: degrees F */
		. $slot( 'trp-wx-low', null === $low ? '' : esc_html( sprintf( __( 'Night low %d°', 'troop_press' ), $low ) ) )
		. $slot( 'trp-wx-rain', esc_html( $rain ) )
		. '</div>';
}