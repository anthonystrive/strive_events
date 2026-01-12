<?php
namespace GS_Product_Configurator\Traits;

defined( 'ABSPATH' ) || die();

/**
 * Trait to be used with WC_Object_Wrapper to add methods for retrieving the attached Gravity Forms entry.
 */
trait Has_Entry {
	protected $_object;

	/**
	 * Get object's entry ID.
	 *
	 * If there are multiple entries for the object due to multiple quantity, then the first entry is returned.
	 *
	 * @return int|null
	 */
	public function get_entry_id() {
		/** @var int[]|null */
		$entry_ids = $this->get_entry_ids();

		if ( ! $entry_ids ) {
			return null;
		}

		return $entry_ids[0];
	}

	/**
	 * Get object's entry IDs.
	 *
	 * @return int[]
	 */
	public function get_entry_ids() {
		/** @var int[]|null */
		$entry_ids = rgar( $this->_object, \GS_Product_Configurator::ITEM_GF_ENTRY_IDS );

		if ( empty( $entry_ids ) || ! is_array( $entry_ids ) ) {
			return [];
		}

		return $entry_ids;
	}

	/**
	 * Get object's entry.
	 *
	 * If there are multiple entries for the object due to multiple quantity, then the first entry is returned.
	 *
	 * @return GFEntry|null
	 */
	public function get_entry() {
		$entry_id = $this->get_entry_id();

		if ( ! $entry_id ) {
			return null;
		}

		/**
		 * @var GFEntry|\WP_Error
		 */
		$entry = \GFAPI::get_entry( $entry_id );

		if ( is_wp_error( $entry ) ) {
			return null;
		}

		return $entry;
	}


	/**
	 * Get object's entries.
	 *
	 * @return GFEntry[]
	 */
	public function get_entries() {
		$entry_ids = $this->get_entry_ids();

		if ( ! $entry_ids ) {
			return [];
		}

		$entries = [];

		foreach ( $entry_ids as $entry_id ) {
			/**
			 * @var GFEntry|\WP_Error
			 */
			$entry = \GFAPI::get_entry( $entry_id );

			if ( is_wp_error( $entry ) ) {
				continue;
			}

			$entries[] = $entry;
		}

		return $entries;
	}

	/**
	 * Ensures all entries associated with the object exist.
	 *
	 * @param string|null $payment_status Payment status to check for if provided.
	 *
	 * @return bool
	 */
	public function all_entries_exist( $payment_status = null ) {
		$entry_ids = $this->get_entry_ids();

		if ( empty( $entry_ids ) ) {
			return false;
		}

		foreach ( $entry_ids as $entry_id ) {
			if ( ! $this->entry_exists( $entry_id, $payment_status ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Ensures an entry exists and is not trashed in a lightweight query.
	 *
	 * Based on GFFormsModel::entry_exists() and GFFormsModel::id_exists_in_table().
	 *
	 * @see GFFormsModel::entry_exists()
	 * @see GFFormsModel::id_exists_in_table()
	 *
	 * @param int         $id      Entry ID to check for.
	 * @param string|null $payment_status Payment status to check for if provided.
	 **
	 * @return boolean
	 */
	public function entry_exists( $id, $payment_status = null ) {
		$table = \GFFormsModel::get_entry_table_name();

		$id = intval( $id );
		if ( $id <= 0 ) {
			return false;
		}

		global $wpdb;

		if ( $payment_status ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$result = intval( $wpdb->get_var( $wpdb->prepare( "SELECT count(id) FROM {$table} WHERE id = %d AND status != 'trash' AND payment_status = %s", $id, $payment_status ) ) );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$result = intval( $wpdb->get_var( $wpdb->prepare( "SELECT count(id) FROM {$table} WHERE id = %d AND status != 'trash'", $id ) ) );
		}

		return $result > 0;
	}
}
