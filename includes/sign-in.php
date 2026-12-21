<?php
/**
 * Getting members to TroopPress.
 *
 *   - Signing in: someone with TroopPress access (from a position) who is
 *     not a WordPress admin lands on the first TroopPress page they can see,
 *     not the WordPress Dashboard. A link they were following still wins.
 *   - [trp_sign_in]: "Sign in" for visitors, "Go to TroopPress" (and
 *     "Sign out") once signed in.
 *   - A menu item (Appearance > Menus, Custom Link) with the URL #trp-sign-in
 *     becomes the same link.
 *   - WooCommerce: TroopPress users may open wp-admin, keep the toolbar, and
 *     signing in on My Account takes them to TroopPress too.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where "Go to TroopPress" leads: the Dashboard address with ?trp_start=1,
 * which moves on to the first TroopPress page the person can see
 * (trp_sign_in_start()).
 *
 * @return string
 */
function trp_start_url() {
	return admin_url( 'index.php?trp_start=1' );
}

/**
 * Does this user see anything in TroopPress?
 *
 * @param WP_User|int $user User.
 * @return bool
 */
function trp_user_has_troop_press( $user ) {
	$id = $user instanceof WP_User ? $user->ID : (int) $user;
	return $id && ( user_can( $id, trp_admin_capability() ) || user_can( $id, 'trp_access' ) );
}

/**
 * After signing in: members go to TroopPress instead of the Dashboard.
 * Only when no particular page was asked for (none, or just /wp-admin/).
 *
 * @param string           $redirect_to Where WordPress will go.
 * @param string           $requested   What the sign-in link asked for.
 * @param WP_User|WP_Error $user        Who signed in.
 * @return string
 */
function trp_sign_in_redirect( $redirect_to, $requested, $user ) {
	if ( ! $user instanceof WP_User || user_can( $user, trp_admin_capability() ) || ! user_can( $user, 'trp_access' ) ) {
		return $redirect_to;
	}
	if ( '' !== (string) $requested ) {
		$want = wp_parse_url( $requested );
		$home = wp_parse_url( admin_url() );
		$path = isset( $want['path'] ) ? untrailingslashit( $want['path'] ) : '';
		$dash = array( untrailingslashit( $home['path'] ), untrailingslashit( $home['path'] ) . '/index.php' );
		if ( ! in_array( $path, $dash, true ) || ! empty( $want['query'] ) ) {
			return $redirect_to; // They were going somewhere in particular.
		}
	}
	return trp_start_url();
}
add_filter( 'login_redirect', 'trp_sign_in_redirect', 20, 3 );

/**
 * Dashboard with ?trp_start=1: on to the first TroopPress page in the menu
 * the person can open (the menu is built by now). With none, the Dashboard.
 */
