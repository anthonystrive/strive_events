<?php
namespace GS_Product_Configurator\Abstracts;

defined( 'ABSPATH' ) || die();

/**
 * Abstract class used for wrapping WooCommerce objects such as the WooCommerce cart item and order items.
 *
 * Useful for adding additional methods for pulling data from attached entries.
 *
 * @template O
 * @phpstan-consistent-constructor
 */
abstract class WC_Object_Wrapper {

	/**
	 * @var O $_object
	 */
	protected $_object;

	/**
	 * @var array<string|int, static> Runtime cache for instances of this class to avoid multiple instantiations of the wrapper.
	 */
	static protected $_runtime_cache = [];

	/**
	 * @param O $object
	 *
	 * It's recommended to extend __construct and perform any operations on the underlying object here if needed.
	 */
	public function __construct( $object ) {
		$this->_object = $object;
	}

	/**
	 * Static method for creating a new instance or returning an existing.
	 *
	 * @param O $object
	 *
	 * @return static
	 */
	public static function from( $object ) {
		$cache_key = static::get_cache_key( $object );

		if ( $cache_key === null ) {
			return new static( $object );
		}

		if ( isset( static::$_runtime_cache[ $cache_key ] ) ) {
			return static::$_runtime_cache[ $cache_key ];
		}

		static::$_runtime_cache[ $cache_key ] = new static( $object );

		return static::$_runtime_cache[ $cache_key ];
	}

	/**
	 * Gets the runtime cache key for the object.
	 *
	 * @param O $object
	 *
	 * @return int|string|null Cache key or null to prevent caching.
	 */
	static function get_cache_key( $object ) {
		return null;
	}

	/**
	 * Gets the runtime cache for the instance object.
	 *
	 * @return int|string|null Cache key or null to prevent caching.
	 */
	public function cache_key() {
		return static::get_cache_key( $this->_object );
	}

	/**
	 * Return the underlying wrapped object.
	 *
	 * @return O
	 */
	public function get() {
		return $this->_object;
	}

	/**
	 * Gets the item name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->_object->get_name();
	}
}
