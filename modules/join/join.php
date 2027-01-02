<?php
/**
 * [trp_join]: the Join page for families thinking about joining.
 * Wording: TroopPress > Join Page (admin/join.php). Dates: TroopPress Events.
 * The plan is worked out on the server (includes/join.php) and shown by
 * assets/join.js.
 *
 * Put it on a page using a full-width template (Twenty Twenty: "Full Width
 * Template"), so the coloured sections reach the edges.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_join_register_assets() {
	wp_register_style( 'trp-join-fonts', 'https://fonts.googleapis.com/css2?family=Bitter:wght@600;800&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	wp_register_style( 'trp-join', TRP_URL . 'modules/join/assets/join.css', array( 'trp-join-fonts' ), TRP_VERSION );
	wp_register_script( 'trp-join', TRP_URL . 'modules/join/assets/join.js', array(), TRP_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'trp_join_register_assets' );

/** Load the styles in the head on pages that use the shortcode (no flash of unstyled page). */
function trp_join_enqueue_early() {
	$post = get_post();
	if ( is_singular() && $post && has_shortcode( $post->post_content, 'trp_join' ) ) {
		wp_enqueue_style( 'trp-join' );
	}
}
add_action( 'wp_enqueue_scripts', 'trp_join_enqueue_early', 20 );

/**
 * Body classes on a page with [trp_join]: trp-join-page, and trp-join-notitle
 * when the theme's title band is hidden (join.css).
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function trp_join_body_class( $classes ) {
	$post = get_post();
	if ( is_singular() && $post && has_shortcode( $post->post_content, 'trp_join' ) ) {
		$classes[] = 'trp-join-page';
		if ( ! empty( trp_join_settings()['hide_title'] ) ) {
			$classes[] = 'trp-join-notitle';
		}
	}
	return $classes;
}
add_filter( 'body_class', 'trp_join_body_class' );

/**
 * A video link as an embed (YouTube, Vimeo, …), cached with the page.
 *
 * @param string $url Link.
 * @return string HTML, '' if it cannot be embedded.
 */
function trp_join_video( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	global $wp_embed;
	$html = $wp_embed instanceof WP_Embed ? $wp_embed->shortcode( array(), $url ) : wp_oembed_get( $url );
	// WP_Embed gives back a plain link when it cannot embed.
	return $html && false !== strpos( $html, '<iframe' ) ? $html : '';
}

/**
 * Text with line breaks: a new line becomes <br>, and so does a typed \n
 * (the way to break a line inside a "one per line" box, e.g. an answer).
 *
 * @param string $text Text ({unit} already filled in, or not).
 * @return string HTML (escaped).
 */
function trp_join_br( $text ) {
	$text = str_replace( array( "\r\n", '\n' ), "\n", trim( trp_join_text( $text ) ) );
	return str_replace( "\n", '<br>', esc_html( $text ) );
}

/**
 * A text box as paragraphs: a blank line starts a new paragraph, a single
 * new line is a line break.
 *
 * @param string $text  Text.
 * @param string $class Class for each <p>.
 * @return string HTML (escaped).
 */
function trp_join_paras( $text, $class ) {
	$out = '';
	foreach ( preg_split( '/\n[ \t]*\n/', str_replace( array( "\r\n", '\n' ), "\n", trim( (string) $text ) ) ) as $para ) {
		if ( '' !== trim( $para ) ) {
			$out .= '<p class="' . esc_attr( $class ) . '">' . trp_join_br( $para ) . '</p>';
		}
	}
	return $out;
}

/**
 * A Scouting or troop section: text and questions side by side (like a
 * path's), then a filmstrip of photos.
 *
 * @param string $id     Section id.
 * @param array  $s      Join settings.
 * @param string $prefix scouting or troop.
 * @param string $extra  HTML after the photos (already escaped).
 * @return string
 */