function trp_sign_in_start() {
	if ( empty( $_GET['trp_start'] ) || ! function_exists( 'trp_admin_entities' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	global $submenu;
	$parent = 'trp-' . key( trp_admin_entities() );
	foreach ( isset( $submenu[ $parent ] ) ? (array) $submenu[ $parent ] : array() as $item ) {
		if ( ! empty( $item[2] ) && current_user_can( $item[1] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . rawurlencode( $item[2] ) ) );
			exit;
		}
	}
}
add_action( 'load-index.php', 'trp_sign_in_start' );

/**
 * The link's address and text for the current visitor.
 *
 * @param array $words in, go, out (link texts).
 * @return array[] Links: url, text, class.
 */
function trp_sign_in_links( $words = array() ) {
	$words = wp_parse_args(
		$words,
		array(
			'in'  => __( 'Sign in', 'troop_press' ),
			'go'  => __( 'Go to TroopPress', 'troop_press' ),
			'out' => __( 'Sign out', 'troop_press' ),
		)
	);
	if ( ! is_user_logged_in() ) {
		return array(
			array(
				'url'   => wp_login_url(),
				'text'  => $words['in'],
				'class' => 'trp-sign-in',
			),
		);
	}
	$links = array();
	if ( trp_user_has_troop_press( get_current_user_id() ) ) {
		$links[] = array(
			'url'   => trp_start_url(),
			'text'  => $words['go'],
			'class' => 'trp-go',
		);
	}
	if ( '' !== $words['out'] ) {
		$links[] = array(
			'url'   => wp_logout_url( home_url( '/' ) ),
			'text'  => $words['out'],
			'class' => 'trp-sign-out',
		);
	}
	return $links;
}

/**
 * [trp_sign_in label="Sign in" go="Go to TroopPress" out="Sign out"]
 * (out="" leaves out the Sign out link).
 *
 * @param array $atts Attributes.
 * @return string
 */
function trp_sign_in_shortcode( $atts ) {
	$atts  = shortcode_atts(
		array(
			'label' => __( 'Sign in', 'troop_press' ),
			'go'    => __( 'Go to TroopPress', 'troop_press' ),
			'out'   => __( 'Sign out', 'troop_press' ),
		),
		$atts,
		'trp_sign_in'
	);
	$parts = array();
	foreach ( trp_sign_in_links(
		array(
			'in'  => $atts['label'],
			'go'  => $atts['go'],
			'out' => $atts['out'],
		)
	) as $l ) {
		$parts[] = '<a class="' . esc_attr( $l['class'] ) . '" href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['text'] ) . '</a>';
	}
	return '<span class="trp-sign-in-links">' . implode( ' · ', $parts ) . '</span>';
}
add_shortcode( 'trp_sign_in', 'trp_sign_in_shortcode' );

/**
 * Menu items whose URL is #trp-sign-in: Sign in, or Go to TroopPress once
 * signed in (members who see nothing in TroopPress get Sign out).
 * The item's own label is used for "Sign in".
 *
 * @param WP_Post[] $items Menu items.
 * @return WP_Post[]
 */
function trp_sign_in_menu_items( $items ) {
	foreach ( $items as $item ) {
		if ( ! isset( $item->url ) || '#trp-sign-in' !== trim( $item->url ) ) {
			continue;
		}
		$links = trp_sign_in_links( array( 'in' => $item->title ? $item->title : __( 'Sign in', 'troop_press' ) ) );
		$item->url   = $links[0]['url'];
		$item->title = $links[0]['text'];
	}
	return $items;
}
add_filter( 'wp_nav_menu_objects', 'trp_sign_in_menu_items' );

/* ----- WooCommerce -----
 * WooCommerce keeps everyone out of wp-admin who can't edit posts or run the
 * shop (it sends them to My Account), hides their toolbar, and its My Account
 * sign-in form skips login_redirect. TroopPress members need all three.
 */

/**
 * Let TroopPress users into wp-admin.
 *
 * @param bool $prevent Keep them out.
 * @return bool
 */
function trp_wc_admin_access( $prevent ) {
	return $prevent && ! trp_user_has_troop_press( get_current_user_id() );
}
add_filter( 'woocommerce_prevent_admin_access', 'trp_wc_admin_access', 20 );

/**
 * Keep the toolbar (its TroopPress menu) for TroopPress users.
 *
 * @param bool $disable Hide it.
 * @return bool
 */
function trp_wc_admin_bar( $disable ) {
	return $disable && ! trp_user_has_troop_press( get_current_user_id() );
}
add_filter( 'woocommerce_disable_admin_bar', 'trp_wc_admin_bar', 20 );

/**
 * Signing in on My Account: TroopPress users go to TroopPress, the same as
 * the WordPress sign-in page (trp_sign_in_redirect). A page they were sent
 * from (other than My Account) still wins.
 *
 * @param string  $redirect Where WooCommerce will go.
 * @param WP_User $user     Who signed in.
 * @return string
 */
function trp_wc_login_redirect( $redirect, $user ) {
	if ( ! $user instanceof WP_User || user_can( $user, trp_admin_capability() ) || ! user_can( $user, 'trp_access' ) ) {
		return $redirect;
	}
	$account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
	$same    = function ( $a, $b ) {
		$pa = wp_parse_url( (string) $a );
		$pb = wp_parse_url( (string) $b );
		return isset( $pa['path'], $pb['path'] ) && untrailingslashit( $pa['path'] ) === untrailingslashit( $pb['path'] );
	};
	if ( '' === (string) $redirect || ( $account && $same( $redirect, $account ) ) || $same( $redirect, admin_url() ) ) {
		return trp_start_url();
	}
	return $redirect;
}
add_filter( 'woocommerce_login_redirect', 'trp_wc_login_redirect', 20, 2 );
