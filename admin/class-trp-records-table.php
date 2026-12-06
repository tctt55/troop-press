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
		return $this->has_bulk() ? array( 'delete' => __( 'Delete', 'troop_press' ) ) : array();
	}

	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="ids[]" value="%d" />', (int) $item['id'] );
	}

	protected function column_default( $item, $column_name ) {
		$html = trp_admin_render_cell( $this->entity, $item, $column_name );

		if ( $column_name === $this->entity['list']['primary'] ) {
			$html = sprintf(
				'<strong><a class="row-title" href="%s">%s</a></strong>',
				esc_url( trp_admin_url( $this->key, array( 'action' => 'edit', 'id' => (int) $item['id'] ) ) ),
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
		$actions = array(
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
		return $this->row_actions( $actions );
	}

	/**
	 * Rows can get a class from the entity's 'row_class' callback (e.g. greyed-out inactive people).
	 *
	 * @param array $item Row.
	 */
	public function single_row( $item ) {
		$class = ! empty( $this->entity['list']['row_class'] ) && is_callable( $this->entity['list']['row_class'] ) ? (string) call_user_func( $this->entity['list']['row_class'], $item ) : '';
		echo '<tr' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>';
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

	public function prepare_items() {
		global $wpdb;

		$list     = $this->entity['list'];
		$per_page = $this->get_items_per_page( 'trp_' . $this->key . '_per_page', 50 );
		$offset   = ( $this->get_pagenum() - 1 ) * $per_page;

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

		// Sorting: only columns named in the definition are accepted.
		list( $orderby, $order ) = $list['default'];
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
