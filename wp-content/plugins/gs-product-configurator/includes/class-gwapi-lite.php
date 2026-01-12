<?php

namespace GS_Product_Configurator;

use GS_Product_Configurator;

if ( ! defined( 'GW_DOMAIN' ) ) {
	define( 'GW_DOMAIN', 'gravitywiz.com' );
}

if ( ! defined( 'GW_PROTOCOL' ) ) {
	define( 'GW_PROTOCOL', 'https' );
}

if ( ! defined( 'GW_URL' ) ) {
	define( 'GW_URL', GW_PROTOCOL . '://' . GW_DOMAIN );
}

if ( ! defined( 'GSPC_GWAPI_URL' ) ) {
	define( 'GSPC_GWAPI_URL', GW_URL . '/gwapi/v3/' );
}

/**
 * Lite-version of GWAPI specifically for Gravity Shop.
 *
 * Interface for interacting with GravityWiz.com
 *
 * This class is responsible for:
 *
 * * Validating licenses
 * * Updating plugins
 * * Pulling plugin WP Plugin Info
 *
 * @version 3.0
 */
class GWAPI_Lite {

	/**
	 * @var int API version to help reduce conflicts between cache and what the remote API is serving.
	 */
	private $api_version = 3;

	/**
	 * @var string Slug of the plugin.
	 */
	private $slug;

	/**
	 * @var string Main file of the plugin.
	 */
	private $plugin_file;

	/**
	 * @var string Name of the plugin.
	 */
	private $product_name;

	/**
	 * @var string Prefixed used for things like transients, etc.
	 */
	private $prefix;

	/**
	 * @var mixed[] Plugin update data used by WordPress.
	 */
	private $_product_update_data = null;

	const TRANSIENT_EXPIRATION = 43200; //60 * 60 * 12 = 12 hours

	/**
	 * @param array{
	 *   plugin_file: string,
	 *   item_name: string,
	 *   prefix: string,
	 * } $args
	 *
	 * @return void
	 */
	function __construct( $args ) {

		/** @var string $plugin_file */
		$plugin_file = null;

		/** @var string $item_name */
		$item_name = null;

		/** @var string $prefix */
		$prefix = null;

		$parsed_args = wp_parse_args( $args );

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		extract( $parsed_args );

		$this->slug         = basename( $plugin_file, '.php' );
		$this->plugin_file  = $plugin_file;
		$this->product_name = $item_name;
		$this->prefix       = $prefix;

		$this->hook();

	}

	/**
	 * Adds various hooks to wire up to the WordPress updater.
	 *
	 * @return void
	 */
	private function hook() {

		add_filter( 'pre_set_site_transient_update_plugins', [ $this, 'pre_set_site_transient_update_plugins_filter' ], 99999 );
		add_filter( 'plugins_api', [ $this, 'products_plugins_api_filter' ], 100, 3 );
		add_filter( 'http_request_host_is_external', [ $this, 'allow_gwiz_external_redirects' ], 15, 3 );

		/**
		 * There is a conflict with the gravityperks plugin that needs to be addressed where it will replace the
		 * variables, such as %LICENSE_ID%. To work around the issue, we're just running this filter slightly earlier
		 * until the issue is address in the gravityperks plugin.
		 */
		add_filter( 'upgrader_package_options', [ $this, 'upgrader_package_options_filter' ], 9 );

	}

