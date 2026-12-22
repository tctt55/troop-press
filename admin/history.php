<?php
/**
 * Troop history in wp-admin (includes/history.php): the boxes on the edit
 * screen (date, source, people, files), list columns, "Add many" (one item
 * per file) and "Tag items" (a grid to tag many at once). Also the History
 * card on roster profiles and the list on Eagle Tracker records.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/** @return bool */
function trp_history_can_edit() {
	return current_user_can( trp_cap( 'history', 'edit' ) );
}

/** @return string Admin URL of the history list, with args. */
function trp_history_admin_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'edit.php?post_type=trp_history' ) );
}

/* ----- Hidden pages: Add many, Tag items ----- */

function trp_history_admin_pages() {
	$cap = trp_cap( 'history', 'edit' );
	add_submenu_page( 'trp-history-hidden', __( 'Add many history items', 'troop_press' ), '', $cap, 'trp-history-add', 'trp_history_render_add_many' );
	add_submenu_page( 'trp-history-hidden', __( 'Tag history items', 'troop_press' ), '', $cap, 'trp-history-tag', 'trp_history_render_tag' );
}
add_action( 'admin_menu', 'trp_history_admin_pages', 20 );

/**
 * Keep TroopPress > History highlighted on the hidden pages and the type / tag screens.
 *
 * @param string $file Parent file.
 * @return string
 */
function trp_history_parent_file( $file ) {
	global $submenu_file, $plugin_page;
	$screen = get_current_screen();
	if ( in_array( (string) $plugin_page, array( 'trp-history-add', 'trp-history-tag' ), true ) || ( $screen && in_array( $screen->taxonomy, array( 'trp_history_type', 'trp_history_tag' ), true ) ) ) {
		$submenu_file = 'edit.php?post_type=trp_history'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return function_exists( 'trp_admin_entities' ) ? 'trp-' . key( trp_admin_entities() ) : $file;
	}
	return $file;
}
add_filter( 'parent_file', 'trp_history_parent_file' );

/**
 * Links above the list: Add many, Tag items, Types, Tags, and the page.
 *
 * @param array $views Views.
 * @return array
 */
function trp_history_list_views( $views ) {
	$views['trp_add']   = '<a href="' . esc_url( admin_url( 'admin.php?page=trp-history-add' ) ) . '">' . esc_html__( 'Add many', 'troop_press' ) . '</a>';
	$views['trp_tag']   = '<a href="' . esc_url( admin_url( 'admin.php?page=trp-history-tag' ) ) . '">' . esc_html__( 'Tag items', 'troop_press' ) . '</a>';
	$views['trp_types'] = '<a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=trp_history_type&post_type=trp_history' ) ) . '">' . esc_html__( 'Types', 'troop_press' ) . '</a>';
	$views['trp_tags']  = '<a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=trp_history_tag&post_type=trp_history' ) ) . '">' . esc_html__( 'Tags', 'troop_press' ) . '</a>';
	$page               = trp_history_page_url();
	$views['trp_page']  = $page
		? '<a href="' . esc_url( $page ) . '" target="_blank" rel="noopener">' . esc_html__( 'View history page', 'troop_press' ) . '</a>'
		: '<span class="description">' . esc_html__( 'No history page yet: add [trp_history] to a page.', 'troop_press' ) . '</span>';
	return $views;
}
add_filter( 'views_edit-trp_history', 'trp_history_list_views' );

/* ----- List columns ----- */

/**
 * @param array $cols Columns.
 * @return array
 */
function trp_history_columns( $cols ) {
	$out = array();
	foreach ( $cols as $k => $v ) {
		if ( 'date' === $k ) {
			continue; // The post date means nothing here; the item's own date does.
		}
		if ( 'title' === $k ) {
			$out['trp_thumb'] = '<span class="screen-reader-text">' . esc_html__( 'Picture', 'troop_press' ) . '</span>';
		}
		$out[ $k ] = $v;
		if ( 'title' === $k ) {
			$out['trp_hdate']  = __( 'Date', 'troop_press' );
			$out['trp_people'] = __( 'People', 'troop_press' );
		}
	}
	$out['trp_files'] = __( 'Files', 'troop_press' );
	return $out;
}
add_filter( 'manage_trp_history_posts_columns', 'trp_history_columns' );

/**
 * @param string $col     Column.
 * @param int    $post_id Item.
 */
function trp_history_column( $col, $post_id ) {
	if ( 'trp_thumb' === $col ) {
		$src = trp_history_thumb( $post_id, 'thumbnail' );
		echo $src ? '<img src="' . esc_url( $src ) . '" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:3px">' : '';
	} elseif ( 'trp_hdate' === $col ) {
		echo esc_html( trp_history_date_label( get_post_meta( $post_id, '_trp_h_date', true ), get_post_meta( $post_id, '_trp_h_precision', true ) ) );
		if ( get_post_meta( $post_id, '_trp_h_restricted', true ) ) {
			echo '<br><span class="trp-h-badge">' . esc_html__( 'Leaders only', 'troop_press' ) . '</span>';
		}
	} elseif ( 'trp_people' === $col ) {
		$names = array();
		foreach ( trp_history_people_of( $post_id ) as $p ) {
			$names[] = '<a href="' . esc_url( trp_profile_url( (int) $p['id'] ) ) . '">' . esc_html( trim( $p['first_name'] . ' ' . $p['last_name'] ) ) . '</a>';
		}
		echo $names ? implode( ', ', $names ) : '<span class="description">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	} elseif ( 'trp_files' === $col ) {
		$files = get_post_meta( $post_id, '_trp_h_files', true );
		echo esc_html( number_format_i18n( is_array( $files ) ? count( $files ) : 0 ) );
	}
}
add_action( 'manage_trp_history_posts_custom_column', 'trp_history_column', 10, 2 );

