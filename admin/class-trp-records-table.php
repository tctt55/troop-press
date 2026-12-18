<?php
/**
 * Generic list screen for one TroopPress table, driven by an entity
 * definition from trp_admin_entities().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class TRP_Records_Table extends WP_List_Table {

	/** @var string */
	private $key;

	/** @var array */
	private $entity;

	public function __construct( $key, $entity ) {
		$this->key    = $key;
		$this->entity = $entity;

		parent::__construct(
			array(
				'singular' => 'trp_' . $key . '_item',
				'plural'   => 'trp_' . $key, // Bulk action nonce is "bulk-trp_{$key}".
				'ajax'     => false,
			)
		);
	}

	/** Bulk actions (and the select checkbox column) unless the entity sets 'bulk' => false. */
	private function has_bulk() {
		return ! isset( $this->entity['list']['bulk'] ) || false !== $this->entity['list']['bulk'];
	}

	public function get_columns() {
		$columns = $this->entity['list']['columns'];
		return $this->has_bulk() ? array( 'cb' => '<input type="checkbox" />' ) + $columns : $columns;
	}

	protected function get_sortable_columns() {
		$sortable = array();
		foreach ( array_keys( $this->entity['list']['sortable'] ) as $column ) {
			$sortable[ $column ] = array( $column, false );
		}
		return $sortable;
	}

	protected function get_primary_column_name() {
		return $this->entity['list']['primary'];
	}

	protected function get_bulk_actions() {
		if ( ! $this->has_bulk() ) {
			return array();
		}
		// Extra actions from the entity (e.g. the roster's Merge), handled in trp_admin_load_page().
		$extra = isset( $this->entity['list']['bulk_actions'] ) ? (array) $this->entity['list']['bulk_actions'] : array();
		return $extra + array( 'delete' => __( 'Delete', 'troop_press' ) );
	}

	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="ids[]" value="%d" />', (int) $item['id'] );
	}

	protected function column_default( $item, $column_name ) {
		$html = trp_admin_render_cell( $this->entity, $item, $column_name );

		// The primary column, plus any in 'link_columns' (e.g. last name beside first name), links to the record.
		$links = isset( $this->entity['list']['link_columns'] ) ? (array) $this->entity['list']['link_columns'] : array();
		if ( $column_name === $this->entity['list']['primary'] || in_array( $column_name, $links, true ) ) {
			// Phones show only the primary column, so it also carries 'mobile_with' (the roster's last name).
			if ( $column_name === $this->entity['list']['primary'] && ! empty( $this->entity['list']['mobile_with'] ) ) {
				foreach ( (array) $this->entity['list']['mobile_with'] as $extra ) {
					$html .= '<span class="trp-mobile-only"> ' . trp_admin_render_cell( $this->entity, $item, $extra ) . '</span>';
				}
			}
			$html = sprintf(
				'<strong><a class="row-title" href="%s">%s</a></strong>',
				// To the record's view page when it has one (e.g. a person's profile), else Edit.
				esc_url( trp_admin_url( $this->key, array( 'action' => empty( $this->entity['view_cb'] ) ? 'edit' : 'view', 'id' => (int) $item['id'] ) ) ),
				$html
			);
		}
		return $html;
	}

	protected function handle_row_actions( $item, $column_name, $primary ) {
		if ( $column_name !== $primary ) {
			return '';
		}

		$id      = (int) $item['id'];
		$actions = array();
		if ( ! empty( $this->entity['view_cb'] ) ) {
			$actions['view'] = sprintf( '<a href="%s">%s</a>', esc_url( trp_admin_url( $this->key, array( 'action' => 'view', 'id' => $id ) ) ), esc_html__( 'View', 'troop_press' ) );
		}
		$actions += array(
			'edit'   => sprintf(
				'<a href="%s">%s</a>',
				esc_url( trp_admin_url( $this->key, array( 'action' => 'edit', 'id' => $id ) ) ),
				esc_html( isset( $this->entity['edit_label'] ) ? $this->entity['edit_label'] : __( 'Edit', 'troop_press' ) )
			),
			'delete' => sprintf(
				'<a href="%s" class="submitdelete" onclick="return confirm(\'%s\');">%s</a>',
				esc_url( trp_admin_delete_url( $this->key, $id ) ),
				esc_js( __( 'Delete this record permanently?', 'troop_press' ) ),
				esc_html__( 'Delete', 'troop_press' )
			),
		);
		// The entity can change the links (e.g. events: View the public page, Attendance).
		if ( ! empty( $this->entity['list']['row_actions_cb'] ) && is_callable( $this->entity['list']['row_actions_cb'] ) ) {
			$actions = (array) call_user_func( $this->entity['list']['row_actions_cb'], $actions, $item );
		}
		return $this->row_actions( $actions );
	}

	/**
	 * Rows can get a class from the entity's 'row_class' callback (e.g. greyed-out inactive people).
	 *
	 * @param array $item Row.
	 */
	public function single_row( $item ) {
		$class = ! empty( $this->entity['list']['row_class'] ) && is_callable( $this->entity['list']['row_class'] ) ? (string) call_user_func( $this->entity['list']['row_class'], $item ) : '';
		// Lists that can be put in order by dragging (list 'drag_order') need each row's ID.
		$id = ! empty( $this->entity['list']['drag_order'] ) && isset( $item['id'] ) ? ' data-id="' . (int) $item['id'] . '"' : '';
		echo '<tr' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . $id . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- integer.
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	public function no_items() {
		esc_html_e( 'No records found.', 'troop_press' );
	}

	/**
	 * Filter dropdowns above the table.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which || empty( $this->entity['list']['filters'] ) ) {
			return;
		}

		echo '<div class="alignleft actions">';
		foreach ( array_keys( $this->entity['list']['filters'] ) as $name ) {
			// A filter on a column that is not on the edit form is described in 'filter_fields'.
			$field   = isset( $this->entity['filter_fields'][ $name ] ) ? $this->entity['filter_fields'][ $name ] : $this->entity['fields'][ $name ];
			$current = trp_admin_filter_value( $name, $this->entity );
			$param   = 'filter_' . $name;

			printf( '<label class="screen-reader-text" for="%1$s">%2$s</label>', esc_attr( $param ), esc_html( $field['label'] ) );
			printf( '<select name="%1$s" id="%1$s">', esc_attr( $param ) );
			/* translators: %s: field label, e.g. "Status" */
			printf( '<option value="">%s</option>', esc_html( sprintf( __( 'All: %s', 'troop_press' ), $field['label'] ) ) );
			foreach ( trp_admin_field_options( $field ) as $value => $label ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $value ),
					selected( (string) $value, $current, false ),
					esc_html( $label )
				);
			}
			echo '</select>';
		}
		submit_button( __( 'Filter', 'troop_press' ), '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * Status tabs above the list, from the entity's list 'views':
	 * key => array( label, values ); the column is 'views_column'. An empty
	 * values list means all. The first view is the default.
	 *
	 * @return string The current view key ('' if the entity has none).
	 */
	public function current_view() {
		$views = isset( $this->entity['list']['views'] ) ? $this->entity['list']['views'] : array();
		if ( ! $views ) {
			return '';
		}
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// A new search looks through everything (the "All" tab), whichever tab it
		// was typed on; clicking a tab afterwards narrows it down.
		if ( $this->is_new_search() && '' !== $this->all_view() ) {
			return $this->all_view();
		}
		return isset( $views[ $view ] ) ? $view : (string) key( $views );
	}

	/**
	 * The tab that shows every record (its values list is empty), or ''.
	 *
	 * @return string
	 */
	public function all_view() {
		foreach ( (array) ( isset( $this->entity['list']['views'] ) ? $this->entity['list']['views'] : array() ) as $key => $view ) {
			if ( empty( $view[1] ) ) {
				return (string) $key;
			}
		}
		return '';
	}

	/**
	 * Was a new search just typed? The list form sends the search it was
	 * showing as "searched"; a different search box value is a new search.
	 * (Tab links leave "searched" out, so a tab click keeps its tab.)
	 *
	 * @return bool
	 */
	public function is_new_search() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
		if ( '' === $search ) {
			return false;
		}
		if ( ! isset( $_GET['searched'] ) ) {
			return ! isset( $_GET['view'] ); // A search link with no tab chosen: everyone.
		}
		$before = trim( sanitize_text_field( wp_unslash( $_GET['searched'] ) ) );
		// phpcs:enable
		return $search !== $before;
	}

	protected function get_views() {
		global $wpdb;
		$views = isset( $this->entity['list']['views'] ) ? $this->entity['list']['views'] : array();
		if ( ! $views ) {
			return array();
		}
		// Counts follow the other filters and the search, not the tab.
		list( $where_sql, $args ) = $this->build_where( false );
		$column = $this->entity['list']['views_column'];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$sql    = "SELECT {$column} AS v, COUNT(*) AS n FROM {$this->entity['list']['from']} WHERE {$where_sql} GROUP BY {$column}";
		$counts = wp_list_pluck( $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A ), 'n', 'v' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$current = $this->current_view();
		// $base    = remove_query_arg( array( 'view', 'paged', 'trp_saved', 'trp_deleted', 'trp_blocked', 'trp_locked' ) );
		$base    = remove_query_arg( array( 'view', 'paged', 'trp_saved', 'trp_deleted', 'trp_blocked', 'trp_locked', 'searched' ) ); // A tab click narrows the search.
		$links   = array();
		foreach ( $views as $key => $view ) {
			$n = 0;
			foreach ( $counts as $value => $count ) {
				if ( ! $view[1] || in_array( (string) $value, $view[1], true ) ) {
					$n += (int) $count;
				}
			}
			$links[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'view', $key, $base ) ),
				$key === $current ? ' class="current" aria-current="page"' : '',
				esc_html( $view[0] ),
				$n
			);
		}
		return $links;
	}

	/**
	 * WHERE clause for the search, filters and (optionally) the current view.
	 *
	 * @param bool $with_view Include the status tab.
	 * @return array SQL, args.
	 */
	private function build_where( $with_view = true ) {
		global $wpdb;
		$list  = $this->entity['list'];
		$where = array( '1=1' );
		$args  = array();

		$search = isset( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $search && ! empty( $list['search'] ) ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$parts = array();
			foreach ( $list['search'] as $column ) {
				$parts[] = "{$column} LIKE %s";
				$args[]  = $like;
			}
			$where[] = '(' . implode( ' OR ', $parts ) . ')';
		}
		foreach ( (array) ( isset( $list['filters'] ) ? $list['filters'] : array() ) as $name => $column ) {
			$value = trp_admin_filter_value( $name, $this->entity );
			if ( '' !== $value && $column instanceof Closure ) {
				$where[] = call_user_func( $column, $value ); // A filter with its own (prepared) SQL, e.g. assignments held in a term.
			} elseif ( '' !== $value ) {
				$where[] = "{$column} = %s";
				$args[]  = $value;
			}
		}
		$view = $with_view ? $this->current_view() : '';
		if ( '' !== $view && $list['views'][ $view ][1] ) {
			$values  = $list['views'][ $view ][1];
			$where[] = $list['views_column'] . ' IN (' . implode( ',', array_fill( 0, count( $values ), '%s' ) ) . ')';
			$args    = array_merge( $args, $values );
		}
		return array( implode( ' AND ', $where ), $args );
	}

	/**
	 * ORDER BY parts for the requested sort. Only columns named in the
	 * definition are accepted.
	 *
	 * @return string[]
	 */
	private function order_by() {
		$list = $this->entity['list'];
		list( $orderby, $order ) = $list['default'];
		// A tab can have its own default sort (e.g. upcoming events soonest first).
		$view = $this->current_view();
		if ( '' !== $view && isset( $list['view_sort'][ $view ] ) ) {
			list( $orderby, $order ) = $list['view_sort'][ $view ];
		}
		if ( isset( $_REQUEST['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$requested = sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $list['sortable'][ $requested ] ) ) {
				$orderby = $requested;
			}
		}
		if ( isset( $_REQUEST['order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$order = 'desc' === strtolower( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) ? 'desc' : 'asc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$dir      = 'desc' === $order ? 'DESC' : 'ASC';
		$order_by = array();
		foreach ( $list['sortable'][ $orderby ] as $expr ) {
			$order_by[] = "{$expr} {$dir}";
		}
		if ( ! empty( $list['tiebreak'] ) ) {
			$order_by[] = $list['tiebreak'];
		}
		return $order_by;
	}

	/**
	 * IDs of every record in the list as currently searched, filtered, tabbed
	 * and sorted (all pages), e.g. for Previous / Next on a record screen.
	 * The id column is taken from the first table in 'from' (its alias, if any).
	 *
	 * @return int[]
	 */
	public function all_ids() {
		global $wpdb;
		$list = $this->entity['list'];
		list( $where_sql, $args ) = $this->build_where();
		$alias = preg_match( '/^\s*\S+\s+(?!LEFT\b|JOIN\b|INNER\b)(\w+)/i', $list['from'], $m ) ? $m[1] . '.' : '';
		$sql   = "SELECT {$alias}id FROM {$list['from']} WHERE {$where_sql} ORDER BY " . implode( ', ', $this->order_by() );
		return array_map( 'intval', $wpdb->get_col( $args ? $wpdb->prepare( $sql, $args ) : $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function prepare_items() {
		global $wpdb;

		$list     = $this->entity['list'];
		$per_page = $this->get_items_per_page( 'trp_' . $this->key . '_per_page', 50 );
		$offset   = ( $this->get_pagenum() - 1 ) * $per_page;

		list( $where_sql, $args ) = $this->build_where();
		$where = array( $where_sql ); // Replaced below: search/filters/view are in build_where().
		// phpcs:disable Squiz.PHP.CommentedOutCode.Found
		/*
		$where = array( '1=1' );
		$args  = array();

		// Search.
		$search = isset( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $search && ! empty( $list['search'] ) ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$parts = array();
			foreach ( $list['search'] as $column ) {
				$parts[] = "{$column} LIKE %s";
				$args[]  = $like;
			}
			$where[] = '(' . implode( ' OR ', $parts ) . ')';
		}

		// Filters.
		foreach ( (array) ( isset( $list['filters'] ) ? $list['filters'] : array() ) as $name => $column ) {
			$value = trp_admin_filter_value( $name, $this->entity );
			if ( '' !== $value ) {
				$where[] = "{$column} = %s";
				$args[]  = $value;
			}
		}
		*/
		// phpcs:enable

		// Sorting moved to order_by() so all_ids() uses the same order.
		// phpcs:disable Squiz.PHP.CommentedOutCode.Found
		/*
		list( $orderby, $order ) = $list['default'];
		if ( isset( $_REQUEST['orderby'] ) ) {
			$requested = sanitize_key( wp_unslash( $_REQUEST['orderby'] ) );
			if ( isset( $list['sortable'][ $requested ] ) ) {
				$orderby = $requested;
			}
		}
		if ( isset( $_REQUEST['order'] ) ) {
			$order = 'desc' === strtolower( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) ? 'desc' : 'asc';
		}
		$dir      = 'desc' === $order ? 'DESC' : 'ASC';
		$order_by = array();
		foreach ( $list['sortable'][ $orderby ] as $expr ) {
			$order_by[] = "{$expr} {$dir}";
		}
		if ( ! empty( $list['tiebreak'] ) ) {
			$order_by[] = $list['tiebreak'];
		}
		*/
		// phpcs:enable
		$order_by = $this->order_by();

		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table/column names come from the entity definition; values are prepared.
		$count_sql = "SELECT COUNT(*) FROM {$list['from']} WHERE {$where_sql}";
		$total     = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count_sql, $args ) : $count_sql );

		$rows_sql    = "SELECT {$list['select']} FROM {$list['from']} WHERE {$where_sql} ORDER BY " . implode( ', ', $order_by ) . ' LIMIT %d OFFSET %d';
		$this->items = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $args, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), $this->get_primary_column_name() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
	}
}
