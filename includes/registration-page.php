<?php
/**
 * The registration product's page (0.4.35): the event's name and dates in
 * place of the product title, and only the form, full width on a white card.
 * The product image, price, short description, breadcrumbs, categories, tabs
 * and related products are left out. Block themes (the single-product
 * template's blocks) and classic themes (WooCommerce's hooks) both work.
 * Other products are not touched.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is this request the registration product's page?
 *
 * @return bool
 */
function trp_reg_is_product_page() {
	static $is = null;
	if ( null === $is ) {
		$pid = function_exists( 'is_product' ) && is_product() ? trp_reg_product_id() : 0;
		$is  = $pid && (int) get_queried_object_id() === $pid;
	}
	return $is;
}

/**
 * The event the page is for, or null.
 *
 * @return array|null
 */
function trp_reg_page_event() {
	$id = isset( $_GET['trp_event'] ) ? absint( wp_unslash( $_GET['trp_event'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
	return $id ? trp_event_get( $id ) : null;
}

/**
 * The page's heading: the event, its dates, and a link back to its page.
 *
 * @return string HTML.
 */
function trp_reg_page_header() {
	$e = trp_reg_page_event();
	$h = '<header class="trp-reg-head">';
	if ( ! $e ) {
		return $h . '<h1 class="trp-reg-title">' . esc_html__( 'Event registration', 'troop_press' ) . '</h1></header>';
	}
	$h .= '<p class="trp-reg-kicker">' . esc_html__( 'Registration', 'troop_press' ) . '</p>';
	$h .= '<h1 class="trp-reg-title">' . esc_html( $e['title'] ) . '</h1>';
	$when = trp_event_date_range( $e['start_date'], $e['end_date'] );
	if ( function_exists( 'trp_campouts_nights_label' ) ) {
		$when .= ' · ' . trp_campouts_nights_label( $e );
	}
	$h   .= '<p class="trp-reg-when">' . esc_html( $when ) . '</p>';
	$back = function_exists( 'trp_campouts_event_page_url' ) ? trp_campouts_event_page_url( (int) $e['id'] ) : '';
	if ( $back ) {
		$h .= '<p class="trp-reg-back"><a href="' . esc_url( $back ) . '">' . esc_html__( 'Event details', 'troop_press' ) . '</a></p>';
	}
	return $h . '</header>';
}

/**
 * Block themes: drop the product blocks, put the event in place of the title.
 *
 * @param string $html  Rendered block.
 * @param array  $block Block.
 * @return string
 */
function trp_reg_page_render_block( $html, $block ) {
	if ( ! trp_reg_is_product_page() ) {
		return $html;
	}
	$drop = array(
		'woocommerce/breadcrumbs',
		'woocommerce/product-image-gallery',
		'woocommerce/product-image',
		'woocommerce/product-rating',
		'woocommerce/product-price',
		'woocommerce/product-meta',
		'woocommerce/product-sku',
		'woocommerce/product-details',
		'woocommerce/product-reviews',
		'woocommerce/related-products',
		'core/post-excerpt',
		'core/post-terms',
	);
	$name = (string) ( $block['blockName'] ?? '' );
	if ( in_array( $name, $drop, true ) ) {
		return '';
	}
	if ( 'core/query' === $name && 'woocommerce/related-products' === ( $block['attrs']['namespace'] ?? '' ) ) {
		return '';
	}
	if ( 'woocommerce/product-collection' === $name && false !== strpos( (string) ( $block['attrs']['collection'] ?? '' ), 'related' ) ) {
		return '';
	}
	if ( 'core/post-title' === $name ) {
		static $done = false; // Only the page's own title (not, say, a title in the footer).
		if ( ! $done ) {
			$done = true;
			return trp_reg_page_header();
		}
	}
	return $html;
}
add_filter( 'render_block', 'trp_reg_page_render_block', 10, 2 );

/** Classic themes: the same through WooCommerce's single-product hooks. */
function trp_reg_page_classic() {
	if ( ! trp_reg_is_product_page() || wp_is_block_theme() ) {
		return; // Block themes: trp_reg_page_render_block().
	}
	remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );
	remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10 );
	remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_title', 5 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_rating', 10 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 10 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15 );
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
	add_action(
		'woocommerce_single_product_summary',
		function () {
			echo trp_reg_page_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
		},
		5
	);
}
add_action( 'template_redirect', 'trp_reg_page_classic' );

/**
 * Browser tab: the event, not the product.
 *
 * @param array $parts Title parts.
 * @return array
 */
function trp_reg_page_doc_title( $parts ) {
	if ( trp_reg_is_product_page() ) {
		$e              = trp_reg_page_event();
		$parts['title'] = $e
			/* translators: %s: event title */
			? sprintf( __( 'Register: %s', 'troop_press' ), $e['title'] )
			: __( 'Event registration', 'troop_press' );
	}
	return $parts;
}
add_filter( 'document_title_parts', 'trp_reg_page_doc_title' );

/**
 * @param string[] $classes Body classes.
 * @return string[]
 */
function trp_reg_page_body_class( $classes ) {
	if ( trp_reg_is_product_page() ) {
		$classes[] = 'trp-reg-page';
	}
	return $classes;
}
add_filter( 'body_class', 'trp_reg_page_body_class' );

function trp_reg_page_assets() {
	if ( ! trp_reg_is_product_page() ) {
		return;
	}
	$file = TRP_PATH . 'assets/registration.css';
	wp_enqueue_style( 'trp-registration', TRP_URL . 'assets/registration.css', array(), TRP_VERSION . '.' . (int) @filemtime( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
}
add_action( 'wp_enqueue_scripts', 'trp_reg_page_assets', 20 );