	/**
	 * Makes a request to GWAPI using wp_remote_post() or wp_remote_get().
	 *
	 * @param array{
	 *   action: string,
	 *   api_params?: array<string, mixed>,
	 *   callback?: callable(mixed): mixed,
	 *   method?: string,
	 *   cache?: boolean,
	 *   flush?: boolean,
	 *   transient?: string,
	 *   cache_expiration?: int,
	 *   output?: string,
	 * } $args
	 *
	 * @return mixed|\WP_Error
	 */
	private function request( $args ) {

		/**
		 * @var string $action
		 */
		$action = null;

		/**
		 * @var array<string, mixed> $api_params
		 */
		$api_params = null;

		/**
		 * @var callable(mixed): mixed $callback
		 */
		$callback = null;

		/**
		 * @var string $method
		 */
		$method = null;

		/**
		 * @var boolean $cache
		 */
		$cache = null;

		/**
		 * @var boolean $flush
		 */
		$flush = null;

		/**
		 * @var string $transient
		 */
		$transient = null;

		/**
		 * @var int $cache_expiration
		 */
		$cache_expiration = null;

		/**
		 * @var string $output
		 */
		$output = null;

		$parsed_args = wp_parse_args( $args, [
			'action'           => '',
			'api_params'       => [],
			'callback'         => null,
			'method'           => 'GET',
			'cache'            => true,
			'flush'            => false,
			'transient'        => null,
			'cache_expiration' => self::TRANSIENT_EXPIRATION,
			'output'           => ARRAY_A,
		] );

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		extract( $parsed_args );

		if ( ! $transient ) {
			$transient = $this->prefix . '_gwapi_' . $action;
		} elseif ( $transient ) {
			$transient = $this->prefix . '_' . $transient;
		}

		// Suffix transient with the current GS Product Configurator version in case behavior changes between versions.
		$transient = $transient . '_' . $this->api_version;

		if ( $cache && ! $flush ) {
			$cached = get_site_transient( $transient );

			if ( $cached !== false ) {
				return $cached;
			}
		}

		$request_url = esc_url_raw( GSPC_GWAPI_URL );

		$api_params = $this->get_api_args( array_merge( [
			'edd_action' => $action,
		], $api_params ) );

		/* This filter is automatically removed after running */
		add_filter( 'http_request_args', [ $this, 'log_http_request_args' ] );

		switch ( strtoupper( $method ) ) {
			case 'POST':
				$request_args = self::get_request_args( [ 'body' => urlencode_deep( $api_params ) ] );
				$response     = wp_remote_post( $request_url, $request_args );
				break;

			case 'GET':
			default:
				$request_args = self::get_request_args();
				$request_url  = add_query_arg( $api_params, $request_url );
				$response     = wp_remote_get( $request_url, $request_args );
				break;
		}

		gs_product_configurator()->log_debug( print_r( compact( 'request_url', 'request_args', 'response' ), true ) );

		if ( is_wp_error( $response ) ) {
			if ( $cache ) {
				set_site_transient( $transient, null, $cache_expiration );
			}

			return false;
		}

		if ( $output === 'code' ) {
			/** @var int */
			$code = wp_remote_retrieve_response_code( $response );

			return $code;
		}

		$response_body = wp_remote_retrieve_body( $response );
		$response      = json_decode( $response_body, $output === ARRAY_A );

		/**
		* We check that the response is not an array as an empty array evaluates as false when it is a valid response
		* in this situation.
		*/
		if ( ! $response && ! is_array( $response ) ) {
			if ( $cache ) {
				set_site_transient( $transient, null, $cache_expiration );
			}

			return false;
		}

		if ( is_callable( $callback ) ) {
			$response = call_user_func( $callback, $response );
		}

		if ( $cache ) {
			set_site_transient( $transient, $response, $cache_expiration );
		}

		return $response;

	}

	/**
	 * Get all of the stored license data for the current site.
	 *
	 * @return null|array{
	 *   id?: int,
	 *   key: string,
	 * }
	 */
	public function get_license() {
		$license = get_site_option( $this->prefix . '_license', null );

		if ( is_array( $license ) && isset( $license['key'] ) ) {
			return $license;
		}

		return null;
	}

	/**
	 * Get the license ID registered for the current site.
	 *
	 * @return int|null
	 */
	public function get_license_id() {
		/** @phpstan-ignore-next-line */
		$license_id = rgar( $this->get_license(), 'id' );

		if ( is_numeric( $license_id ) ) {
			return (int) $license_id;
		}

		return null;
	}

	/**
	 * Get the license key registered for the current site.
	 *
	 * @return string|null
	 */
	public function get_license_key() {
		/** @phpstan-ignore-next-line */
		$license_key = rgar( $this->get_license(), 'key' );

		if ( is_string( $license_key ) ) {
			return $license_key;
		}

		return null;
	}

	/**
	 * Deletes all cached product and license data.
	 *
	 * @return void
	 */
	public function flush_cache() {
		delete_site_transient( $this->prefix . '_gwapi_license_data_' . $this->api_version );
		delete_site_transient( $this->prefix . '_gwapi_get_products_' . $this->api_version );
		delete_site_transient( $this->prefix . '_gwapi_check_license_' . $this->api_version );
	}

	/**
	 * Sets the license key and ID.
	 *
	 * @param string $key Activated license key.
	 *
	 * @return void
	 */
	public function set_license_key( $key ) {
		$option_name = $this->prefix . '_license';

		// Set the key first so the request to get the license ID can go through.
		$option = [
			'key' => $key,
		];

		update_site_option( $option_name, $option );

		// Get the license ID
		$license_data = $this->get_license_data( true );

		if ( ! $license_data || ! $key ) {
			// If the license data is not available, remove the key.
			$this->remove_license_key();
			return;
		}

		if ( rgar( $license_data, 'ID' ) ) {
			$option['id'] = $license_data['ID'];
		}

		update_site_option( $option_name, $option );
	}

