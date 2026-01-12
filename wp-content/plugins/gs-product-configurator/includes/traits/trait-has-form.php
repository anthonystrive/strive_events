<?php
namespace GS_Product_Configurator\Traits;

defined( 'ABSPATH' ) || die();

/**
 * Trait to be used with WC_Object_Wrapper to add methods for retrieving the attached Gravity Forms form.
 */
trait Has_Form {
	protected $_object;

	/**
	 * Get object's form ID.
	 *
	 * @return int|null
	 */
	public function get_form_id() {
		/** @var int|null */
		return rgar( $this->_object, \GS_Product_Configurator::ITEM_GF_FORM_ID );
	}

	/**
	 * Get object's form.
	 *
	 * @return GFForm|null
	 */
	public function get_form() {
		$form_id = $this->get_form_id();

		if ( $form_id ) {
			$form = \GFAPI::get_form( $form_id );
		}

		if ( empty( $form ) ) {
			return null;
		}

		/** @var GFForm */
		return $form;
	}
}
