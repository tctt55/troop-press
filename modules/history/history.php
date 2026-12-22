<?php
/**
 * [trp_history]: the troop history page (includes/history.php). Every item
 * the visitor may see, newest first, grouped by year, with a search box and
 * type / decade filters. ?person=ID shows one person's items (the Eagles'
 * Nest links here). Never cached: who is looking decides what they see.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_history_register_assets() {
	wp_register_style( 'trp-history', TRP_URL . 'modules/history/assets/history.css', array(), TRP_VERSION );
	wp_register_script( 'trp-history', TRP_URL . 'modules/history/assets/history.js', array(), TRP_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'trp_history_register_assets' );

/** On the history page: styles in the head, no caching, and remember where it is. */
function trp_history_page_setup() {
	$post = get_post();
	if ( ! is_singular() || ! $post || ! has_shortcode( (string) $post->post_content, 'trp_history' ) ) {
		return;
	}
	nocache_headers();
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	if ( (int) get_option( 'trp_history_page', 0 ) !== (int) $post->ID ) {
		update_option( 'trp_history_page', (int) $post->ID, false ); // Where the Eagles' Nest and profiles link.
	}
	wp_enqueue_style( 'trp-history' );
}
add_action( 'template_redirect', 'trp_history_page_setup', 1 );

/**
 * Items the visitor may see, newest first (date unknown last).
 *
 * @return array[] From trp_history_item().
 */
function trp_history_visible_items() {
	$restricted = trp_history_can_view_restricted();
	$posts      = get_posts(
		array(
			'post_type'      => 'trp_history',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'DESC',
		)
	);
	$items = array();
	foreach ( $posts as $p ) {
		$it = trp_history_item( $p );
		if ( $it && ( $restricted || ! $it['restricted'] ) ) {
			$items[] = $it;
		}
	}
	usort(
		$items,
		function ( $a, $b ) {
			if ( $a['date'] !== $b['date'] ) {
				if ( '' === $a['date'] || '' === $b['date'] ) {
					return '' === $a['date'] ? 1 : -1;
				}
				return strcmp( $b['date'], $a['date'] );
			}
			return $b['id'] - $a['id'];
		}
	);
	return $items;
}

/**
 * [trp_history]
 *
 * @return string
 */