	/**
	 * Removes the license key and ID.
	 *
	 * @return void
	 */
	public function remove_license_key() {
		delete_site_option( $this->prefix . '_license' );
		$this->flush_cache();
	}

	/**
	 * Filters the package sent to the WordPress updater/installer. This is necessary for GWAPI as we served cached
	 * packaged URLs that need to have various query parameter variables replaced with the actual values.
	 *
	 * @param mixed[] $options
	 *
	 * @return mixed[]
	 */
	public function upgrader_package_options_filter( $options ) {

		if ( ! isset( $options['package'] ) || ! is_string( $options['package'] ) ) {
			return $options;
		}

		if ( strpos( $options['package'], GW_DOMAIN ) === false ) {
			return $options;
		}

		if ( rgars( $options, 'hook_extra/plugin' ) !== $this->plugin_file ) {
			return $options;
		}

		/** @var string */
		$plugin_file = rgars( $options, 'hook_extra/plugin' );

		$product_version = '';

		if ( $plugin_file ) {
			$product_version = $this->get_local_product_version( $plugin_file );
		}

		$site_url    = $this->get_site_url();
		$license_id  = $this->get_license_id();
		$license_key = $this->get_license_key();

		if ( ! $site_url || ! $license_id || ! $license_key ) {
			return $options;
		}

		$options['package'] = str_replace(
			[
				'%URL%',
				'%LICENSE_ID%',
				'%LICENSE_HASH%',
				'%PRODUCT_VERSION%',
			],
			[
				rawurlencode( $site_url ),
				$license_id,
				rawurlencode( md5( $license_key ) ),
				$product_version,
			],
			$options['package']
		);

		/**
		 * Add support for basic auth if provided for development.
		 */
		add_filter( 'http_request_args', function( $args, $url ) use ( $options ) {
			if ( $url !== $options['package'] ) {
				return $args;
			}

			if ( ! defined( 'GW_BASIC_AUTH_USERNAME' ) || ! defined( 'GW_BASIC_AUTH_PASSWORD' ) ) {
				return $args;
			}

			$auth = base64_encode( GW_BASIC_AUTH_USERNAME . ':' . GW_BASIC_AUTH_PASSWORD );

			$args['headers']['Authorization'] = 'Basic ' . $auth;

			return $args;
		}, 10, 2 );

		/*
		 * If we're installing a new perk, flush the license info. We know we're installing a new perk if
		 * $abort_if_destination_exists is true.
		 */
		if ( rgar( $options, 'abort_if_destination_exists' ) ) {
			$this->flush_cache();
		}

		return $options;

	}

	/**
	 * Allows external requests to Gravity Wiz.
	 *
	 * @param bool   $allow
	 * @param string $host
	 * @param string $url
	 *
	 * @return bool
	 */
	public function allow_gwiz_external_redirects( $allow, $host, $url ) {

		if ( $host === GW_DOMAIN ) {
			return true;
		}

		return $allow;

	}

	/**
	 * Get all available plugins from the store.
	 *
	 * @param bool $flush Whether to flush the cache and return a fresh response.
	 *
	 * @return mixed
	 */
	public function get_products( $flush = false ) {

		return $this->request( [
			'action'     => 'get_products',
			'api_params' => [
				'download_categories' => [ 'gravity-shop' ],
			],
			'output'     => OBJECT,
			'callback'   => [ $this, 'process_get_products' ],
			'flush'      => $flush,
		] );

	}

	/**
	 * Handles processing the product response from GWAPI and prepping it for WordPress to use.
	 *
	 * @param mixed $response
	 *
	 * @return mixed
	 */
	public function process_get_products( $response ) {

		$plugins = [];

		if ( ! is_object( $response ) || ! is_a( $response, 'stdClass' ) ) {
			return $response;
		}

		// @phpstan-ignore-next-line stdClass is iterable.
		foreach ( $response as $plugin_file => $perk ) {

			// Only return the product that GWAPI Lite is initialized for.
			if ( $plugin_file !== $this->plugin_file ) {
				continue;
			}

			if ( is_object( $perk ) && property_exists( $perk, 'sections' ) ) {
				$perk->sections = maybe_unserialize( $perk->sections );
			}

			if ( isset( $perk->icons ) ) {
				$icons = maybe_unserialize( $perk->icons );

				if ( is_array( $icons ) && ! empty( $icons ) ) {
					$perk->icons = $icons;
				}
			}

			if ( isset( $perk->banners ) ) {
				$banners = maybe_unserialize( $perk->banners );

				if ( is_array( $banners ) && ! empty( $banners ) ) {
					$perk->banners = $banners;
				}
			}

			$perk->download_link = $perk->package;

			$plugins[ $plugin_file ] = $perk;

		}

		return $plugins;

	}