/**
 * @param array $cols Sortable columns.
 * @return array
 */
function trp_history_sortable( $cols ) {
	$cols['trp_hdate'] = 'trp_hdate';
	return $cols;
}
add_filter( 'manage_edit-trp_history_sortable_columns', 'trp_history_sortable' );

/**
 * Sort by the item's date (newest first unless asked otherwise), and filter by type.
 *
 * @param WP_Query $q Query.
 */
function trp_history_list_query( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || 'trp_history' !== $q->get( 'post_type' ) ) {
		return;
	}
	$by = $q->get( 'orderby' );
	if ( ! $by || 'trp_hdate' === $by ) {
		$q->set(
			'meta_query',
			array(
				'relation' => 'OR',
				'hd'       => array(
					'key'     => '_trp_h_date',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => '_trp_h_date',
					'compare' => 'NOT EXISTS',
				),
			)
		);
		$q->set(
			'orderby',
			array(
				'hd' => $q->get( 'order' ) ? strtoupper( $q->get( 'order' ) ) : 'DESC',
				'ID' => 'DESC',
			)
		);
	}
}
add_action( 'pre_get_posts', 'trp_history_list_query' );

/**
 * A Type filter above the list.
 *
 * @param string $post_type Post type.
 */
function trp_history_type_filter( $post_type ) {
	if ( 'trp_history' !== $post_type ) {
		return;
	}
	wp_dropdown_categories(
		array(
			'taxonomy'        => 'trp_history_type',
			'name'            => 'trp_history_type',
			'value_field'     => 'slug',
			'show_option_all' => __( 'All types', 'troop_press' ),
			'selected'        => isset( $_GET['trp_history_type'] ) ? sanitize_key( wp_unslash( $_GET['trp_history_type'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'hide_empty'      => false,
			'hierarchical'    => true,
		)
	);
}
add_action( 'restrict_manage_posts', 'trp_history_type_filter' );

/**
 * First picture of an item (image files only).
 *
 * @param int    $post_id Item.
 * @param string $size    Size.
 * @return string
 */
function trp_history_thumb( $post_id, $size = 'medium' ) {
	$files = get_post_meta( $post_id, '_trp_h_files', true );
	foreach ( is_array( $files ) ? $files : array() as $fid ) {
		if ( wp_attachment_is_image( (int) $fid ) ) {
			$url = wp_get_attachment_image_url( (int) $fid, $size );
			if ( $url ) {
				return $url;
			}
		}
	}
	return '';
}

/* ----- Edit screen ----- */

function trp_history_meta_boxes() {
	add_meta_box( 'trp_h_details', __( 'Details', 'troop_press' ), 'trp_history_box_details', 'trp_history', 'side', 'high' );
	add_meta_box( 'trp_h_files', __( 'Files (scans, photos, PDFs)', 'troop_press' ), 'trp_history_box_files', 'trp_history', 'normal', 'high' );
	add_meta_box( 'trp_h_people', __( 'People in it', 'troop_press' ), 'trp_history_box_people', 'trp_history', 'normal', 'high' );
}
add_action( 'add_meta_boxes_trp_history', 'trp_history_meta_boxes' );

/**
 * Date, source, Leaders only.
 *
 * @param WP_Post $post Item.
 */
function trp_history_box_details( $post ) {
	wp_nonce_field( 'trp_history_save_' . $post->ID, 'trp_history_nonce' );
	$date = trp_history_date_input( get_post_meta( $post->ID, '_trp_h_date', true ), get_post_meta( $post->ID, '_trp_h_precision', true ) );
	?>
	<p>
		<label for="trp-h-date"><strong><?php esc_html_e( 'Date', 'troop_press' ); ?></strong></label><br>
		<input type="text" id="trp-h-date" name="trp_h_date" value="<?php echo esc_attr( $date ); ?>" placeholder="1946-05-17" class="widefat">
		<span class="description"><?php esc_html_e( 'As much as is known: 1946, 1946-05 or 1946-05-17 (5/17/1946 works too).', 'troop_press' ); ?></span>
	</p>
	<p>
		<label for="trp-h-source"><strong><?php esc_html_e( 'Source', 'troop_press' ); ?></strong></label><br>
		<input type="text" id="trp-h-source" name="trp_h_source" value="<?php echo esc_attr( get_post_meta( $post->ID, '_trp_h_source', true ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Houston Chronicle, p. 12', 'troop_press' ); ?>" class="widefat" maxlength="200">
	</p>
	<p>
		<label><input type="checkbox" name="trp_h_restricted" value="1" <?php checked( (bool) get_post_meta( $post->ID, '_trp_h_restricted', true ) ); ?>> <?php esc_html_e( 'Leaders only', 'troop_press' ); ?></label><br>
		<span class="description"><?php esc_html_e( 'Only people with View or Edit for Troop history (Permissions) see it.', 'troop_press' ); ?></span>
	</p>
	<?php
}

/**
 * Files, in order.
 *
 * @param WP_Post $post Item.
 */
function trp_history_box_files( $post ) {
	$files = get_post_meta( $post->ID, '_trp_h_files', true );
	trp_history_files_field( 'trp_h_files[]', is_array( $files ) ? $files : array() );
	echo '<p class="description">' . esc_html__( 'Drag to reorder: the first picture is the one shown in lists. Files are kept in the Media Library. Type out the article text, or a summary, in the box above, so it can be searched.', 'troop_press' ) . '</p>';
}

/**
 * The files field: thumbnails, remove, add from the Media Library.
 *
 * @param string $name  Input name.
 * @param int[]  $files Attachment IDs.
 */
function trp_history_files_field( $name, $files ) {
	echo '<div class="trp-hf" data-name="' . esc_attr( $name ) . '"><ul class="trp-hf-list">';
	foreach ( $files as $fid ) {
		echo trp_history_file_li( (int) $fid, $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
	}
	echo '</ul><button type="button" class="button trp-hf-add">' . esc_html__( 'Add files', 'troop_press' ) . '</button></div>';
}

/**
 * One file in the files field.
 *
 * @param int    $fid  Attachment.
 * @param string $name Input name.
 * @return string
 */
function trp_history_file_li( $fid, $name ) {
	if ( ! get_post( $fid ) ) {
		return '';
	}
	$img  = wp_attachment_is_image( $fid ) ? wp_get_attachment_image_url( $fid, 'thumbnail' ) : wp_mime_type_icon( $fid );
	$file = basename( (string) get_attached_file( $fid ) );
	return '<li><img src="' . esc_url( (string) $img ) . '" alt=""><span class="trp-hf-name" title="' . esc_attr( $file ) . '">' . esc_html( $file ) . '</span><button type="button" class="button-link trp-hf-x" aria-label="' . esc_attr__( 'Remove', 'troop_press' ) . '">×</button><input type="hidden" name="' . esc_attr( $name ) . '" value="' . (int) $fid . '"></li>';
}

/**
 * People.
 *
 * @param WP_Post $post Item.
 */
function trp_history_box_people( $post ) {
	$ids = wp_list_pluck( trp_history_people_of( $post->ID ), 'id' );
	if ( ! $ids && 'auto-draft' === $post->post_status && ! empty( $_GET['trp_person'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ids = array( absint( $_GET['trp_person'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- "Add an item about this person".
	}
	trp_history_people_field( 'trp_h_people[]', $ids );
	echo '<p class="description">' . esc_html__( 'Type a name and pick from the list. Everyone on the roster is there, alumni included; Eagles from before TroopPress were added as alumni.', 'troop_press' ) . '</p>';
}

/**
 * The people field: chips and a name box.
 *
 * @param string $name Input name.
 * @param int[]  $ids  Roster IDs.
 */
function trp_history_people_field( $name, $ids ) {
	$choices = trp_history_people_choices_cached();
	echo '<div class="trp-hp" data-name="' . esc_attr( $name ) . '"><ul class="trp-hp-chips">';
	foreach ( array_map( 'intval', (array) $ids ) as $rid ) {
		if ( isset( $choices[ $rid ] ) ) {
			echo '<li>' . esc_html( preg_replace( '/ #\d+$/', '', $choices[ $rid ] ) ) . '<button type="button" class="button-link trp-hp-x" aria-label="' . esc_attr__( 'Remove', 'troop_press' ) . '">×</button><input type="hidden" name="' . esc_attr( $name ) . '" value="' . (int) $rid . '"></li>';
		}
	}
	echo '</ul><input type="text" class="trp-hp-q regular-text" list="trp-hp-list" placeholder="' . esc_attr__( 'Type a name…', 'troop_press' ) . '" autocomplete="off"></div>';
	trp_history_people_datalist();
}

/** @return array trp_history_people_choices(), once per request. */
function trp_history_people_choices_cached() {
	static $c = null;
	if ( null === $c ) {
		$c = trp_history_people_choices();
	}
	return $c;
}

/** The shared list of names, printed once. */
function trp_history_people_datalist() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	echo '<datalist id="trp-hp-list">';
	foreach ( trp_history_people_choices_cached() as $label ) {
		echo '<option value="' . esc_attr( $label ) . '"></option>';
	}
	echo '</datalist>';
}

/**
 * Save the boxes.
 *
 * @param int     $post_id Item.
 * @param WP_Post $post    Item.
 */
function trp_history_save( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( ! isset( $_POST['trp_history_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trp_history_nonce'] ) ), 'trp_history_save_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$post_data = wp_unslash( $_POST );
	trp_history_save_fields(
		$post_id,
		array(
			'date'       => isset( $post_data['trp_h_date'] ) ? (string) $post_data['trp_h_date'] : null,
			'source'     => isset( $post_data['trp_h_source'] ) ? (string) $post_data['trp_h_source'] : null,
			'restricted' => ! empty( $post_data['trp_h_restricted'] ),
			'files'      => isset( $post_data['trp_h_files'] ) ? (array) $post_data['trp_h_files'] : array(),
			'people'     => isset( $post_data['trp_h_people'] ) ? (array) $post_data['trp_h_people'] : array(),
		)
	);
}
add_action( 'save_post_trp_history', 'trp_history_save', 10, 2 );

/**
 * Save an item's fields (edit screen and the tag grid).
 *
 * @param int   $post_id Item.
 * @param array $f       date (typed), source, restricted, files (IDs), people (IDs); a key left out is not changed.
 * @return bool The date could be read (or was blank).
 */
function trp_history_save_fields( $post_id, $f ) {
	$ok = true;
	if ( array_key_exists( 'date', $f ) && null !== $f['date'] ) {
		$typed = trim( (string) $f['date'] );
		list( $date, $precision ) = trp_history_parse_date( $typed );
		if ( '' === $typed ) {
			delete_post_meta( $post_id, '_trp_h_date' );
			delete_post_meta( $post_id, '_trp_h_precision' );
		} elseif ( '' !== $date ) {
			update_post_meta( $post_id, '_trp_h_date', $date );
			update_post_meta( $post_id, '_trp_h_precision', $precision );
		} else {
			$ok = false; // Not understood: the old date stays.
			set_transient( 'trp_history_msg_' . get_current_user_id(), sprintf( /* translators: %s: what was typed */ __( 'The date "%s" was not understood, so it was not changed. Use 1946, 1946-05 or 1946-05-17.', 'troop_press' ), $typed ), 120 );
		}
	}
	if ( array_key_exists( 'source', $f ) && null !== $f['source'] ) {
		$src = mb_substr( sanitize_text_field( $f['source'] ), 0, 200 );
		'' === $src ? delete_post_meta( $post_id, '_trp_h_source' ) : update_post_meta( $post_id, '_trp_h_source', $src );
	}
	if ( array_key_exists( 'restricted', $f ) ) {
		$f['restricted'] ? update_post_meta( $post_id, '_trp_h_restricted', 1 ) : delete_post_meta( $post_id, '_trp_h_restricted' );
	}
	if ( array_key_exists( 'files', $f ) ) {
		$files = array();
		foreach ( (array) $f['files'] as $fid ) {
			$fid = absint( $fid );
			if ( $fid && 'attachment' === get_post_type( $fid ) && ! in_array( $fid, $files, true ) ) {
				$files[] = $fid;
				if ( ! wp_get_post_parent_id( $fid ) ) {
					wp_update_post(
						array(
							'ID'          => $fid,
							'post_parent' => (int) $post_id,
						)
					); // Media Library: "Uploaded to" this item.
				}
			}
		}
		update_post_meta( $post_id, '_trp_h_files', $files );
	}
	if ( array_key_exists( 'people', $f ) ) {
		trp_history_set_people( $post_id, (array) $f['people'] );
	}
	return $ok;
}

/** A date that was not understood, after saving. */
function trp_history_notice() {
	$msg = get_transient( 'trp_history_msg_' . get_current_user_id() );
	if ( $msg ) {
		delete_transient( 'trp_history_msg_' . get_current_user_id() );
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}
}
add_action( 'admin_notices', 'trp_history_notice' );

/* ----- Scripts and styles ----- */

/**
 * On the edit screen, the list, and the two pages.
 *
 * @param string $hook Admin page.
 */
function trp_history_admin_assets( $hook ) {
	$screen = get_current_screen();
	$ours   = ( $screen && 'trp_history' === $screen->post_type && in_array( $screen->base, array( 'post', 'edit' ), true ) ) || false !== strpos( (string) $hook, 'trp-history-' );
	if ( ! $ours ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'jquery-ui-sortable' );
	wp_register_style( 'trp-history-admin', false, array(), TRP_VERSION );
	wp_enqueue_style( 'trp-history-admin' );
	wp_add_inline_style( 'trp-history-admin', trp_history_admin_css() );
	wp_register_script( 'trp-history-admin', false, array( 'jquery', 'jquery-ui-sortable', 'media-views' ), TRP_VERSION, true );
	wp_enqueue_script( 'trp-history-admin' );
	wp_add_inline_script(
		'trp-history-admin',
		'var trpHistory = ' . wp_json_encode(
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'trp_history_ajax' ),
				'tagUrl'  => admin_url( 'admin.php?page=trp-history-tag' ),
				'choose'  => __( 'Choose files', 'troop_press' ),
				'add'     => __( 'Add', 'troop_press' ),
				'remove'  => __( 'Remove', 'troop_press' ),
				'making'  => __( 'Making items…', 'troop_press' ),
				'unknown' => __( 'Pick a name from the list.', 'troop_press' ),
			)
		) . ';' . trp_history_admin_js()
	);
}
add_action( 'admin_enqueue_scripts', 'trp_history_admin_assets' );

/** @return string */
function trp_history_admin_css() {
	return '.trp-hf-list{display:flex;flex-wrap:wrap;gap:10px;margin:6px 0 10px;padding:0;list-style:none}
.trp-hf-list li{position:relative;width:118px;margin:0;padding:6px;border:1px solid #dcdcde;border-radius:4px;background:#fff;cursor:move;text-align:center}
.trp-hf-list img{width:104px;height:104px;object-fit:cover;display:block;margin:0 auto 4px;background:#f0f0f1}
.trp-hf-name{display:block;font-size:11px;color:#50575e;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.trp-hf-x{position:absolute;top:2px;right:4px;font-size:18px;line-height:1;color:#b32d2e!important;text-decoration:none!important}
.trp-hp-chips{display:flex;flex-wrap:wrap;gap:6px;margin:4px 0 8px;padding:0;list-style:none}
.trp-hp-chips li{margin:0;padding:3px 6px 3px 10px;border-radius:14px;background:#f0f6fc;border:1px solid #c5d9ed;font-size:13px}
.trp-hp-x{margin-left:4px;font-size:16px;line-height:1;text-decoration:none!important;color:#50575e}
.trp-hp-q.is-bad{border-color:#d63638}
.trp-h-badge{display:inline-block;padding:1px 6px;border-radius:3px;background:#fcf0f1;color:#8a2424;font-size:11px}
.trp-h-grid td{vertical-align:top}.trp-h-grid .trp-hp-q{width:100%}.trp-h-grid input.widefat{min-width:0}
.trp-h-grid .trp-h-th img{width:72px;height:72px;object-fit:cover;border-radius:3px;background:#f0f0f1}';
}

/** @return string */
function trp_history_admin_js() {
	return <<<'JS'
( function ( $ ) {
	// People: pick a name from the list ("… #id") and it becomes a chip.
	function esc( s ) { var d = document.createElement( "div" ); d.textContent = s; return d.innerHTML; }
	function addPerson( box, q ) {
		var m = /#(\d+)$/.exec( q.value.trim() );
		if ( ! m ) { return false; }
		var id = m[1], name = box.getAttribute( "data-name" ), list = box.querySelector( ".trp-hp-chips" );
		if ( ! list.querySelector( 'input[value="' + id + '"]' ) ) {
			var li = document.createElement( "li" );
			li.innerHTML = esc( q.value.replace( / #\d+$/, "" ) ) + '<button type="button" class="button-link trp-hp-x" aria-label="' + esc( trpHistory.remove ) + '">×</button><input type="hidden" name="' + esc( name ) + '" value="' + id + '">';
			list.appendChild( li );
		}
		q.value = "";
		q.classList.remove( "is-bad" );
		return true;
	}
	document.addEventListener( "input", function ( e ) {
		var q = e.target.closest && e.target.closest( ".trp-hp-q" );
		if ( q ) { addPerson( q.closest( ".trp-hp" ), q ); }
	} );
	document.addEventListener( "keydown", function ( e ) {
		var q = e.target.closest && e.target.closest( ".trp-hp-q" );
		if ( q && "Enter" === e.key ) {
			e.preventDefault(); // Not the form: Enter only picks a name.
			if ( q.value.trim() && ! addPerson( q.closest( ".trp-hp" ), q ) ) { q.classList.add( "is-bad" ); q.title = trpHistory.unknown; }
		}
	} );
	document.addEventListener( "click", function ( e ) {
		var x = e.target.closest && e.target.closest( ".trp-hp-x, .trp-hf-x" );
		if ( x ) { e.preventDefault(); x.closest( "li" ).remove(); }
	} );

	// Files: add from the Media Library, drag to reorder.
	$( ".trp-hf-list" ).sortable( { items: "li", tolerance: "pointer" } );
	document.addEventListener( "click", function ( e ) {
		var btn = e.target.closest && e.target.closest( ".trp-hf-add" );
		if ( ! btn || ! window.wp || ! wp.media ) { return; }
		e.preventDefault();
		var box = btn.closest( ".trp-hf" ), list = box.querySelector( ".trp-hf-list" ), name = box.getAttribute( "data-name" );
		var frame = wp.media( { title: trpHistory.choose, button: { text: trpHistory.add }, multiple: "add" } );
		frame.on( "select", function () {
			frame.state().get( "selection" ).each( function ( m ) {
				var a = m.toJSON();
				if ( list.querySelector( 'input[value="' + a.id + '"]' ) ) { return; }
				var src = a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : ( "image" === a.type ? a.url : a.icon );
				var li = document.createElement( "li" );
				li.innerHTML = '<img src="' + esc( src ) + '" alt=""><span class="trp-hf-name" title="' + esc( a.filename ) + '">' + esc( a.filename ) + '</span><button type="button" class="button-link trp-hf-x" aria-label="' + esc( trpHistory.remove ) + '">×</button><input type="hidden" name="' + esc( name ) + '" value="' + a.id + '">';
				list.appendChild( li );
			} );
		} );
		frame.open();
	} );

	// Add many: one item per file chosen.
	var many = document.querySelector( ".trp-h-many" );
	if ( many ) {
		many.addEventListener( "click", function ( e ) {
			e.preventDefault();
			var frame = wp.media( { title: trpHistory.choose, button: { text: trpHistory.add }, multiple: "add" } );
			frame.on( "select", function () {
				var ids = frame.state().get( "selection" ).map( function ( m ) { return m.id; } );
				if ( ! ids.length ) { return; }
				var form = document.querySelector( ".trp-h-many-form" ), fd = new FormData( form );
				fd.append( "action", "trp_history_bulk_create" );
				fd.append( "_ajax_nonce", trpHistory.nonce );
				ids.forEach( function ( id ) { fd.append( "files[]", id ); } );
				many.disabled = true;
				document.querySelector( ".trp-h-many-status" ).textContent = trpHistory.making;
				fetch( trpHistory.ajax, { method: "POST", body: fd, credentials: "same-origin" } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
					if ( ! r || ! r.success ) { throw new Error( r && r.data ? r.data : "Error" ); }
					location.href = trpHistory.tagUrl + "&ids=" + r.data.ids.join( "," );
				} ).catch( function ( err ) { alert( err.message ); many.disabled = false; document.querySelector( ".trp-h-many-status" ).textContent = ""; } );
			} );
			frame.open();
		} );
	}
} )( jQuery );
JS;
}

/* ----- Add many ----- */

function trp_history_render_add_many() {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Add many history items', 'troop_press' ); ?></h1>
		<p><a href="<?php echo esc_url( trp_history_admin_url() ); ?>"><?php esc_html_e( '← Troop history', 'troop_press' ); ?></a></p>
		<p style="max-width:760px"><?php esc_html_e( 'Choose or upload a batch of scans and photos: each file becomes its own item, named from the file. You then tag them all on one screen (date, type, people). To put several files in one item (e.g. a two-page article), add them on that item\'s edit screen instead.', 'troop_press' ); ?></p>
		<form class="trp-h-many-form" onsubmit="return false">
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="trp-h-many-type"><?php esc_html_e( 'Type for all of them', 'troop_press' ); ?></label></th><td>
					<?php
					wp_dropdown_categories(
						array(
							'taxonomy'         => 'trp_history_type',
							'name'             => 'type',
							'id'               => 'trp-h-many-type',
							'show_option_none' => __( '— Set later —', 'troop_press' ),
							'option_none_value' => 0,
							'hide_empty'       => false,
						)
					);
					?>
				</td></tr>
				<tr><th scope="row"><label for="trp-h-many-date"><?php esc_html_e( 'Date for all of them', 'troop_press' ); ?></label></th><td>
					<input type="text" id="trp-h-many-date" name="date" placeholder="1946" class="regular-text">
					<p class="description"><?php esc_html_e( 'Optional: 1946, 1946-05 or 1946-05-17. Leave blank to set each one after.', 'troop_press' ); ?></p>
				</td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Leaders only', 'troop_press' ); ?></th><td>
					<label><input type="checkbox" name="restricted" value="1"> <?php esc_html_e( 'Only people with View or Edit for Troop history see them', 'troop_press' ); ?></label>
				</td></tr>
			</table>
			<p><button type="button" class="button button-primary button-hero trp-h-many"><?php esc_html_e( 'Choose files…', 'troop_press' ); ?></button> <span class="trp-h-many-status" aria-live="polite"></span></p>
		</form>
	</div>
	<?php
}

/** AJAX: make one item per file. */
function trp_history_ajax_bulk_create() {
	check_ajax_referer( 'trp_history_ajax' );
	if ( ! trp_history_can_edit() ) {
		wp_send_json_error( __( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	$files = isset( $_POST['files'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['files'] ) ) : array();
	$type  = isset( $_POST['type'] ) ? absint( $_POST['type'] ) : 0;
	$date  = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
	$ids   = array();
	foreach ( array_slice( array_unique( array_filter( $files ) ), 0, 200 ) as $fid ) {
		if ( 'attachment' !== get_post_type( $fid ) ) {
			continue;
		}
		$title = get_the_title( $fid );
		$id    = wp_insert_post(
			array(
				'post_type'   => 'trp_history',
				'post_status' => 'publish',
				'post_title'  => '' !== trim( $title ) ? $title : basename( (string) get_attached_file( $fid ) ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			continue;
		}
		trp_history_save_fields(
			$id,
			array(
				'date'       => $date,
				'restricted' => ! empty( $_POST['restricted'] ),
				'files'      => array( $fid ),
			)
		);
		if ( $type && term_exists( $type, 'trp_history_type' ) ) {
			wp_set_object_terms( $id, array( $type ), 'trp_history_type' );
		}
		$ids[] = (int) $id;
	}
	if ( ! $ids ) {
		wp_send_json_error( __( 'No items were made.', 'troop_press' ) );
	}
	wp_send_json_success( array( 'ids' => $ids ) );
}
add_action( 'wp_ajax_trp_history_bulk_create', 'trp_history_ajax_bulk_create' );

/* ----- Tag items (grid) ----- */

function trp_history_render_tag() {
	$ids = isset( $_GET['ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$all = ! empty( $_GET['all'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$q   = array(
		'post_type'      => 'trp_history',
		'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
		'posts_per_page' => 50,
		'orderby'        => 'ID',
		'order'          => 'DESC',
	);
	if ( $ids ) {
		$q['post__in'] = $ids;
		$q['orderby']  = 'post__in';
	}
	$posts = get_posts( $q );
	if ( ! $ids && ! $all ) {
		// Still to tag: no date, no type or no people.
		$posts = array_values(
			array_filter(
				$posts,
				function ( $p ) {
					return ! get_post_meta( $p->ID, '_trp_h_date', true ) || ! wp_get_object_terms( $p->ID, 'trp_history_type', array( 'fields' => 'ids' ) ) || ! trp_history_people_of( $p->ID );
				}
			)
		);
	}
	$types = get_terms(
		array(
			'taxonomy'   => 'trp_history_type',
			'hide_empty' => false,
		)
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Tag history items', 'troop_press' ); ?></h1>
		<p><a href="<?php echo esc_url( trp_history_admin_url() ); ?>"><?php esc_html_e( '← Troop history', 'troop_press' ); ?></a>
			· <?php echo $ids || $all ? '<a href="' . esc_url( admin_url( 'admin.php?page=trp-history-tag' ) ) . '">' . esc_html__( 'Show only items still to tag', 'troop_press' ) . '</a>' : '<a href="' . esc_url( admin_url( 'admin.php?page=trp-history-tag&all=1' ) ) . '">' . esc_html__( 'Show the 50 newest items', 'troop_press' ) . '</a>'; ?>
		</p>
		<?php if ( ! empty( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( /* translators: %d: items */ _n( '%d item saved.', '%d items saved.', absint( $_GET['saved'] ), 'troop_press' ), absint( $_GET['saved'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
		<?php endif; ?>
		<?php if ( ! $posts ) : ?>
			<p><?php esc_html_e( 'Nothing to tag: every item has a date, a type and people. (Items about no one in particular, like a troop photo, can be left without people.)', 'troop_press' ); ?></p>
		<?php else : ?>
			<p class="description" style="max-width:760px"><?php esc_html_e( 'Date: 1946, 1946-05 or 1946-05-17. People: type a name and pick from the list. Tags: separate with commas. Everything is saved with the button at the bottom.', 'troop_press' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="trp_history_tag_save">
				<input type="hidden" name="back" value="<?php echo esc_attr( $ids ? implode( ',', $ids ) : ( $all ? 'all' : '' ) ); ?>">
				<?php wp_nonce_field( 'trp_history_tag_save' ); ?>
				<table class="widefat striped trp-h-grid">
					<thead><tr>
						<th style="width:80px"></th>
						<th style="width:22%"><?php esc_html_e( 'Title', 'troop_press' ); ?></th>
						<th style="width:110px"><?php esc_html_e( 'Date', 'troop_press' ); ?></th>
						<th style="width:150px"><?php esc_html_e( 'Type', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'People', 'troop_press' ); ?></th>
						<th style="width:15%"><?php esc_html_e( 'Tags', 'troop_press' ); ?></th>
						<th style="width:70px"><?php esc_html_e( 'Leaders only', 'troop_press' ); ?></th>
					</tr></thead>
					<tbody>
					<?php
					foreach ( $posts as $p ) :
						$it   = trp_history_item( $p );
						$tid  = wp_get_object_terms( $p->ID, 'trp_history_type', array( 'fields' => 'ids' ) );
						$tid  = $tid && ! is_wp_error( $tid ) ? (int) $tid[0] : 0;
						$name = 'rows[' . (int) $p->ID . ']';
						$src  = trp_history_thumb( $p->ID, 'thumbnail' );
						?>
						<tr>
							<td class="trp-h-th">
								<?php if ( $src ) : ?>
									<img src="<?php echo esc_url( $src ); ?>" alt="">
								<?php endif; ?>
								<br><a href="<?php echo esc_url( get_edit_post_link( $p->ID ) ); ?>"><?php esc_html_e( 'Edit', 'troop_press' ); ?></a>
							</td>
							<td><input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[title]" value="<?php echo esc_attr( $it['title'] ); ?>" maxlength="200"></td>
							<td><input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[date]" value="<?php echo esc_attr( trp_history_date_input( $it['date'], $it['precision'] ) ); ?>" placeholder="1946"></td>
							<td>
								<select name="<?php echo esc_attr( $name ); ?>[type]" class="widefat">
									<option value="0"><?php esc_html_e( '—', 'troop_press' ); ?></option>
									<?php foreach ( is_wp_error( $types ) ? array() : $types as $t ) : ?>
										<option value="<?php echo (int) $t->term_id; ?>" <?php selected( $tid, (int) $t->term_id ); ?>><?php echo esc_html( $t->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td><?php trp_history_people_field( $name . '[people][]', wp_list_pluck( $it['people'], 'id' ) ); ?><input type="hidden" name="<?php echo esc_attr( $name ); ?>[people_sent]" value="1"></td>
							<td><input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[tags]" value="<?php echo esc_attr( implode( ', ', $it['tags'] ) ); ?>"></td>
							<td style="text-align:center"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[restricted]" value="1" <?php checked( $it['restricted'] ); ?> aria-label="<?php esc_attr_e( 'Leaders only', 'troop_press' ); ?>"></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button( __( 'Save all', 'troop_press' ) ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

/** Save the grid. */
function trp_history_handle_tag_save() {
	if ( ! trp_history_can_edit() || ! check_admin_referer( 'trp_history_tag_save' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ) );
	}
	$rows  = isset( $_POST['rows'] ) ? (array) wp_unslash( $_POST['rows'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized below.
	$saved = 0;
	foreach ( $rows as $id => $r ) {
		$id = absint( $id );
		if ( ! $id || 'trp_history' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || ! is_array( $r ) ) {
			continue;
		}
		$title = isset( $r['title'] ) ? mb_substr( sanitize_text_field( $r['title'] ), 0, 200 ) : '';
		if ( '' !== $title && get_the_title( $id ) !== $title ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => $title,
				)
			);
		}
		trp_history_save_fields(
			$id,
			array(
				'date'       => isset( $r['date'] ) ? (string) $r['date'] : null,
				'restricted' => ! empty( $r['restricted'] ),
				'people'     => isset( $r['people'] ) ? (array) $r['people'] : array(),
			)
		);
		$type = isset( $r['type'] ) ? absint( $r['type'] ) : 0;
		wp_set_object_terms( $id, $type && term_exists( $type, 'trp_history_type' ) ? array( $type ) : array(), 'trp_history_type' );
		$tags = isset( $r['tags'] ) ? array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $r['tags'] ) ) ) ) : array();
		wp_set_object_terms( $id, $tags, 'trp_history_tag' );
		++$saved;
	}
	$back = isset( $_POST['back'] ) ? sanitize_text_field( wp_unslash( $_POST['back'] ) ) : '';
	$args = array(
		'page'  => 'trp-history-tag',
		'saved' => $saved,
	);
	if ( 'all' === $back ) {
		$args['all'] = 1;
	} elseif ( '' !== $back ) {
		$args['ids'] = $back;
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_post_trp_history_tag_save', 'trp_history_handle_tag_save' );

/* ----- On profiles and Eagle Tracker records ----- */

/**
 * The items about one roster person, as a small table.
 *
 * @param int $roster_id Roster ID.
 * @return string
 */
function trp_history_admin_list( $roster_id ) {
	$ids  = trp_history_items_for( $roster_id, true );
	$edit = trp_history_can_edit();
	$h    = '';
	if ( $ids ) {
		$h .= '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'troop_press' ) . '</th><th>' . esc_html__( 'Item', 'troop_press' ) . '</th><th>' . esc_html__( 'Type', 'troop_press' ) . '</th></tr></thead><tbody>';
		foreach ( $ids as $id ) {
			$it    = trp_history_item( $id );
			$title = esc_html( $it['title'] ) . ( $it['restricted'] ? ' <span class="trp-h-badge" style="display:inline-block;padding:1px 6px;border-radius:3px;background:#fcf0f1;color:#8a2424;font-size:11px">' . esc_html__( 'Leaders only', 'troop_press' ) . '</span>' : '' );
			$h    .= '<tr><td>' . esc_html( trp_history_date_label( $it['date'], $it['precision'] ) ) . '</td><td>' . ( $edit ? '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . $title . '</a>' : $title ) . '</td><td>' . esc_html( implode( ', ', $it['types'] ) ) . '</td></tr>';
		}
		$h .= '</tbody></table>';
	} else {
		$h .= '<p class="description">' . esc_html__( 'No history items yet.', 'troop_press' ) . '</p>';
	}
	$links = array();
	if ( $edit ) {
		$links[] = '<a href="' . esc_url( admin_url( 'post-new.php?post_type=trp_history&trp_person=' . (int) $roster_id ) ) . '">' . esc_html__( 'Add a history item about them', 'troop_press' ) . '</a>';
	}
	$page = trp_history_page_url();
	if ( $page && $ids ) {
		$links[] = '<a href="' . esc_url( add_query_arg( 'person', (int) $roster_id, $page ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See them on the history page', 'troop_press' ) . '</a>';
	}
	return $h . ( $links ? '<p>' . implode( ' · ', $links ) . '</p>' : '' );
}

/**
 * History card on the roster profile, for people who can see history items.
 *
 * @param array $person Roster row.
 */
function trp_history_profile_card( $person ) {
	if ( ! trp_history_can_view_restricted() && ! trp_history_can_edit() ) {
		return;
	}
	echo '<section class="trp-profile-card"><h2>' . esc_html__( 'Troop history', 'troop_press' ) . '</h2>' . trp_history_admin_list( (int) $person['id'] ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
}
add_action( 'trp_profile_sections', 'trp_history_profile_card' );