function trp_join_about_section( $id, $s, $prefix, $extra = '' ) {
	$t      = 'trp_join_text';
	$faqs   = trp_join_pairs( $s[ $prefix . '_faqs' ] );
	$photos = trp_join_photo_ids( $s[ $prefix . '_photos' ] );
	ob_start();
	?>
	<section id="<?php echo esc_attr( $id ); ?>" class="tj-section tj-about tj-about-<?php echo esc_attr( $prefix ); ?>">
		<div class="tj-wrap">
			<div class="tj-detail-row">
				<div class="tj-detail-main">
					<div class="tj-label"><?php echo esc_html( $t( $s[ $prefix . '_label' ] ) ); ?></div>
					<h2 class="tj-h2"><?php echo esc_html( $t( $s[ $prefix . '_title' ] ) ); ?></h2>
					<?php echo trp_join_paras( $s[ $prefix . '_text' ], 'tj-p-lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
				</div>
				<?php if ( $faqs ) : ?>
					<div class="tj-detail-faq">
						<h3 class="tj-h4"><?php echo esc_html( $t( $s[ $prefix . '_faq_title' ] ) ); ?></h3>
						<?php foreach ( $faqs as $faq ) : ?>
							<details class="tj-faq"><summary><?php echo esc_html( $faq[0] ); ?></summary><p><?php echo trp_join_br( $faq[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></p></details>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<?php if ( $photos ) : ?>
				<div class="tj-strip" tabindex="0" role="region" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: section heading */ __( 'Photos: %s', 'troop_press' ), $t( $s[ $prefix . '_label' ] ) ) ); ?>">
					<?php foreach ( $photos as $pid ) : ?>
						<?php $cap = wp_get_attachment_caption( $pid ); ?>
						<figure class="tj-strip-item">
							<?php echo wp_get_attachment_image( $pid, 'medium_large', false, array( 'loading' => 'lazy', 'class' => 'tj-strip-img' ) ); ?>
							<?php if ( $cap ) : ?><figcaption><?php echo esc_html( $cap ); ?></figcaption><?php endif; ?>
						</figure>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller. ?>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * @param array $atts Shortcode attributes (none yet).
 * @return string
 */
function trp_join_shortcode( $atts ) {
	if ( ! wp_style_is( 'trp-join', 'registered' ) ) {
		trp_join_register_assets(); // Shown outside a normal page load (e.g. a page builder preview).
	}
	wp_enqueue_style( 'trp-join' );
	wp_enqueue_script( 'trp-join' );

	$s      = trp_join_settings();
	$events = trp_join_events();
	$paths  = trp_join_path_keys();
	$t      = 'trp_join_text';
	wp_add_inline_script(
		'trp-join',
		'window.trpJoin = ' . wp_json_encode(
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'emailOn' => ! empty( $s['email_on'] ),
				'stats'   => ! ( is_user_logged_in() && trp_can( 'join', 'view' ) ), // Visit counts (0.4.61); our own people aren't counted.
				'words'   => array(
					'need'    => __( 'Fill in the birthday, grade and “Your scout is a” first.', 'troop_press' ),
					'sending' => __( 'Sending…', 'troop_press' ),
					'send'    => __( 'Send my plan', 'troop_press' ),
					'failed'  => __( 'Sorry, something went wrong. Please try again.', 'troop_press' ),
				),
			)
		) . ';',
		'before'
	);

	$youth = '' !== $s['youth_url'] ? $s['youth_url'] : '#trp-join-register';
	ob_start();
	?>
<div id="trp-join" class="trp-join alignfull">

	<nav class="tj-nav" aria-label="<?php esc_attr_e( 'On this page', 'troop_press' ); ?>"><div class="tj-wrap">
		<?php /* <a href="#tj-about"><?php esc_html_e( 'About', 'troop_press' ); ?></a> */ ?>
		<a href="#tj-scouting"><?php esc_html_e( 'Scouting', 'troop_press' ); ?></a>
		<a href="#tj-troop"><?php echo esc_html( trp_unit_name() ); ?></a>
		<a href="#tj-check"><?php esc_html_e( 'Find your path', 'troop_press' ); ?></a>
		<a href="#tj-plan" data-tj-planlink hidden><?php esc_html_e( 'Your plan', 'troop_press' ); ?></a>
		<?php if ( $events ) : ?><a href="#tj-dates"><?php echo esc_html( $t( $s['events_title'] ) ); ?></a><?php endif; ?>
		<a href="#tj-parents"><?php esc_html_e( 'Parents', 'troop_press' ); ?></a>
		<a href="#trp-join-register" class="tj-nav-cta"><?php esc_html_e( 'Register', 'troop_press' ); ?></a>
	</div></nav>

	<section class="tj-hero">
		<svg class="tj-mountains" aria-hidden="true" width="400" height="200" viewBox="0 0 520 260"><path d="M120 260 L260 60 L400 260 Z" fill="#337a3d"/><path d="M300 260 L420 110 L540 260 Z" fill="#4f9a5a"/><path d="M260 60 L230 102 L290 102 Z" fill="#F5EFE3"/><line x1="0" y1="259" x2="520" y2="259" stroke="#5c3d1f" stroke-width="4"/></svg>
		<div class="tj-wrap tj-hero-row">
			<div class="tj-hero-main">
				<div class="tj-eyebrow"><?php echo esc_html( trp_join_eyebrow( $s ) ); ?></div>
				<h1 class="tj-h1"><?php echo esc_html( $t( $s['hero_title'] ) ); ?></h1>
				<?php echo trp_join_paras( $s['hero_text'], 'tj-lead' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
				<?php $chips = trp_join_lines( $s['hero_chips'] ); ?>
				<?php if ( $chips ) : ?>
					<div class="tj-chips"><?php foreach ( $chips as $chip ) : ?><span><?php echo esc_html( $chip ); ?></span><?php endforeach; ?></div>
				<?php endif; ?>
				<?php /* <a class="tj-hero-link" href="#tj-about"><?php echo esc_html( $t( $s['about_label'] ) ); ?> ↓</a> (hard to see; the nav has Scouting) */ ?>
			</div>
			<div class="tj-card tj-coming">
				<div class="tj-card-title"><?php echo esc_html( $t( $s['hero_card'] ) ); ?></div>
				<?php if ( $events ) : ?>
					<?php // Every upcoming event: the list scrolls on wide screens; phones show the first four (join.css). ?>
					<div class="tj-coming-list" tabindex="0">
					<?php // foreach ( array_slice( $events, 0, 4 ) as $e ) : ?>
					<?php foreach ( $events as $e ) : ?>
						<div class="tj-coming-row<?php echo $e['hot'] ? ' is-hot' : ''; ?>">
							<div class="tj-coming-when"><?php echo esc_html( $e['when'] ); ?></div>
							<div><?php echo $e['hot'] ? '<strong>' . esc_html( $e['title'] ) . '</strong>' : esc_html( $e['title'] ); ?><?php if ( '' !== $e['sub'] ) : ?><br><span class="tj-muted"><?php echo esc_html( $e['sub'] ); ?></span><?php endif; ?></div>
						</div>
					<?php endforeach; ?>
					</div>
					<?php if ( count( $events ) > 4 ) : ?>
						<?php // Phones: open the rest in place (join.js); hidden on wide screens, where the list scrolls. ?>
						<button type="button" class="tj-coming-more" aria-expanded="false" data-more="<?php echo esc_attr( sprintf( /* translators: %d: number of events */ __( 'Show all %d', 'troop_press' ), count( $events ) ) ); ?>" data-less="<?php esc_attr_e( 'Show fewer', 'troop_press' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: number of events */ __( 'Show all %d', 'troop_press' ), count( $events ) ) ); ?></button>
					<?php endif; ?>
				<?php else : ?>
					<p class="tj-muted"><?php echo esc_html( trp_join_meeting_text( $s ) ); ?></p>
				<?php endif; ?>
				<a class="tj-btn tj-btn-block" href="#tj-check"><?php esc_html_e( 'Build your plan', 'troop_press' ); ?> ↓</a>
				<div class="tj-small"><?php esc_html_e( 'Takes 30 seconds: birthday, grade and Arrow of Light.', 'troop_press' ); ?></div>
			</div>
		</div>
	</section>

	<?php
	// What Scouting is, then the troop (with its cards), each with photos and questions.
	echo trp_join_about_section( 'tj-scouting', $s, 'scouting' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$cards = '';
	foreach ( trp_join_pairs( $s['about_cards'] ) as $card ) {
		$cards .= '<div class="tj-tile"><div class="tj-tile-title">' . esc_html( $card[0] ) . '</div><p>' . trp_join_br( $card[1] ) . '</p></div>';
	}
	echo trp_join_about_section( 'tj-troop', $s, 'troop', $cards ? '<div class="tj-grid tj-about-cards">' . $cards . '</div>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above and inside.
	?>
	<?php if ( false ) : // The single About section before 0.4.19. ?>
	<section id="tj-about" class="tj-section">
		<div class="tj-wrap">
			<div class="tj-about-head">
				<div class="tj-about-main">
					<div class="tj-label"><?php echo esc_html( $t( $s['about_label'] ) ); ?></div>
					<h2 class="tj-h2"><?php echo esc_html( $t( $s['about_title'] ) ); ?></h2>
					<p class="tj-p-lg"><?php echo esc_html( $t( $s['about_text'] ) ); ?></p>
				</div>
				<?php if ( '' !== trim( $s['about_side'] ) ) : ?>
					<p class="tj-about-side"><?php echo esc_html( $t( $s['about_side'] ) ); ?></p>
				<?php endif; ?>
			</div>
			<div class="tj-grid">
				<?php foreach ( trp_join_pairs( $s['about_cards'] ) as $card ) : ?>
					<div class="tj-tile"><div class="tj-tile-title"><?php echo esc_html( $card[0] ); ?></div><p><?php echo trp_join_br( $card[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></p></div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<section id="tj-check" class="tj-section tj-check">
		<div class="tj-wrap">
			<div class="tj-label"><?php esc_html_e( 'Your scout', 'troop_press' ); ?></div>
			<h2 class="tj-h2"><?php esc_html_e( 'Find your path', 'troop_press' ); ?></h2>
			<?php echo trp_join_paras( $s['check_text'], 'tj-intro' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
			<div class="tj-check-row">
				<form class="tj-card tj-form" data-tj-check novalidate>
					<div class="tj-card-title"><?php esc_html_e( 'Birthday check', 'troop_press' ); ?></div>
					<div class="tj-fld"><label for="tj-dob"><?php esc_html_e( 'Scout’s birthday', 'troop_press' ); ?></label><input id="tj-dob" name="dob" type="date" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" data-tj-start="<?php echo esc_attr( trp_join_add_years( current_time( 'Y-m-d' ), -11 ) ); ?>"></div><?php // Starts empty; clicking in fills today 11 years ago so the calendar opens there (join.js). ?>
					<div class="tj-fld"><label for="tj-grade"><?php esc_html_e( 'Grade this school year', 'troop_press' ); ?></label>
						<select id="tj-grade" name="grade">
							<option value=""><?php esc_html_e( 'Choose…', 'troop_press' ); ?></option>
							<option value="4"><?php esc_html_e( '4th grade or younger', 'troop_press' ); ?></option>
							<option value="5"><?php esc_html_e( '5th grade', 'troop_press' ); ?></option>
							<option value="6"><?php esc_html_e( '6th grade', 'troop_press' ); ?></option>
							<option value="7"><?php esc_html_e( '7th grade', 'troop_press' ); ?></option>
							<option value="8"><?php esc_html_e( '8th grade', 'troop_press' ); ?></option>
							<option value="9"><?php esc_html_e( '9th grade or older', 'troop_press' ); ?></option>
						</select></div>
					<div class="tj-fld"><label for="tj-aol"><?php esc_html_e( 'Earned the Arrow of Light?', 'troop_press' ); ?></label>
						<select id="tj-aol" name="aol">
							<option value=""><?php esc_html_e( 'Choose…', 'troop_press' ); ?></option>
							<option value="yes"><?php esc_html_e( 'Yes, or earning it now', 'troop_press' ); ?></option>
							<option value="no"><?php esc_html_e( 'No', 'troop_press' ); ?></option>
							<option value="none"><?php esc_html_e( 'Not a Cub Scout', 'troop_press' ); ?></option>
						</select></div>
					<div class="tj-fld"><label for="tj-gender"><?php esc_html_e( 'Your scout is a', 'troop_press' ); ?></label>
						<select id="tj-gender" name="gender">
							<option value=""><?php esc_html_e( 'Choose…', 'troop_press' ); ?></option>
							<option value="boy"><?php esc_html_e( 'Boy', 'troop_press' ); ?></option>
							<option value="girl"><?php esc_html_e( 'Girl', 'troop_press' ); ?></option>
						</select></div>
					<?php /* <a class="tj-btn tj-btn-block" href="#tj-plan"><?php esc_html_e( 'See our plan', 'troop_press' ); ?> ↓</a> */ ?>
					<button type="button" class="tj-btn tj-btn-block" data-tj-go><?php esc_html_e( 'See your plan', 'troop_press' ); ?> ↓</button>
					<p class="tj-need" data-tj-need role="alert" hidden><?php esc_html_e( 'Fill in the birthday, grade and “Your scout is a” first.', 'troop_press' ); ?></p>
					<div class="tj-small"><?php esc_html_e( 'Nothing you type here is saved.', 'troop_press' ); ?></div>
				</form>
				<div class="tj-paths" role="group" aria-label="<?php esc_attr_e( 'Ways to join', 'troop_press' ); ?>">
					<?php $n = 0; ?>
					<?php foreach ( $paths as $key => $label ) : ?>
						<?php $p = $s['paths'][ $key ]; ?>
						<?php // Nothing chosen until a family clicks a card (or sees their plan). ?>
						<button type="button" class="tj-path" data-path="<?php echo esc_attr( $key ); ?>" aria-pressed="false">
							<span class="tj-path-num"><?php echo esc_html( sprintf( '%02d', ++$n ) ); ?></span>
							<span class="tj-path-title"><?php echo esc_html( $t( $p['title'] ) ); ?></span>
							<span class="tj-path-who"><?php echo esc_html( $t( $p['who'] ) ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
	</section>

	<?php // Hidden until "See your plan" is clicked (join.js). ?>
	<section id="tj-plan" class="tj-section tj-plan-section" hidden>
		<div class="tj-wrap">
			<div class="tj-plan" aria-live="polite">
				<button type="button" class="tj-again" data-tj-again><?php esc_html_e( 'Change answers', 'troop_press' ); ?></button>
				<div data-tj-show="none">
					<h2 class="tj-h3"><?php esc_html_e( 'Your plan', 'troop_press' ); ?></h2>
					<p class="tj-intro"><?php esc_html_e( 'Fill in the birthday check above and your scout’s plan appears here: when they can join, which meetings to visit and their first campout.', 'troop_press' ); ?></p>
				</div>
				<div data-tj-show="check" hidden>
					<h2 class="tj-h3"><?php esc_html_e( 'Please check the birthday.', 'troop_press' ); ?></h2>
					<p class="tj-p-lg"><?php esc_html_e( 'That birthday seems too young for the grade chosen. Check the year, then we’ll show your scout’s plan.', 'troop_press' ); ?></p>
				</div>
				<div data-tj-show="girl" hidden>
					<div class="tj-label"><?php esc_html_e( 'Girls’ troop', 'troop_press' ); ?></div>
					<?php /* translators: %s: e.g. Troop 54 */ ?>
					<h2 class="tj-h3"><?php echo esc_html( sprintf( __( 'Welcome! Your scout’s troop is %s.', 'troop_press' ), $t( $s['girls_name'] ) ) ); ?></h2>
					<?php echo trp_join_paras( $s['girls_text'], 'tj-p-lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
					<?php if ( '' !== $s['girls_url'] ) : ?>
						<?php /* translators: %s: e.g. Troop 54 */ ?>
						<a class="tj-btn tj-btn-green" href="<?php echo esc_url( $s['girls_url'] ); ?>"><?php echo esc_html( sprintf( __( 'Go to %s’s join page', 'troop_press' ), $t( $s['girls_name'] ) ) ); ?></a>
					<?php endif; ?>
				</div>
				<div data-tj-show="adult" hidden>
					<h2 class="tj-h3"><?php esc_html_e( '18 or older? Join us as an adult volunteer.', 'troop_press' ); ?></h2>
					<?php echo trp_join_paras( $s['adult_text'], 'tj-p-lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
					<?php if ( '' !== $s['adult_url'] ) : ?>
						<a class="tj-btn tj-btn-green" href="<?php echo esc_url( $s['adult_url'] ); ?>"><?php esc_html_e( 'Adult registration', 'troop_press' ); ?></a>
					<?php endif; ?>
				</div>
				<div data-tj-show="young" hidden>
					<h2 class="tj-h3"><?php esc_html_e( 'A little young for the troop this year.', 'troop_press' ); ?></h2>
					<?php echo trp_join_paras( $s['young_text'], 'tj-p-lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
				</div>
				<div data-tj-show="plan" hidden>
					<div class="tj-plan-row">
						<div class="tj-plan-main">
							<div class="tj-label" data-tj-tag></div>
							<h2 class="tj-h3" data-tj-head></h2>
							<ol class="tj-steps" data-tj-steps></ol>
						</div>
						<div class="tj-plan-side">
							<?php if ( ! empty( $s['email_on'] ) ) : ?>
								<div class="tj-email">
									<div class="tj-card-title"><?php esc_html_e( 'Email me this plan', 'troop_press' ); ?></div>
									<form data-tj-email>
										<p><?php esc_html_e( 'We’ll send the dates and links to you. We use your email only for this.', 'troop_press' ); ?></p>
										<label for="tj-email"><?php esc_html_e( 'Parent’s email', 'troop_press' ); ?></label>
										<input id="tj-email" name="email" type="email" autocomplete="email" required placeholder="name@example.com">
										<div class="tj-hp" aria-hidden="true"><label for="tj-website">Website</label><input id="tj-website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
										<button type="submit"><?php esc_html_e( 'Send my plan', 'troop_press' ); ?></button>
										<p class="tj-email-msg" role="status"></p>
									</form>
									<?php /* translators: %s: email address */ ?>
									<p data-tj-sent hidden><?php echo wp_kses( sprintf( __( 'Sent to %s. Check your inbox, and see you on Tuesday!', 'troop_press' ), '<strong data-tj-sent-to></strong>' ), array( 'strong' => array( 'data-tj-sent-to' => true ) ) ); ?></p>
								</div>
							<?php endif; ?>
							<a class="tj-btn tj-btn-block" href="<?php echo esc_url( $youth ); ?>"><?php esc_html_e( 'Register your scout', 'troop_press' ); ?></a>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<section class="tj-section tj-detail">
		<div class="tj-wrap">
			<?php $n = 0; ?>
			<?php foreach ( $paths as $key => $label ) : ?>
				<?php
				$p     = $s['paths'][ $key ];
				$video = trp_join_video( $p['video'] );
				$faqs  = trp_join_pairs( $p['faqs'] );
				?>
				<?php /* Until 0.4.19 the first path's panel showed before anything was clicked. */ ?>
				<div class="tj-detail-row" data-tj-path="<?php echo esc_attr( $key ); ?>" hidden>
					<div class="tj-detail-main">
						<div class="tj-label"><?php echo esc_html( $t( $p['title'] ) ); ?></div>
						<h2 class="tj-h3"><?php echo esc_html( $t( $p['head'] ) ); ?></h2>
						<?php echo trp_join_paras( $p['blurb'], 'tj-p-lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
						<?php if ( '' !== $video ) : ?>
							<div class="tj-video"><?php echo $video; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oEmbed HTML from WordPress. ?></div>
						<?php endif; ?>
					</div>
					<?php if ( $faqs ) : ?>
						<div class="tj-detail-faq">
							<h3 class="tj-h4"><?php echo esc_html( $t( $p['faq_title'] ) ); ?></h3>
							<?php foreach ( $faqs as $faq ) : ?>
								<details class="tj-faq"><summary><?php echo esc_html( $faq[0] ); ?></summary><p><?php echo trp_join_br( $faq[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></p></details>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</section>

	<section id="tj-dates" class="tj-section tj-dates">
		<div class="tj-wrap tj-dates-row">
			<div class="tj-meet">
				<h2 class="tj-h3"><?php echo esc_html( $t( $s['meeting_title'] ) ); ?></h2>
				<div class="tj-meet-times">
					<?php foreach ( trp_join_pairs( $s['meeting_times'] ) as $time ) : ?>
						<div><strong><?php echo esc_html( $time[0] ); ?></strong><?php echo '' !== $time[1] ? ' · ' . esc_html( $time[1] ) : ''; ?></div>
					<?php endforeach; ?>
				</div>
				<div class="tj-meet-place"><?php echo esc_html( $t( $s['meeting_place'] ) ); ?><?php if ( '' !== trim( $s['meeting_room'] ) ) : ?><br><span class="tj-dim"><?php echo esc_html( $t( $s['meeting_room'] ) ); ?></span><?php endif; ?></div>
				<?php if ( '' !== trim( $s['meeting_note'] ) ) : ?><p class="tj-dim"><?php echo esc_html( $t( $s['meeting_note'] ) ); ?></p><?php endif; ?>
			</div>
			<?php if ( $events ) : ?>
				<div class="tj-events">
					<h2 class="tj-h3"><?php echo esc_html( $t( $s['events_title'] ) ); ?></h2>
					<?php foreach ( $events as $e ) : ?>
						<div class="tj-event<?php echo $e['hot'] ? ' is-hot' : ''; ?>">
							<div class="tj-event-when"><?php echo esc_html( $e['when'] ); ?></div>
							<div class="tj-event-what">
								<div class="tj-event-title"><?php echo esc_html( $e['title'] . ( '' !== $e['place'] && false === stripos( $e['title'], $e['place'] ) ? ' · ' . $e['place'] : '' ) ); ?></div>
								<?php if ( '' !== $e['sub'] ) : ?><div class="tj-event-sub"><?php echo esc_html( $e['sub'] ); ?></div><?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<section id="tj-parents" class="tj-section">
		<div class="tj-wrap">
			<h2 class="tj-h3"><?php echo esc_html( $t( $s['parents_title'] ) ); ?></h2>
			<div class="tj-grid">
				<?php foreach ( trp_join_pairs( $s['parents_cards'] ) as $card ) : ?>
					<div class="tj-tile"><div class="tj-tile-title"><?php echo esc_html( $card[0] ); ?></div><p><?php echo trp_join_br( $card[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></p></div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section id="trp-join-register" class="tj-register">
		<div class="tj-wrap tj-register-row">
			<div>
				<h2 class="tj-h3 tj-gold"><?php echo esc_html( $t( $s['register_title'] ) ); ?></h2>
				<div class="tj-btns">
					<?php if ( '' !== $s['youth_url'] ) : ?><a class="tj-btn" href="<?php echo esc_url( $s['youth_url'] ); ?>"><?php esc_html_e( 'Youth registration', 'troop_press' ); ?></a><?php endif; ?>
					<?php if ( '' !== $s['adult_url'] ) : ?><a class="tj-btn tj-btn-outline" href="<?php echo esc_url( $s['adult_url'] ); ?>"><?php esc_html_e( 'Adult registration', 'troop_press' ); ?></a><?php endif; ?>
				</div>
			</div>
			<?php if ( '' !== trim( $s['contact_name'] . $s['contact_email'] ) ) : ?>
				<div class="tj-contact">
					<div class="tj-card-title tj-gold"><?php esc_html_e( 'Questions?', 'troop_press' ); ?></div>
					<?php echo esc_html( $s['contact_name'] ); ?>
					<?php if ( is_email( $s['contact_email'] ) ) : ?><br><a href="mailto:<?php echo esc_attr( antispambot( $s['contact_email'] ) ); ?>"><?php echo esc_html( antispambot( $s['contact_email'] ) ); ?></a><?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</section>
</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'trp_join', 'trp_join_shortcode' );