	/**
	 * This is the function that lets WordPress know if there is an update available
	 * for one of our products.
	 *
	 * @param mixed $_transient_data
	 *
	 * @return mixed
	 */
	public function pre_set_site_transient_update_plugins_filter( $_transient_data ) {
		// Force check on initial request, but not subsequent requests through this filter.
		static $force_check = null;

		if ( $force_check === null ) {
			$force_check = rgget( 'force-check' ) == 1;
		}

		gs_product_configurator()->log_debug( 'pre_set_site_transient_update_plugins_filter() start. Retrieves download package for individual product auto-updates.' );

		if ( ! is_object( $_transient_data ) || ! is_a( $_transient_data, 'stdClass' ) ) {
			$_transient_data = new \stdClass;
		}

		if ( empty( $_transient_data->response ) ) {
			$_transient_data->response = [];
		}

		// check if our run-time cache is populated, save a little hassle of having to loop through this over and over
		if ( is_array( $this->_product_update_data ) && ! $force_check ) {
			$_transient_data->response = array_merge( $_transient_data->response, $this->_product_update_data );
			gs_product_configurator()->log_debug( 'Cached update data available.' );
			gs_product_configurator()->log_debug( 'pre_set_site_transient_update_plugins_filter() end. Returning cached update data.' );

			return $_transient_data;
		}

		gs_product_configurator()->log_debug( 'Retrieving product data.' );

		$remote_products     = $this->get_products( $force_check );
		$product_update_data = [];

		gs_product_configurator()->log_debug( print_r( $remote_products, true ) );

		if ( ! is_array( $remote_products ) ) {
			gs_product_configurator()->log_debug( 'Failed to retrieve remote product data.' );

			return $_transient_data;
		}

		foreach ( $remote_products as $remote_product_file => $remote_product ) {
			$local_product_version = $this->get_local_product_version( $remote_product_file );

			if ( is_string( $local_product_version ) ) {
				/* Handle legacy versions if available */
				if ( $this->should_use_legacy_version( $remote_product, $local_product_version ) ) {
					gs_product_configurator()->log_debug( "Local product version: {$local_product_version}" );

					// Modify the remote product and swap the legacy version in for the new version
					$remote_product->new_version = $remote_product->legacy_version;
					$remote_product->version     = $remote_product->legacy_version;

					if ( isset( $remote_product->sections['legacy_changelog'] ) ) {
						$remote_product->sections['changelog'] = $remote_product->sections['legacy_changelog'];
					}

					if ( version_compare( $local_product_version, $remote_product->new_version, '<' ) ) {
						$product_update_data[ $remote_product_file ] = $remote_product;
					}
				} elseif ( version_compare( $local_product_version, $remote_product->new_version, '<' ) ) {
					gs_product_configurator()->log_debug( 'Product update found. Adding to local product update data.' . print_r( $remote_product, true ) );
					$product_update_data[ $remote_product_file ] = $remote_product;
				}
			}
		}

		$_transient_data->response  = array_merge( (array) $_transient_data->response, $product_update_data );
		$this->_product_update_data = $product_update_data;

		gs_product_configurator()->log_debug( 'pre_set_site_transient_update_plugins_filter() end. Returning update data.' . print_r( $_transient_data, true ) );

		$force_check = false;

		return $_transient_data;
	}

	/**
	 * Check if the product has a legacy version and meets the requirements
	 *
	 * @param \stdClass $remote_product
	 * @param string $local_product_version
	 *
	 * @return bool
	 */
	public function should_use_legacy_version( $remote_product, $local_product_version ) {
		$has_legacy_version             = property_exists( $remote_product, 'legacy_version' ) && $remote_product->legacy_version;
		$has_legacy_version_requirement = property_exists( $remote_product, 'legacy_version_requirement' ) && $remote_product->legacy_version_requirement;

		if ( $has_legacy_version_requirement ) {
			preg_match( '/^([<>]=?)(.*)$/', $remote_product->legacy_version_requirement, $legacy_version_requirement_matches );
		}

		return $local_product_version
			&& $has_legacy_version
			&& $has_legacy_version_requirement
			&& ! empty( $legacy_version_requirement_matches )
			&& version_compare( $local_product_version, $legacy_version_requirement_matches[2], $legacy_version_requirement_matches[1] );
	}

