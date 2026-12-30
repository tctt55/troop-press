<?php
/**
 * Email links open in Gmail, for the users who choose it (0.4.51).
 *
 * A per-user setting on the WordPress profile (Users > Profile, or an admin
 * editing someone): "Open email links in Gmail", and which Google account.
 * For those users, a click on any mailto: link (TroopPress screens, the front
 * end while logged in) opens a Gmail compose window instead, with the same
 * To, Cc, Bcc, subject and body. Everyone else keeps their own mail app.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Does this user want Gmail for email links?
 *
 * @param int $user_id User (0 = current).
 * @return bool
 */
function trp_gmail_links_on( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	return $user_id && (bool) get_user_meta( $user_id, 'trp_gmail_links', true );
}

/**
 * The Gmail compose address for a mailto: link (the same build as the script; used by tests and PHP callers).
 *
 * @param string $mailto  A mailto: URL.
 * @param string $account Google account to use (authuser), optional.
 * @return string
 */
function trp_gmail_compose_url( $mailto, $account = '' ) {
	$rest  = preg_replace( '/^mailto:/i', '', (string) $mailto );
	$parts = explode( '?', $rest, 2 );
	$args  = array(
		'view' => 'cm',
		'fs'   => '1',
		'to'   => rawurldecode( $parts[0] ),
	);
	if ( isset( $parts[1] ) ) {
		foreach ( explode( '&', $parts[1] ) as $pair ) {
			list( $k, $v ) = array_pad( explode( '=', $pair, 2 ), 2, '' );
			$k             = strtolower( rawurldecode( $k ) );
			$v             = rawurldecode( $v );
			$map           = array( 'subject' => 'su', 'cc' => 'cc', 'bcc' => 'bcc', 'body' => 'body', 'to' => 'to' );
			if ( isset( $map[ $k ] ) ) {
				$g          = $map[ $k ];
				$args[ $g ] = ( 'to' === $g && '' !== $args['to'] ) ? $args['to'] . ',' . $v : $v;
			}
		}
	}
	if ( is_email( $account ) ) {
		$args['authuser'] = $account;
	}
	return 'https://mail.google.com/mail/?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
}

/* ----- The profile setting ----- */

/** @param WP_User $user Profile being shown. */
function trp_gmail_links_profile_fields( $user ) {
	if ( ! current_user_can( 'edit_user', $user->ID ) ) {
		return;
	}
	$on      = trp_gmail_links_on( $user->ID );
	$account = (string) get_user_meta( $user->ID, 'trp_gmail_account', true );
	?>
	<h2><?php esc_html_e( 'TroopPress', 'troop_press' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Email links', 'troop_press' ); ?></th>
			<td>
				<?php wp_nonce_field( 'trp_gmail_links_' . $user->ID, '_trp_gmail_nonce' ); ?>
				<label><input type="checkbox" name="trp_gmail_links" value="1" <?php checked( $on ); ?>> <?php esc_html_e( 'Open email links in Gmail', 'troop_press' ); ?></label>
				<p class="description"><?php esc_html_e( 'Email addresses and "email these people" buttons open a Gmail compose window in a new tab, instead of the computer\'s mail app.', 'troop_press' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="trp-gmail-account"><?php esc_html_e( 'Gmail account', 'troop_press' ); ?></label></th>
			<td>
				<input type="email" id="trp-gmail-account" name="trp_gmail_account" class="regular-text" value="<?php echo esc_attr( $account ); ?>" placeholder="<?php echo esc_attr( $user->user_email ); ?>">
				<p class="description"><?php esc_html_e( 'Optional: which Google account to send from, when more than one is signed in (e.g. the troop account rather than a personal one). Blank uses the one Gmail opens to.', 'troop_press' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', 'trp_gmail_links_profile_fields' );
add_action( 'edit_user_profile', 'trp_gmail_links_profile_fields' );

/** @param int $user_id User being saved. */
function trp_gmail_links_profile_save( $user_id ) {
	if ( ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['_trp_gmail_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_trp_gmail_nonce'] ) ), 'trp_gmail_links_' . $user_id ) ) {
		return;
	}
	if ( empty( $_POST['trp_gmail_links'] ) ) {
		delete_user_meta( $user_id, 'trp_gmail_links' );
	} else {
		update_user_meta( $user_id, 'trp_gmail_links', 1 );
	}
	$account = isset( $_POST['trp_gmail_account'] ) ? sanitize_email( wp_unslash( $_POST['trp_gmail_account'] ) ) : '';
	if ( is_email( $account ) ) {
		update_user_meta( $user_id, 'trp_gmail_account', $account );
	} else {
		delete_user_meta( $user_id, 'trp_gmail_account' );
	}
}
add_action( 'personal_options_update', 'trp_gmail_links_profile_save' );
add_action( 'edit_user_profile_update', 'trp_gmail_links_profile_save' );

/* ----- The script: only for users who chose Gmail ----- */

function trp_gmail_links_script() {
	if ( ! trp_gmail_links_on() ) {
		return;
	}
	$account = (string) get_user_meta( get_current_user_id(), 'trp_gmail_account', true );
	?>
	<script id="trp-gmail-links">
	(function(){
		var account=<?php echo wp_json_encode( is_email( $account ) ? $account : '' ); ?>;
		function dec(s){try{return decodeURIComponent(s);}catch(e){return s;}}
		function gmail(href){
			var rest=href.replace(/^mailto:/i,''),q=rest.indexOf('?'),to=dec(q<0?rest:rest.slice(0,q)),a={view:'cm',fs:'1',to:to},map={subject:'su',cc:'cc',bcc:'bcc',body:'body',to:'to'};
			if(q>=0){rest.slice(q+1).split('&').forEach(function(p){
				var i=p.indexOf('='),k=dec(i<0?p:p.slice(0,i)).toLowerCase(),v=i<0?'':dec(p.slice(i+1)),g=map[k];
				if(g){a[g]=(g==='to'&&a.to)?a.to+','+v:v;}
			});}
			if(account){a.authuser=account;}
			return 'https://mail.google.com/mail/?'+Object.keys(a).map(function(k){return encodeURIComponent(k)+'='+encodeURIComponent(a[k]);}).join('&');
		}
		window.trpGmailUrl=gmail;
		document.addEventListener('click',function(e){
			if(e.defaultPrevented||e.button>1){return;}
			var l=e.target.closest&&e.target.closest('a[href^="mailto:"],a[href^="MAILTO:"]');if(!l){return;}
			e.preventDefault();
			window.open(gmail(l.getAttribute('href')),'_blank','noopener');
		},true);
		/* Middle-click opens a new tab too. */
		document.addEventListener('auxclick',function(e){
			if(e.button!==1){return;}
			var l=e.target.closest&&e.target.closest('a[href^="mailto:"],a[href^="MAILTO:"]');if(!l){return;}
			e.preventDefault();window.open(gmail(l.getAttribute('href')),'_blank','noopener');
		},true);
		/* Hovering shows where it goes. */
		document.addEventListener('mouseover',function(e){
			var l=e.target.closest&&e.target.closest('a[href^="mailto:"],a[href^="MAILTO:"]');
			if(l&&!l.hasAttribute('data-trp-gmail')){l.setAttribute('data-trp-gmail','1');l.title=(l.title?l.title+' · ':'')+<?php echo wp_json_encode( __( 'Opens in Gmail', 'troop_press' ) ); ?>;}
		});
	})();
	</script>
	<?php
}
add_action( 'admin_footer', 'trp_gmail_links_script' );
add_action( 'wp_footer', 'trp_gmail_links_script' );