function trp_history_shortcode() {
	wp_enqueue_style( 'trp-history' );
	if ( ! trp_history_can_view() ) {
		$here = ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
		return '<div class="trp-hist trp-hist-gate"><h2>' . esc_html__( 'Troop history', 'troop_press' ) . '</h2><p>' . esc_html__( 'Sign in to see the troop\'s history: articles, photos and more.', 'troop_press' ) . '</p><p><a class="trp-hist-btn" href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'Sign in', 'troop_press' ) . '</a></p></div>';
	}
	wp_enqueue_script( 'trp-history' );
	$items = trp_history_visible_items();
	if ( ! $items ) {
		return '<div class="trp-hist"><p class="trp-hist-empty">' . esc_html__( 'No history items yet.', 'troop_press' ) . '</p></div>';
	}
	$person = isset( $_GET['person'] ) ? absint( $_GET['person'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$by     = array();
	$types  = array();
	$decs   = array();
	$pname  = '';
	foreach ( $items as $it ) {
		$year            = $it['date'] ? (int) substr( $it['date'], 0, 4 ) : 0;
		$by[ $year ][]   = $it;
		if ( $year ) {
			$decs[ (int) floor( $year / 10 ) * 10 ] = true;
		}
		foreach ( wp_get_object_terms( $it['id'], 'trp_history_type' ) as $t ) {
			$types[ $t->slug ] = $t->name;
		}
		foreach ( $it['people'] as $p ) {
			if ( (int) $p['id'] === $person ) {
				$pname = trp_history_person_name( $p );
			}
		}
	}
	asort( $types );
	krsort( $decs );
	$total = count( $items );
	ob_start();
	?>
	<div class="trp-hist" data-person="<?php echo esc_attr( $pname ? $person : '' ); ?>">
		<div class="trp-hist-tools" role="search">
			<label class="screen-reader-text" for="trp-hist-q"><?php esc_html_e( 'Search the troop history', 'troop_press' ); ?></label>
			<input type="search" id="trp-hist-q" class="trp-hist-q" placeholder="<?php esc_attr_e( 'Search names, words, years…', 'troop_press' ); ?>" autocomplete="off">
			<label class="screen-reader-text" for="trp-hist-type"><?php esc_html_e( 'Type', 'troop_press' ); ?></label>
			<select id="trp-hist-type" class="trp-hist-type">
				<option value=""><?php esc_html_e( 'All types', 'troop_press' ); ?></option>
				<?php foreach ( $types as $slug => $label ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="trp-hist-dec"><?php esc_html_e( 'Decade', 'troop_press' ); ?></label>
			<select id="trp-hist-dec" class="trp-hist-dec">
				<option value=""><?php esc_html_e( 'All years', 'troop_press' ); ?></option>
				<?php foreach ( array_keys( $decs ) as $dec ) : ?>
					<option value="<?php echo (int) $dec; ?>"><?php echo esc_html( $dec . 's' ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="trp-hist-found" aria-live="polite"><?php echo esc_html( sprintf( /* translators: %s: number */ _n( '%s item', '%s items', $total, 'troop_press' ), number_format_i18n( $total ) ) ); ?></span>
		</div>
		<?php if ( $pname ) : ?>
			<p class="trp-hist-who">
				<?php /* translators: %s: name */ echo esc_html( sprintf( __( 'Showing items about %s.', 'troop_press' ), $pname ) ); ?>
				<a href="<?php echo esc_url( remove_query_arg( 'person' ) ); ?>" class="trp-hist-all"><?php esc_html_e( 'Show everything', 'troop_press' ); ?></a>
			</p>
		<?php endif; ?>
		<p class="trp-hist-none" hidden><?php esc_html_e( 'Nothing matches.', 'troop_press' ); ?></p>
		<?php foreach ( $by as $year => $list ) : ?>
			<section class="trp-hist-year" data-decade="<?php echo esc_attr( $year ? (int) floor( $year / 10 ) * 10 : '' ); ?>">
				<h3><?php echo esc_html( $year ? $year : __( 'Date unknown', 'troop_press' ) ); ?></h3>
				<div class="trp-hist-items">
					<?php
					foreach ( $list as $it ) {
						echo trp_history_card( $it ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
					}
					?>
				</div>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'trp_history', 'trp_history_shortcode' );

/**
 * One item.
 *
 * @param array $it From trp_history_item().
 * @return string
 */
function trp_history_card( $it ) {
	$images = array();
	$others = array();
	foreach ( $it['files'] as $fid ) {
		if ( wp_attachment_is_image( $fid ) ) {
			$images[] = $fid;
		} elseif ( get_post( $fid ) ) {
			$others[] = $fid;
		}
	}
	$people = array();
	$names  = array();
	foreach ( $it['people'] as $p ) {
		$n        = trp_history_person_name( $p );
		$names[]  = $n;
		$people[] = '<a href="' . esc_url( add_query_arg( 'person', (int) $p['id'] ) ) . '" class="trp-hist-person" data-person="' . (int) $p['id'] . '">' . esc_html( $n ) . '</a>';
	}
	$slugs = array();
	foreach ( wp_get_object_terms( $it['id'], 'trp_history_type' ) as $t ) {
		$slugs[] = $t->slug;
	}
	$label = trp_history_date_label( $it['date'], $it['precision'] );
	$text  = trim( wp_strip_all_tags( $it['content'] ) );
	$find  = strtolower( remove_accents( implode( ' ', array_merge( array( $it['title'], $label, $it['source'], mb_substr( $text, 0, 4000 ) ), $names, $it['types'], $it['tags'] ) ) ) );
	$group = 'trp-h-' . (int) $it['id'];
	$cap   = $it['title'] . ' · ' . $label;

	$h  = '<article class="trp-hist-item" data-find="' . esc_attr( $find ) . '" data-type="' . esc_attr( implode( ' ', $slugs ) ) . '" data-people="' . esc_attr( implode( ' ', wp_list_pluck( $it['people'], 'id' ) ) ) . '">';
	if ( $images ) {
		$h .= '<a class="trp-hist-zoom trp-hist-cover" href="' . esc_url( (string) wp_get_attachment_image_url( $images[0], 'large' ) ) . '" data-group="' . esc_attr( $group ) . '" data-caption="' . esc_attr( $cap ) . '"><img src="' . esc_url( (string) wp_get_attachment_image_url( $images[0], 'medium' ) ) . '" alt="' . esc_attr( $it['title'] ) . '" loading="lazy">' . ( count( $images ) > 1 ? '<span class="trp-hist-more">+' . ( count( $images ) - 1 ) . '</span>' : '' ) . '</a>';
	}
	$h .= '<div class="trp-hist-body">';
	$h .= '<h4>' . esc_html( $it['title'] ) . ( $it['restricted'] ? ' <span class="trp-hist-badge">' . esc_html__( 'Leaders only', 'troop_press' ) . '</span>' : '' ) . '</h4>';
	$h .= '<p class="trp-hist-meta">' . esc_html( implode( ' · ', array_filter( array( $label, implode( ', ', $it['types'] ), $it['source'] ) ) ) ) . '</p>';
	if ( $people ) {
		$h .= '<p class="trp-hist-people">' . implode( ', ', $people ) . '</p>';
	}
	if ( $it['tags'] ) {
		$h .= '<p class="trp-hist-tags">' . esc_html( implode( ' · ', $it['tags'] ) ) . '</p>';
	}
	if ( '' !== $text || count( $images ) > 1 || $others ) {
		$h .= '<details><summary>' . esc_html( '' !== $text ? __( 'Read more', 'troop_press' ) : __( 'Files', 'troop_press' ) ) . '</summary>';
		if ( '' !== $text ) {
			$h .= '<div class="trp-hist-text">' . wpautop( wp_kses_post( $it['content'] ) ) . '</div>';
		}
		if ( count( $images ) > 1 ) {
			$h .= '<div class="trp-hist-gallery">';
			foreach ( array_slice( $images, 1 ) as $fid ) {
				$h .= '<a class="trp-hist-zoom" href="' . esc_url( (string) wp_get_attachment_image_url( $fid, 'large' ) ) . '" data-group="' . esc_attr( $group ) . '" data-caption="' . esc_attr( $cap ) . '"><img src="' . esc_url( (string) wp_get_attachment_image_url( $fid, 'thumbnail' ) ) . '" alt="" loading="lazy"></a>';
			}
			$h .= '</div>';
		}
		foreach ( $others as $fid ) {
			$h .= '<p class="trp-hist-file"><a href="' . esc_url( (string) wp_get_attachment_url( $fid ) ) . '" target="_blank" rel="noopener">' . esc_html( basename( (string) get_attached_file( $fid ) ) ) . '</a></p>';
		}
		$h .= '</details>';
	}
	return $h . '</div></article>';
}