	/**
	* Provides download package when installing and information on the "View version x.x details" page.
	*
	* @uses api_request()
	*
	* @param mixed $_data
	* @param string $_action
	* @param object $_args
	*
	* @return mixed $_data
	*/
	public function products_plugins_api_filter( $_data, $_action = '', $_args = null ) {

		gs_product_configurator()->log_debug( 'products_plugins_api_filter() start. Retrieves download package and plugin info.' );

		$plugin_file = isset( $_args->slug ) ? $_args->slug : rgget( 'plugin' );
		if ( strpos( $plugin_file, '/' ) === false ) {
			$plugin_file = sprintf( '%1$s/%1$s.php', $plugin_file );
		}

		// Only filter if this concerns the plugin GWAPI_Lite was initialized for.
		if ( $plugin_file !== $this->plugin_file ) {
			return $_data;
		}

		if ( $_action != 'plugin_information' || ! $plugin_file ) {
			return $_data;
		}

		gs_product_configurator()->log_debug( 'Yes! This is a Gravity Wiz product.' );

		$remote_products = $this->get_products();

		if ( ! $remote_products ) {
			gs_product_configurator()->log_debug( 'Rats! There was an error with the GW API response' );

			return $_data;
		}

		/** @phpstan-ignore-next-line */
		$product = rgar( $remote_products, $plugin_file );

		if ( ! is_object( $product ) || ! is_a( $product, 'stdClass' ) ) {
			return $_data;
		}

		$local_version = $this->get_local_product_version( $plugin_file );

		if ( $local_version && $this->should_use_legacy_version( $product, $local_version ) ) {
			if ( isset( $product->legacy_changelog ) ) {
				$product->sections['changelog'] = $product->legacy_changelog;
			}

			$product->version = $product->legacy_version;
		}

		$product->sections['changelog'] = $this->format_changelog( $product->sections['changelog'] );

		gs_product_configurator()->log_debug( 'Ok! Everything looks good. Let\'s build the response needed for WordPress.' );

		// don't allow other plugins to override the $request this function returns, several plugins use the 'plugins_api'
		// filter incorrectly and return a hard 'false' rather than returning the $_data object when they do not need to modify
		// the request which results in our customized $request being overwritten (WPMU Dev Dashboard v3.3.2 is one example)
		remove_all_filters( 'plugins_api' );

		// remove all the filters causes an infinite loop so add one dummy function so the loop can break itself
		add_filter( 'plugins_api', function( $return ) {
			return $return;
		} );

		return $product;

	}

	/**
	 * Gets the current version of a locally running plugin.
	 *
	 * @param string $plugin_file
	 *
	 * @return string|false
	 */
	private function get_local_product_version( $plugin_file ) {
		require_once( ABSPATH . '/wp-admin/includes/plugin.php' );

		$installed_plugins = get_plugins();

		return isset( $installed_plugins[ $plugin_file ] ) ? $installed_plugins[ $plugin_file ]['Version'] : false;
	}

	/**
	 * Gets the license data for a given license key.
	 *
	 * @param bool $flush
	 *
	 * @return mixed[]
	 */
	public function get_license_data( $flush = false ) {

		/** @var mixed[] */
		$license_data = $this->request( [
			'action'     => 'check_license',
			'method'     => 'POST',
			'flush'      => $flush,
			'cache'      => true,
			'callback'   => [ $this, 'process_license_data' ],
			'api_params' => [
				'license'   => $this->get_license_key(),
				'item_name' => urlencode( $this->product_name ),
			],
		] );

		return $license_data;

	}

	/**
	 * Processes the license data returned by the API. Needed to handle attempting to re-activate a license for the
	 * current site if it isn't already activated.
	 *
	 * @param mixed $response
	 *
	 * @return mixed
	 */
	public function process_license_data( $response ) {

		$license           = $this->get_license_key();
		$has_valid_license = false;

		if ( $license && is_array( $response ) ) {
			// at some point EDD added 'site_inactive' status which indicates the license has not been activated for this
			// site even though it already might have been, go ahead and activate it and see if it is still active
			if ( in_array( $response['license'], [ 'inactive', 'site_inactive' ] ) ) {
				$has_valid_license = $this->activate_license( $license );
			} else {
				$has_valid_license = $response['license'] == 'valid';
			}

			$response['valid'] = $has_valid_license;
		}

		return $response;

	}

