<?php
/**
 * One "Show more details" button per list-table row.
 *
 * @package WB_Ads_Rotator_With_Split_Test
 * @since   3.2.0
 */

namespace WBAM\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * WP_List_Table::row_actions() prints the mobile "Show more details" toggle,
 * and handle_row_actions() prints another for the primary column. A table
 * whose primary column calls row_actions() itself showed the button twice
 * (matrix: Email Captures, Submissions, Campaigns). Use in any WP_List_Table
 * subclass: core's toggle is added only when the primary column did not
 * already print row actions.
 */
trait Trait_Single_Row_Toggle {

	/**
	 * Whether the column being rendered printed row actions.
	 *
	 * @var bool
	 */
	private $wbam_row_actions_printed = false;

	/**
	 * Row actions, noting that they (and their toggle) were printed.
	 *
	 * @param string[] $actions        Actions.
	 * @param bool     $always_visible Always visible.
	 * @return string
	 */
	protected function row_actions( $actions, $always_visible = false ) {
		$html = parent::row_actions( $actions, $always_visible );
		if ( '' !== $html ) {
			$this->wbam_row_actions_printed = true;
		}
		return $html;
	}

	/**
	 * Core's toggle for the primary column, unless that column already has one.
	 *
	 * @param object|array<string, mixed> $item        Row item.
	 * @param string       $column_name Column.
	 * @param string       $primary     Primary column.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		$printed                        = $this->wbam_row_actions_printed;
		$this->wbam_row_actions_printed = false;
		if ( $column_name !== $primary || $printed ) {
			return '';
		}
		return parent::handle_row_actions( $item, $column_name, $primary );
	}
}