	/**
	 * Checks if the current license is valid.
	 *
	 * @param bool $flush
	 *
	 * @return bool
	 */
	public function has_valid_license( $flush = false ) {

		$license_data = $this->get_license_data( $flush );

		return isset( $license_data['valid'] ) && $license_data['valid'];

	}

	/**
	 * Checks if the GWAPI API is available.
	 *
	 * @return int
	 */
	public function get_api_status() {
		/** @var int */
		$status_code = $this->request( [
			'action' => 'get_api_status',
			'cache'  => false,
			'output' => 'code',
		] );

		return $status_code;
	}

	/**
	 * Callback for a filter to handle automatically logging HTTP request args.
	 *
	 * @param mixed[] $args
	 *
	 * @return mixed[]
	 */
	public function log_http_request_args( $args ) {
		remove_filter( 'http_request_args', [ $this, 'log_http_request_args' ] );
		gs_product_configurator()->log_debug( print_r( compact( 'args' ), true ) );

		return $args;
	}

	/**
	 * Activates a given license key for the site and stores it if it is valid.
	 *
	 * @param string $license
	 *
	 * @return bool
	 */
	public function activate_license( $license ) {

		$response = $this->request( [
			'action'     => 'activate_license',
			'api_params' => [
				'license'   => $license,
				'item_name' => urlencode( $this->product_name ),
			],
			'cache'      => false,
			'method'     => 'POST',
		] );

		/** @phpstan-ignore-next-line */
		$valid = rgar( $response, 'license' ) === 'valid';

		$this->set_license_key( $license );

		return $valid;
	}

	/**
	 * Deactivates the license key for the site.
	 *
	 * @param string $license_key
	 *
	 * @return mixed
	 */
	public function deactivate_license( $license_key ) {

		if ( ! $license_key ) {
			return false;
		}

		$result = $this->request( [
			'action'     => 'deactivate_license',
			'api_params' => [
				'license'   => $license_key,
				'item_name' => urlencode( $this->product_name ),
			],
			'cache'      => false,
			'method'     => 'POST',
		] );

		$this->flush_cache();
		$this->remove_license_key();

		return $result;

	}

	/**
	 * Merges the args with some API defaults.
	 *
	 * @param mixed[] $args
	 *
	 * @return mixed[]
	 */
	public function get_api_args( $args = [] ) {
		return wp_parse_args( $args, [
			'url'     => $this->get_site_url(),
			'timeout' => 15,
		] );
	}

	/**
	 * Merges all of the args for wp_remote_request() with some defaults such as headers, etc.
	 *
	 * @param array{
	 *   body?: array<mixed>|string,
	 * } $args
	 *
	 * @return array{
	 *   body?: array<mixed>|string,
	 *   'user-agent'?: string,
	 *   timeout?: int,
	 *   sslverify?: boolean,
	 *   headers?: array<string, string>,
	 * }
	 */
	public function get_request_args( $args = [] ) {
		$default_args = [
			'user-agent' => $this->product_name . ' ' . $this->get_local_product_version( $this->plugin_file ),
			'timeout'    => 15,
			'sslverify'  => (bool) apply_filters( 'edd_sl_api_request_verify_ssl', true ),
		];

		if ( defined( 'GW_BASIC_AUTH_USERNAME' ) && defined( 'GW_BASIC_AUTH_PASSWORD' ) ) {
			$default_args['headers'] = [
				'Authorization' => 'Basic ' . base64_encode( GW_BASIC_AUTH_USERNAME . ':' . GW_BASIC_AUTH_PASSWORD ),
			];
		}

		return wp_parse_args( $args, $default_args );
	}


	/**
	 * Returns the URL for the current site.
	 *
	 * @return string
	 */
	public function get_site_url() {
		return site_url( '', 'http' );
	}

	/**
	 * Formats a Markdown changelog into HTML.
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	public function format_changelog( $string ) {
		$string = wp_strip_all_tags( $string );
		$string = stripslashes( $string );
		$string = implode( "\n", array_map( 'trim', explode( "\n", $string ) ) );
		$string = str_replace( '## ', '#### ', $string );

		$Parsedown = new \GS_Product_Configurator\Third_Party\Parsedown();

		return $Parsedown->text( $string );
	}

}
