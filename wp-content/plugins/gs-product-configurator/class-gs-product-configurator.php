<?php
defined( 'ABSPATH' ) || die();

// Include the payment add-on framework.
GFForms::include_payment_addon_framework();

/**
 * The main class for GS Product Configurator. This class will be loaded by the Gravity Forms add-on framework.
 *
 * @phpstan-type EntryListArgs array{
 *   search_criteria: array{
 *     field_filters?: array<array{key: string, value: string}>
 *   }
 * }
 *
 * @phpstan-type FieldMapChoice array{value: string, label: string, type?: string}
 * @phpstan-type FieldMapChoices array<int|string, FieldMapChoice|array{
 *   label: string,
 *   choices: FieldMapChoice[],
 * }>
 */
class GS_Product_Configurator extends GFPaymentAddOn {
	/**
	 * @var GS_Product_Configurator
	 */
	private static $_instance = null;

	protected $_version                  = GSPC_VERSION;
	protected $_min_gravityforms_version = '2.6';
	protected $_slug                     = 'gs-product-configurator';
	protected $_path                     = 'gs-product-configurator/gs-product-configurator.php';
	protected $_full_path                = __FILE__;
	protected $_title                    = 'Gravity Shop Product Configurator';
	protected $_short_title              = 'Product Configurator';
	protected $_requires_credit_card     = false;

	/**
	 * Defines the capability needed to access the Add-On settings page.
	 *
	 * @since  1.0
	 * @access protected
	 * @var    string $_capabilities_settings_page The capability needed to access the Add-On settings page.
	 */
	protected $_capabilities_settings_page = 'gs_product_configurator_settings';

	/**
	 * Defines the capability needed to access the Add-On form settings page.
	 *
	 * @since  1.0
	 * @access protected
	 * @var    string $_capabilities_form_settings The capability needed to access the Add-On form settings page.
	 */
	protected $_capabilities_form_settings = 'gs_product_configurator_form_settings';

	/**
	 * Defines the capability needed to uninstall the Add-On.
	 *
	 * @since  1.0
	 * @access protected
	 * @var    string $_capabilities_uninstall The capability needed to uninstall the Add-On.
	 */
	protected $_capabilities_uninstall = 'gs_product_configurator_settings_uninstall';

	/**
	 * Defines the capabilities needed for GP Address Autocomplete
	 *
	 * @since  1.0
	 * @access protected
	 * @var    string[] $_capabilities The capabilities needed for the Add-On
	 */
	protected $_capabilities = [
		'gs_product_configurator_settings',
		'gs_product_configurator_form_settings',
		'gs_product_configurator_settings_uninstall',
	];

	/**
	 * Only allow a single feed for now. There may be a future where multiple feeds per form is needed, but
	 * we don't see a clear reason at the moment.
	 */
	protected $_multiple_feeds = false;

	/**
	 * @var GS_Product_Configurator\Entry_Lifecycle
	 */
	public $entry_lifecycle;

	/**
	 * @var GS_Product_Configurator\Product_Form_Lookup
	 */
	public $product_form_lookup;

	/**
	 * @var GS_Product_Configurator\Conditional_Logic
	 */
	public $conditional_logic;

	/**
	 * @var GS_Product_Configurator\WC_Product_Form_Display
	 */
	public $wc_product_form_display;

		/**
	 * @var GS_Product_Configurator\WC_Quantity_Input_Display
	 */
	public $wc_quantity_input_display;

	/**
	 * @var GS_Product_Configurator\WC_Product_Display
	 */
	public $wc_product_display;

	/**
	 * @var GS_Product_Configurator\WC_Admin
	 */
	public $wc_admin;

	/**
	 * @var GS_Product_Configurator\WC_REST
	 */
	public $wc_rest;

	/**
	 * @var GS_Product_Configurator\WC_Cart
	 */
	public $wc_cart;

	/**
	 * @var GS_Product_Configurator\WC_Cart_Item_Editing
	 */
	public $wc_cart_item_editing;

	/**
	 * @var GS_Product_Configurator\WC_Cart_Item_Data_Display
	 */
	public $wc_cart_item_data_display;

	/**
	 * @var GS_Product_Configurator\WC_Checkout
	 */
	public $wc_checkout;

	/**
	 * @var GS_Product_Configurator\Importer_WCGFPA
	 */
	public $importer_wcgfpa;

	/**
	 * @var GS_Product_Configurator\GWAPI_Lite
	 */
	public $gwapi_lite;

	/**
	 * @var GS_Product_Configurator\Perk_Compatibility\Populate_Anything
	 */
	public $perk_compatibility_gppa;

	/**
	 * @var GS_Product_Configurator\Perk_Compatibility\Inventory
	 */
	public $perk_compatibility_gpi;

	/**
	 * @var GS_Product_Configurator\Compatibility\WooCommerce_Subscriptions
	 */
	public $compatibility_wc_subscriptions;

	/**
	 * @var GS_Product_Configurator\Compatibility\Gravity_Forms_Coupons
	 */
	public $compatibility_gf_coupons;

	/**
	 * @var string Order/cart item meta key for the Gravity Forms entry IDs. Core meta key; used in a plethora of places.
	 */
	const ITEM_GF_ENTRY_IDS = 'gspc_gf_entry_ids';

	/**
	 * @var string Order/cart item meta key for the Gravity Forms form ID. Core meta key; used in a plethora of places.
	 */
	const ITEM_GF_FORM_ID = 'gspc_gf_form_id';

	/**
	 * @var string Entry meta key for the WooCommerce session key. Used for entry cleanup when cart sessions expire.
	 */
	const ENTRY_WC_SESSION_KEY = 'gspc_wc_session_key';

	/**
	 * @var string Entry meta key for the WooCommerce session expiration timestamp. Used for entry cleanup when
	 *   cart sessions expire and the entry is no longer needed.
	 */
	const ENTRY_WC_SESSION_EXPIRATION = 'gspc_wc_session_expiration';

	/**
	 * @var string Entry meta key for the cart item key. Not currently used, but may be useful in the future or for
	 *   other plugins/snippets.
	 */
	const ENTRY_WC_CART_ITEM_KEY = 'gspc_wc_cart_item_key';

	/**
	 * @var string Entry meta key for the order item ID. Used to establish a relationship back to entries from
	 *   the WooCommerce side after an order has been placed.
	 */
	const ENTRY_WC_ORDER_ITEM_ID = 'gspc_wc_order_item_id';

	/**
	 * @var string Entry meta key for the WooCommerce product ID. Useful for conditional logic in forms.
	 */
	const ENTRY_WC_PRODUCT_ID = 'gspc_wc_product_id';

	/**
	 * @var string Entry meta key for the WooCommerce quantity. Useful for conditional logic in forms.
	 */
	const ENTRY_WC_QUANTITY = 'gspc_wc_quantity';

	/**
	 * @var string Entry meta key for the WooCommerce product variation ID.
	 */
	const ENTRY_WC_VARIATION_ID = 'gspc_wc_variation_id';

	/**
	 * @var string Entry meta key for the WooCommerce the selected product variations. Useful for conditional logic in forms.
	 */
	const ENTRY_WC_VARIATIONS = 'gspc_wc_variations';

	/**
	 * @var string Entry meta key for tracking the WooCommerce Order IDs associated with an entry. Normally, we use
	 *   the Gravity Forms transaction ID, but there are situations in which an entry can be associated with multiple
	 *   order IDs such as when using WooCommerce Subscriptions.
	 */
	const ENTRY_WC_ORDER_IDS = 'gspc_wc_order_ids';

	/**
	 * @return GS_Product_Configurator
	 */
	public static function get_instance() {
		if ( self::$_instance === null ) {
			self::$_instance = new GS_Product_Configurator();
		}

		return self::$_instance;
	}

	/**
	 * Indicates if the feed can be duplicated.
	 *
	 * @since 1.0-beta-1.9 Enabled feed duplication.
	 *
	 * @param int $id Feed ID requesting duplication.
	 *
	 * @return bool
	 */
	public function can_duplicate_feed( $id ) {
		return true;
	}

	/**
	 * Disable the "Sales" tab.
	 *
	 * @return boolean
	 */
	public function get_results_page_config() {
		return false;
	}

	/**
	 * Set the menu icon.
	 *
	 * @return string
	 */
	public function get_menu_icon() {
		return 'dashicons dashicons-cart';
	}

	/**
	 * Set the minimum requirements for Product Configurator based on the APIs/syntax used.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function minimum_requirements() {
		return [
			'gravityforms' => [
				'version' => '2.7',
			],
			'wordpress'    => [
				'version' => '6.0',
			],
			'plugins'      => [
				'woocommerce/woocommerce.php' => 'WooCommerce',
			],
			'php'          => [
				'version' => '7.2',
			],
		];
	}

	/**
	 * @return void
	 */
	public function pre_init() {
		if ( ! class_exists( 'WC_Product' ) ) {
			return;
		}

		parent::pre_init();

		GS_Product_Configurator\WC_Cart_Item::hooks();
		GS_Product_Configurator\WC_Order_Item::hooks();

		$this->entry_lifecycle           = new GS_Product_Configurator\Entry_Lifecycle();
		$this->product_form_lookup       = new GS_Product_Configurator\Product_Form_Lookup();
		$this->conditional_logic         = new GS_Product_Configurator\Conditional_Logic();
		$this->wc_product_form_display   = new GS_Product_Configurator\WC_Product_Form_Display();
		$this->wc_quantity_input_display = new GS_Product_Configurator\WC_Quantity_Input_Display();
		$this->wc_product_display        = new GS_Product_Configurator\WC_Product_Display();
		$this->wc_admin                  = new GS_Product_Configurator\WC_Admin();
		$this->wc_rest                   = new GS_Product_Configurator\WC_REST();
		$this->wc_cart                   = new GS_Product_Configurator\WC_Cart();
		$this->wc_cart_item_editing      = new GS_Product_Configurator\WC_Cart_Item_Editing();
		$this->wc_cart_item_data_display = new GS_Product_Configurator\WC_Cart_Item_Data_Display();
		$this->wc_checkout               = new GS_Product_Configurator\WC_Checkout();

		$this->importer_wcgfpa = new GS_Product_Configurator\Importer_WCGFPA();

		$this->perk_compatibility_gppa = new GS_Product_Configurator\Perk_Compatibility\Populate_Anything();
		$this->perk_compatibility_gpi  = new GS_Product_Configurator\Perk_Compatibility\Inventory();

		$this->compatibility_wc_subscriptions = new GS_Product_Configurator\Compatibility\WooCommerce_Subscriptions();
		$this->compatibility_gf_coupons       = new GS_Product_Configurator\Compatibility\Gravity_Forms_Coupons();

		// Require our functions.php file as it will not be loaded using the autoloader.
		require_once( plugin_dir_path( __FILE__ ) . 'includes/functions.php' );
	}

	/**
	 * @return void
	 */
	public function init() {
		if ( ! class_exists( 'WC_Product' ) ) {
			return;
		}

		parent::init();

		add_action( 'gform_register_init_scripts', [ $this, 'add_init_script' ], 10, 3 );
		add_filter( 'gform_payment_statuses', [ $this, 'add_in_cart_status' ] );

		// Ensure frontend CSS is loaded on WooCommerce pages
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_css_on_wc_pages' ] );

		add_filter( 'gform_notification_settings_fields', [ $this, 'add_form_submission_event_notice' ], 10, 3 );

		// Entry Details
		add_action( 'gform_entry_detail_content_before', [ $this, 'add_entry_details_order_callout' ], 10, 2 );
		add_filter( 'gform_payment_amount', [ $this, 'entry_details_add_context_to_payment_amount' ], 10, 3 );

		// Entry List
		add_filter( 'gform_get_entries_args_entry_list', [ $this, 'filter_entry_list' ] );

		// Add-on display values
		add_filter( 'gspc_addon_display_value', [ $this, 'addon_display_value_core_filters' ], 10, 4 );

	}

	/**
	 * @return void
	 */
	public function init_admin() {
		add_filter( 'gform_field_map_choices', [ $this, 'filter_gform_field_map_choices' ], 10, 4 );

		$this->init_auto_updater();

		parent::init_admin();
	}

	/**
	 * @return void
	 */
	public function init_ajax() {
		$this->init_auto_updater(); // Needs to be initialize in AJAX as well so it works on the plugins page.

		parent::init_ajax();
	}

	/**
	 * Initialize the auto-updater.
	 *
	 * @return void
	 */
	public function init_auto_updater() {
		// @phpstan-ignore-next-line
		if ( $this->gwapi_lite ) {
			return;
		}

		// @phpstan-ignore-next-line
		$this->gwapi_lite = new GS_Product_Configurator\GWAPI_Lite([
			'plugin_file' => 'gs-product-configurator/gs-product-configurator.php',
			'item_name'   => 'GS Product Configurator',
			'prefix'      => 'gspc',
		]);
	}

	/**
	 * Clean up after ourselves during uninstall.
	 *
	 * Does not currently clean up order/cart item meta.
	 *
	 * @return void
	 */
	public function uninstall() {
		$this->product_form_lookup->drop_table();

		parent::uninstall();
	}

	/**
	 * @return array<string, string|mixed>[]
	 */
	public function scripts() {
		$asset_file_frontend        = include( plugin_dir_path( __FILE__ ) . 'js/built/gs-product-configurator.asset.php' );
		$asset_file_form_editor     = include( plugin_dir_path( __FILE__ ) . 'js/built/gs-product-configurator-form-editor.asset.php' );
		$asset_file_wc_edit_product = include( plugin_dir_path( __FILE__ ) . 'js/built/gs-product-configurator-wc-edit-product.asset.php' );

		$scripts = [
			[
				'handle'  => 'gs-product-configurator',
				'src'     => $this->get_base_url() . '/js/built/gs-product-configurator.js',
				'deps'    => rgar( $asset_file_frontend, 'dependencies' ),
				'version' => rgar( $asset_file_frontend, 'version' ),
				'enqueue' => [
					[ $this, 'should_enqueue_frontend' ],
				],
			],
			[
				'handle'   => 'gs-product-configurator-form-editor',
				'src'      => $this->get_base_url() . '/js/built/gs-product-configurator-form-editor.js',
				'deps'     => rgar( $asset_file_form_editor, 'dependencies' ),
				'version'  => rgar( $asset_file_form_editor, 'version' ),
				'enqueue'  => [
					[ 'admin_page' => [ 'form_editor', 'form_settings' ] ],
				],
				'callback' => [ $this, 'localize_form_editor_script' ],
			],
			[
				'handle'  => 'gs-product-configurator-wc-edit-product',
				'src'     => $this->get_base_url() . '/js/built/gs-product-configurator-wc-edit-product.js',
				'deps'    => rgar( $asset_file_form_editor, 'dependencies' ),
				'version' => rgar( $asset_file_form_editor, 'version' ),
				'enqueue' => [
					[ $this, 'is_product_edit_screen' ],
				],
			],
		];

		return array_merge( parent::scripts(), $scripts );
	}

	/**
	 * Localize the form editor script.
	 *
	 * @param GFForm $form The form object.
	 *
	 * @return void
	 */
	public function localize_form_editor_script( $form ) {
		$has_feed = $this->has_feed( $form['id'] );

		wp_localize_script(
			'gs-product-configurator-form-editor',
			'GSProductConfiguratorFormEditorl10n',
			[
				'wcAttributes' => $this->conditional_logic->get_woocommerce_product_attributes( $form['id'] ),
				'hasFeed'      => $has_feed,
				'strings'      => [
					// translators: %s is the name of the WooCommerce Product Attribute.
					'conditionalLogicProductVariation' => esc_html__( 'WooCommerce Product Variation: %s', 'gs-product-configurator' ),
					'conditionalLogicQuantity'         => esc_html__( 'WooCommerce Quantity', 'gs-product-configurator' ),
				],
			]
		);
	}

	/**
	 * @return array<string, string|mixed>[]
	 */
	public function styles() {
		$asset_file_frontend        = include( plugin_dir_path( __FILE__ ) . 'js/built/gs-product-configurator.asset.php' );
		$asset_file_wc_edit_product = include( plugin_dir_path( __FILE__ ) . 'js/built/gs-product-configurator-wc-edit-product.asset.php' );
		$asset_file_wc_edit_order   = include( plugin_dir_path( __FILE__ ) . 'js/built/gs-product-configurator-wc-edit-order.asset.php' );

		$styles = [
			[
				'handle'  => 'gs-product-configurator',
				'src'     => $this->get_base_url() . '/styles/gs-product-configurator.css',
				'version' => rgar( $asset_file_frontend, 'version' ),
				'enqueue' => [
					[ $this, 'should_enqueue_frontend' ],
				],
			],
			[
				'handle'  => 'gs-product-configurator-wc-edit-product',
				'src'     => $this->get_base_url() . '/styles/gs-product-configurator-wc-edit-product.css',
				'version' => rgar( $asset_file_wc_edit_product, 'version' ),
				'enqueue' => [
					[ $this, 'is_product_edit_screen' ],
				],
			],
			[
				'handle'  => 'gs-product-configurator-wc-edit-order',
				'src'     => $this->get_base_url() . '/styles/gs-product-configurator-wc-edit-order.css',
				'version' => rgar( $asset_file_wc_edit_product, 'version' ),
				'enqueue' => [
					[ $this, 'is_order_edit_screen' ],
				],
			],
		];

		return array_merge( parent::styles(), $styles );
	}

	/**
	 * Delay feeds until the associated entry has been payed for.
	 *
	 * @param bool $is_delayed
	 * @param GFForm $form
	 * @param GFEntry $entry
	 * @param string $slug
	 *
	 * @return bool
	 */
	public function maybe_delay_feed_processing( $is_delayed, $form, $entry, $slug ) {
		if ( $is_delayed || ! $this->is_payment_gateway( (int) $entry['id'] ) ) {
			return $is_delayed;
		}

		/** @var GSPCFeed */
		$payment_feed = $this->current_feed;

		/**
		 * Filter whether feeds should be delayed until the entry is marked as paid.
		 *
		 * @param bool $is_delayed Whether feeds should be delayed.
		 * @param GFForm $form The form currently being processed.
		 * @param GFEntry $entry The entry currently being processed.
		 * @param string $slug The slug of the current feed potentially being delayed.
		 * @param GSPCFeed $payment_feed The payment feed.
		 */
		$is_delayed = apply_filters( 'gspc_delay_feed_processing', true, $form, $entry, $slug, $payment_feed );

		return $is_delayed;
	}

	/**
	 * This is a hack to workaround GFFeedAddOn::is_delayed() not being filterable.
	 *
	 * It expects the payment feed to have $payment_feed['meta']['delay_FEED_SLUG'] which we do not have because
	 * we just delay all feeds (that support being delayed) by default.
	 *
	 * @param string   $transaction_id The transaction or subscription ID.
	 * @param GFFeed   $payment_feed   The payment feed which originated the transaction.
	 * @param GFEntry  $entry          The entry currently being processed.
	 * @param GFForm   $form           The form currently being processed.
	 *
	 * @return void
	 */
	public function trigger_payment_delayed_feeds( $transaction_id, $payment_feed, $entry, $form ) {
		$addons = \GFAddOn::get_registered_addons();

		foreach ( $addons as $addon ) {
			/** @phpstan-ignore-next-line */
			$addon = call_user_func( [ $addon, 'get_instance' ] );

			/*
			 * TODO, delayed_payment_integration defaults to array(), in GPGS we pass an empty array() which is allowed.
			 *   The real determination of a delayed_payment_integration is if actions are hooked.
			 */
			/** @phpstan-ignore-next-line */
			if ( $addon instanceof GFFeedAddOn && isset( $addon->delayed_payment_integration ) ) {
				$payment_feed['meta'][ 'delay_' . $addon->get_slug() ] = true;
			}
		}

		parent::trigger_payment_delayed_feeds( $transaction_id, $payment_feed, $entry, $form );
	}

	/**
	 * Determines if the post being edited is a WooCommerce Product.
	 *
	 * @return bool
	 */
	public function is_product_edit_screen() {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen || $screen->base !== 'post' || $screen->post_type !== 'product' ) {
			return false;
		}

		return true;
	}

	/**
	 * Determines if the current screen the WooCommerce Order screen.
	 *
	 * @return bool
	 */
	public function is_order_edit_screen() {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			return false;
		}

		if ( $screen->base === 'post' && $screen->post_type === 'shop_order' ) {
			return true;
		}

		if ( $screen->base === 'woocommerce_page_wc-orders' ) {
			return true;
		}

		return false;
	}

	/**
	 * Init script on the frontend to instantiate the GSProductConfigurator TypeScript class.
	 *
	 * @param GFForm  $form       The Form object
	 * @param string $field_values The current values on load.
	 * @param bool   $ajax    Returns true if using AJAX. Otherwise, false
	 *
	 * @return void
	 */
	public function add_init_script( $form, $field_values, $ajax ) {
		if ( ! $this->should_enqueue_frontend( $form ) ) {
			return;
		}

		global $product;

		/**
		 * Filter the args to initialize Product Configurator on the frontend.
		 *
		 * @param array     $args   Arguments used to initialize the JavaScript instance of GSProductConfigurator.
		 * @param array     $form   The current form.
		 *
		 * @since 1.0-beta-1
		 */
		$args = gf_apply_filters( [ 'gspc_init_args', $form['id'] ], [
			'formId'                  => $form['id'],
			'isAjax'                  => $ajax,
			'productBasePriceFieldId' => $this->wc_product_form_display::BASE_PRICE_PRODUCT_FIELD_ID,
			// Current WooCommerce product type (e.g. single, variable, booking)
			'productType'             => $product->get_type(),
			// Pass a boolean if the user can edit Gravity Forms, used to determine if we should pop alerts.
			'canEditForms'            => GFCommon::current_user_can_any( [ 'gravityforms_edit_forms' ] ),
		], $form );

		$slug   = 'gs_product_configurator_' . $form['id'];
		$script = 'window.' . $slug . ' = new GSProductConfigurator( ' . json_encode( $args ) . ' );';

		GFFormDisplay::add_init_script( $form['id'], $slug, GFFormDisplay::ON_PAGE_RENDER, $script );
	}

	/**
	 * Determine whether Product Configurator assets should be enqueued for the current form.
	 *
	 * @param GFForm $form
	 *
	 * @return bool
	 */
	public function should_enqueue_frontend( $form ) {
		$is_on_product_page = false;
		$should_enqueue     = false;

		/** @var int $form_id */
		$form_id = rgar( $form, 'id', 0 );

		/**
		 * Theme compatibility
		 */
		if ( function_exists( 'et_builder_has_woocommerce_module' ) ) {
			// Get the post based on the current URL as $post is likely going to be wrong.
			$divi_post = get_post( url_to_postid( $_SERVER['REQUEST_URI'] ) );

			if ( $divi_post ) {
				$is_on_product_page = et_builder_has_woocommerce_module( $divi_post->post_content );
			}
		}

		// Check if we're on a WooCommerce product page
		$is_on_product_page = $is_on_product_page || is_product();

		// Ensure that there is a Product Configurator feed on the form, and it matches the current product.
		if ( $is_on_product_page && $this->has_feed( $form_id ) ) {
			$form_product_ids = $this->product_form_lookup->get_form_product_ids( $form_id );

			// Check if the form is associated with the current product.
			if ( ! empty( $form_product_ids ) ) {
				$product_id = get_the_ID();

				if ( in_array( $product_id, $form_product_ids, false ) ) {
					$should_enqueue = true;
				}
			}
		}

		/**
		 * Filter whether to enqueue Product Configurator assets on the frontend.
		 *
		 * @param bool   $false Determines if the GSPC frontend assets will be enqueued. Set to `true` to enable the frontend assets.
		 * @param GFForm $form  The form currently being processed.
		 *
		 * @since 1.0-beta-2.10
		 */
		return ! ! gf_apply_filters( [ 'gspc_should_enqueue_frontend', $form_id ], $should_enqueue, $form );
	}

	/**
	 * Enqueue cart-specific CSS on WooCommerce pages that display item meta.
	 *
	 * @return void
	 */
	public function enqueue_frontend_css_on_wc_pages(): void {
		if ( is_cart() || is_checkout() || is_account_page() ) {
			$asset_file_cart = include plugin_dir_path( __FILE__ ) . 'js/built/gs-product-configurator-cart.asset.php';
			$version         = isset( $asset_file_cart['version'] ) ? (string) $asset_file_cart['version'] : null;

			wp_enqueue_style(
				'gs-product-configurator-cart',
				$this->get_base_url() . '/styles/gs-product-configurator-cart.css',
				[],
				$version
			);
		}
	}

	/**
	 * Add supported notification events.
	 *
	 * @uses    GFFeedAddOn::has_feed()
	 * @used-by GFFeedAddOn::notification_events()
	 * @used-by GFPaymentAddOn::post_payment_action()
	 *
	 * @param GFForm $form The form currently being processed.
	 *
	 * @return array<string, string> The supported notification events.
	 */
	public function supported_notification_events( $form ) {

		if ( ! $this->has_feed( $form['id'] ) ) {
			return [];
		}

		/**
		 * Filter the supported notification events.
		 *
		 * @param array<string, string> $events The supported notification events.
		 *
		 * @since 1.0-beta-1
		 */
		return apply_filters( 'gspc_supported_notification_events', [
			'add_to_cart'         => esc_html__( 'Added to WooCommerce Cart', 'gs-product-configurator' ),
			'add_pending_payment' => esc_html__( 'WooCommerce Payment Pending', 'gs-product-configurator' ),
			// WooCommerce puts orders into "Processing" once payment is complete.
			'complete_payment'    => esc_html__( 'WooCommerce Payment Processing (Paid)', 'gs-product-configurator' ),
			// We use a separate event for "Completed" to differentiate between the payment being processed and the order being fulfilled/completed.
			'wc_completed'        => esc_html__( 'WooCommerce Order Completed (Fulfilled)', 'gs-product-configurator' ),
			'void_authorization'  => esc_html__( 'WooCommerce Payment Cancelled', 'gs-product-configurator' ),
			'refund_payment'      => esc_html__( 'WooCommerce Payment Refunded', 'gs-product-configurator' ),
			'fail_payment'        => esc_html__( 'WooCommerce Payment Failed', 'gs-product-configurator' ),
		] );
	}

	/**
	 * Inject an HTML field that shows a notice to the user that a 'form_submission' event will not be
	 * sent at any point during the WooCommerce add to cart and checkout process if there is a GSPC
	 * feed present on the form.
	 *
	 * @param GFSettingsFields $settings
	 * @param GFNotificationT $notification
	 * @param GFForm $form
	 *
	 * @return GFSettingsFields
	 */
	public function add_form_submission_event_notice( $settings, $notification, $form ) {
		// Ensure the current form has a GSPC feed before modifying the notification settings.
		if ( ! $this->has_feed( $form['id'] ) ) {
			return $settings;
		}

		$index = array_search( 'event', array_column( $settings[0]['fields'], 'name' ), true );

		// This is probably unnecessary, but you never know.
		if ( $index === false ) {
			return $settings;
		}

		$settings[0]['fields'] = array_merge(
			array_slice( $settings[0]['fields'], 0, $index + 1 ),
			[
				[
					'name'       => 'gspc_event_notice',
					'type'       => 'html',
					'html'       => sprintf(
						'<div class="alert warning">%s <a href="%s">%s</a></div>',
						esc_html__( 'This notification event is not triggered when a form is attached to a WooCommerce product.', 'gs-product-configurator' ),
						'https://gravitywiz.com/documentation/gravity-shop-product-configurator/#notifications',
						esc_html__( 'Learn more.', 'gs-product-configurator' )
					),
					'dependency' => [
						'live'   => true,
						'fields' => [
							[
								'field'  => 'event',
								'values' => [ 'form_submission' ],
							],
						],
					],
				],
			],
			array_slice( $settings[0]['fields'], $index + 1 )
		);

		return $settings;
	}

	/**
	 * Adds a link to the WooCommerce order if an entry was created by adding it to a cart.
	 *
	 * @param GFForm $form
	 * @param GFEntry $entry
	 *
	 * @return void
	 */
	public function add_entry_details_order_callout( $form, $entry ) {
		if ( ! $this->get_single_submission_feed( $entry, $form ) ) {
			return;
		}

		if ( empty( $entry['transaction_id'] ) && rgar( $entry, 'payment_status' ) !== 'In Cart' ) {
			return;
		}

		$entry_details_order_callout = '<div class="gspc__entry-details-order-callout postbox" style="padding: 0 1rem;"><p>';

		$entry_details_order_callout .= '<strong><span class="dashicons dashicons-cart"></span> ' . esc_html__( 'GS Product Configurator', 'gs-product-configurator' ) . ':</strong> ';

		if ( empty( $entry['transaction_id'] ) ) {
			$entry_details_order_callout .= esc_html__( 'This entry belongs to a WooCommerce cart item pending checkout.', 'gs-product-configurator' );
		} else {
			$order_url = admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $entry['transaction_id'] );

			$entry_details_order_callout .= sprintf(
				// translators: %1$s is the URL to the WooCommerce order, %2$d is the order ID.
				__( 'This entry belongs to <a href="%1$s">WooCommerce Order #%2$d</a>.', 'gs-product-configurator' ),
				esc_url( $order_url ),
				$entry['transaction_id']
			);
		}

		$entry_details_order_callout .= '</p></div>';

		/**
		 * Filter the HTML for the entry details order callout.
		 *
		 * @param string  $entry_details_order_callout The HTML for the entry details order callout.
		 * @param GFForm  $form                        Current form.
		 * @param GFEntry $entry                       Current entry.
		 *
		 * @since 1.0-beta-1
		 *
		 * @var string $entry_details_order_callout
		 */
		$entry_details_order_callout = gf_apply_filters( [ 'gspc_entry_details_order_callout', $form['id'] ], $entry_details_order_callout, $form, $entry );

		echo $entry_details_order_callout;
	}

	/**
	 * Adds "(Order Total)" to the "Amount" in the Payment Details meta box on the entry detail page.
	 *
	 * @param string   $payment_amount The formatted payment amount taken from the entry.
	 * @param GFForm   $form           Current form.
	 * @param GFEntry  $entry          Current entry.
	 *
	 * @return string
	 */
	public function entry_details_add_context_to_payment_amount( $payment_amount, $form, $entry ) {
		if ( ! $this->get_single_submission_feed( $entry, $form ) ) {
			return $payment_amount;
		}

		if ( empty( $payment_amount ) ) {
			return $payment_amount;
		}

		$payment_amount_suffix = ' (' . esc_html__( 'Order Total', 'gs-product-configurator' ) . ')';

		/**
		 * Filter the suffix for the payment amount in the entry details. By default it adds "(Order Total)" to the end.
		 * This is useful to point out that the payment amount is the total amount of the order, not the amount of the
		 * current entry.
		 *
		 * @param string  $payment_amount_suffix The suffix for the payment amount in the entry details.
		 * @param GFForm  $form                  Current form.
		 * @param GFEntry $entry                 Current entry.
		 *
		 * @since 1.0-beta-1
		 */
		$payment_amount_suffix = gf_apply_filters( [ 'gspc_entry_details_payment_amount_suffix', $form['id'] ], $payment_amount_suffix, $form, $entry );

		return $payment_amount . $payment_amount_suffix;
	}

	/**
	 * @param array<string, string> $payment_statuses
	 *
	 * @return array<string, string>
	 */
	public function add_in_cart_status( $payment_statuses ) {
		$payment_statuses['In Cart'] = esc_html__( 'In Cart', 'gs-product-configurator' );
		$payment_statuses['On Hold'] = esc_html__( 'On Hold', 'gs-product-configurator' );

		return $payment_statuses;
	}

	/**
	 * Currently does nothing as we use the entry as the source of truth. The mapped data from productFieldMap
	 * is fetched using the Has_Feed trait.
	 *
	 * @param GSPCFeed $feed
	 * @param GFEntry $entry
	 * @param GFForm $form
	 *
	 * @return null
	 */
	public function process_feed( $feed, $entry, $form ) {
		/**
		 * Fires when the Product Configurator feed is processed.
		 *
		 * @param GFForm $form The form object.
		 * @param GFEntry $entry The entry object.
		 * @param GSPCFeed $feed The feed object.
		 *
		 * @since 1.0-beta-1
		 */
		do_action( 'gspc_process_feed', $form, $entry, $feed );

		return null;
	}

	/**
	 * Set the current payment feed/gateway if the form is submitted through Add to Cart.
	 *
	 * We don't need to do any _actual_ validation around payments as WooCommerce will handle everything payment related
	 * in the actual checkout.
	 *
	 * @param GFValidationResult $validation_result
	 *
	 * @return GFValidationResult
	 */
	public function validation( $validation_result ) {
		global $gf_payment_gateway;

		// If already not valid from something else
		if ( ! $validation_result['is_valid'] ) {
			return $validation_result;
		}

		// If already processed by another gateway
		if ( $gf_payment_gateway && $gf_payment_gateway !== $this->get_slug() ) {
			$this->log_debug( __METHOD__ . '() Aborting. Submission already processed by ' . $gf_payment_gateway );

			return $validation_result;
		}

		// If the form is not submitted through Add to Cart
		$product_id = rgpost( 'add-to-cart' );

		if ( ! $product_id ) {
			$this->log_debug( __METHOD__ . '() Skipping. Form not submitted from Add to Cart.' );

			return $validation_result;
		}

		// Check that the form ID of the product matches the form ID of the current form
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			$this->log_debug( __METHOD__ . '() Skipping. Product not found.' );

			return $validation_result;
		}

		$product_form = gspc_get_product_form( $product );

		if ( ! $product_form || $product_form['id'] != $validation_result['form']['id'] ) {
			$this->log_debug( __METHOD__ . '() Skipping. Form ID of the product does not match the form ID of the current form.' );

			return $validation_result;
		}

		/** @var GFForm $form */
		$form  = $validation_result['form'];
		$entry = GFFormsModel::get_current_lead( $form );

		if ( ! $entry ) {
			$this->log_debug( __METHOD__ . '() Aborting. Entry not found.' );

			return $validation_result;
		}

		$feed = $this->get_payment_feed( $entry, $form );

		if ( ! $feed ) {
			$this->log_debug( __METHOD__ . '() Aborting. Feed not found.' );

			return $validation_result;
		}

		$submission_data = $this->get_submission_data( $feed, (array) $form, $entry );

		if ( GFCommon::is_spam_entry( $entry, $form ) ) {
			$this->log_debug( __METHOD__ . '() Aborting. Submission flagged as spam.' );

			return $validation_result;
		}

		$gf_payment_gateway = $this->get_slug();

		$this->is_payment_gateway      = true;
		$this->_single_submission_feed = $feed;
		$this->current_feed            = $feed;
		$this->current_submission_data = $submission_data;

		$this->log_debug( __METHOD__ . '() Entry passed feed validation.' );

		/**
		 * Filter the validation result.
		 *
		 * @param GFValidationResult $validation_result The validation result.
		 * @param GFForm $form The current form.
		 * @param GFEntry $entry The current entry.
		 * @param GSPCFeed $feed The current feed.
		 *
		 * @var GFValidationResult $validation_result
		 *
		 * @since 1.0-beta-1
		 */
		$validation_result = gf_apply_filters( [ 'gspc_validation', $form['id'] ], $validation_result, $form, $entry, $feed );

		return $validation_result;
	}

	/**
	 * Override entry_post_save() to fix an issue where orders without gform_order can result in an error due to
	 * 'rows' not being set in the order.
	 *
	 * @param GFEntry $entry The Entry Object.
	 * @param GFForm $form  The Form Object.
	 *
	 * @return GFEntry The Entry Object.
	 */
	public function entry_post_save( $entry, $form ) {

		/** @var GFEntry */
		$entry = parent::entry_post_save( $entry, $form );

		$gform_order = gform_get_meta(
			$entry['id'],
			'gform_order'
		);

		if ( ! $gform_order ) {
			return $entry;
		}

		// Ensure 'rows' is set to avoid errors in GF core due to there being no products.
		if ( ! isset( $gform_order['rows'] ) ) {
			$gform_order['rows'] = [];

			gform_update_meta(
				(int) $entry['id'],
				'gform_order',
				$gform_order
			);

			$this->log_debug( __METHOD__ . '() Settings `rows` to a non-empty array to avoid PHP warnings.' );
		}

		return $entry;
	}

	/**
	 * @param string $previous_version
	 *
	 * @return void
	 */
	public function upgrade( $previous_version ) {
		$this->product_form_lookup->maybe_create_table();
	}

	/**
	 * @return array<mixed>
	 */
	public function plugin_settings_fields() {
		return apply_filters( 'gspc_plugin_settings_fields', [
			'license_key' => [
				'title'       => esc_html__( 'License Key', 'gs-product-configurator' ),
				'class'       => 'gform-settings-panel--full',
				'description' => __( 'A valid license key is required for access to automatic plugin upgrades and product support.', 'gs-product-configurator' ),
				'fields'      => [
					[
						'name'              => 'license_key',
						'label'             => esc_html__( 'Paste Your License Key Here', 'gs-product-configurator' ),
						'type'              => 'text',
						'input_type'        => 'password',
						'class'             => 'gform-admin-input',
						'after_input'       => function () {
							if ( $this->gwapi_lite->has_valid_license() ) {
								return sprintf(
									'<div class="alert gforms_note_%s">%s</div>',
									'success',
									__( 'Your license key is valid.', 'gs-product-configurator' )
								);
							}

							return '';
						},
						'feedback_callback' => function ( $value ) {
							if ( rgblank( $value ) ) {
								return null;
							}

							return $this->gwapi_lite->has_valid_license();
						},
						'save_callback'     => function( $field, $value ) {
							$existing_license_key = $this->gwapi_lite->get_license_key();

							if ( $existing_license_key && ! $value ) {
								$this->gwapi_lite->deactivate_license( $existing_license_key );
								return $value;
							}

							if ( $existing_license_key === $value && $this->gwapi_lite->has_valid_license( true ) ) {
								return $value;
							}

							$this->gwapi_lite->activate_license( $value );

							return $value;
						},
					],
				],
			],
		] );
	}

	/**
	 * @return array<mixed>
	 */
	public function feed_settings_fields() {
		$fields = [
			[
				'title'  => esc_html__( 'WooCommerce Products', 'gs-product-configurator' ),
				'fields' => [
					[
						'name'  => 'attached_products',
						'type'  => 'feed_products',
						'label' => esc_html__( 'The following products are using this form.', 'gs-product-configurator' ),
					],
					[
						'type'          => 'hidden',
						'name'          => 'created_with_version',
						'default_value' => GSPC_VERSION,
					],
				],
			],
			[
				'title'  => esc_html__( 'WooCommerce Display', 'gs-product-configurator' ),
				'fields' => [
					[
						'name'          => 'display_price',
						'type'          => 'text',
						'label'         => esc_html__( 'Display Price', 'gs-product-configurator' ),
						'tooltip'       => '<h6>' . esc_html__( 'Display Price', 'gs-product-configurator' ) . '</h6>'
									. sprintf(
										// translators: %s is a list of merge tags
										esc_html( __( 'Often time with forms, the price is dependent on
						                   what is selected in fields or not the same as the price set on the product
						                   (e.g. deposit). This field will replace the price displayed by WooCommerce. It accepts the following merge tags: %s', 'gs-product-configurator' ) ),
										'<code>{price}</code>, <code>{regular_price}</code>, <code>{sale_price}</code>, and <code>{custom_price[NUMBER]}</code>'
									),
						'default_value' => '{price}',
					],
					[
						'name'          => 'item_meta_display',
						'type'          => 'radio',
						'label'         => esc_html__( 'Item Meta Display', 'gs-product-configurator' ),
						'tooltip'       => '<h6>' . esc_html__( 'Item Meta Display', 'gs-product-configurator' ) . '</h6>' . esc_html__( 'Select how the item meta should be displayed in the cart and order details.', 'gs-product-configurator' ),
						'choices'       => [
							[
								'label' => esc_html__( 'Default', 'gs-product-configurator' ),
								'value' => 'default',
							],
							[
								'label' => esc_html__( 'Custom', 'gs-product-configurator' ),
								'value' => 'custom',
							],
						],
						'horizontal'    => true,
						'default_value' => 'default',
						'fields'        => [
							[
								'name'       => 'item_meta_display_default_fields_mode',
								'type'       => 'select',
								'label'      => esc_html__( 'Item Meta Fields', 'gs-product-configurator' ),
								'choices'    => [
									[
										'label' => esc_html__( 'Include all fields', 'gs-product-configurator' ),
										'value' => 'all',
									],
									[
										'label' => esc_html__( 'Include all fields except', 'gs-product-configurator' ),
										'value' => 'include',
									],
									[
										'label' => esc_html__( 'Exclude all fields except', 'gs-product-configurator' ),
										'value' => 'exclude',
									],
								],
								'dependency' => [
									'live'   => true,
									'fields' => [
										[
											'field'  => 'item_meta_display',
											'values' => [ 'default' ],
										],
									],
								],
							],
							[
								'name'        => 'item_meta_display_default_fields[]',
								'type'        => 'select',
								'multiple'    => 'multiple',
								// @phpstan-ignore-next-line
								'choices'     => $this->get_form_fields_as_item_meta_choices( $this->get_current_form() ),
								'enhanced_ui' => true,
								'dependency'  => [
									'live'   => true,
									'fields' => [
										[
											'field'  => 'item_meta_display',
											'values' => [ 'default' ],
										],
										[
											'field'  => 'item_meta_display_default_fields_mode',
											'values' => [ 'include', 'exclude' ],
										],
									],
								],
							],
							[
								'name'       => 'item_meta_display_template',
								'type'       => 'textarea',
								'tooltip'    => '<h6>' . esc_html__( 'Item Meta Template', 'gs-product-configurator' ) . '</h6>' . esc_html__( 'Enter the template to use for displaying the item meta in the cart and order details.', 'gs-product-configurator' ),
								'class'      => 'medium merge-tag-support mt-position-right',
								'label'      => esc_html__( 'Item Meta Template', 'gs-product-configurator' ),
								'allow_html' => true,
								'dependency' => [
									'live'   => true,
									'fields' => [
										[
											'field'  => 'item_meta_display',
											'values' => [ 'custom' ],
										],
									],
								],
							],
						],
					],
				],
			],
		];

		$form = $this->get_current_form();

		$show_entries_section = rgpost( '_gform_setting_entry_item_quantity_mode' ) === 'entry_per_quantity';

		if ( $form ) {
			$feed_id = $this->_multiple_feeds ? $this->get_current_feed_id() : $this->get_default_feed_id( rgar( $form, 'id', 0 ) );

			/** @var GSPCFeed */
			$feed = $this->get_feed( $feed_id );

			// We deprecated Entry Per Quantity in GSPC 1.0 which is also the version we start tracking created_with_version.
			$show_entries_section = $this->get_entry_item_quantity_mode( $feed ) === 'entry_per_quantity';

			if ( rgpost( '_gform_setting_entry_item_quantity_mode' ) === 'entry_per_line_item' ) {
				$show_entries_section = false;
			}
		}

		if ( $show_entries_section ) {
			$fields[] = [
				'title'  => esc_html__( 'Entries', 'gs-product-configurator' ),
				'name'   => 'entries',
				'fields' => [
					[
						'type'          => 'radio',
						'label'         => esc_html__( 'Entry Quantity Mode', 'gs-product-configurator' ),
						'name'          => 'entry_item_quantity_mode',
						'default_value' => 'entry_per_quantity',
						'choices'       => [
							[
								'label'   => esc_html__( 'Entry per quantity (Deprecated; does not support cart item editing)', 'gs-product-configurator' ),
								'tooltip' => esc_html__( 'Match the number of entries created to the quantity entered.', 'gs-product-configurator' ),
								'value'   => 'entry_per_quantity',
							],
							[
								'label'   => esc_html__( 'Entry per line item', 'gs-product-configurator' ),
								'tooltip' => esc_html__( 'Create one entry per line item no matter the quantity.', 'gs-product-configurator' ),
								'value'   => 'entry_per_line_item',
							],
						],
					],
				],
			];
		}

		$fields[] = [
			'title'  => esc_html__( 'Form to Product Map', 'gs-product-configurator' ),
			'fields' => [
				// Field map using field_map to map weight, width, length, and height to fields
				[
					'name'        => 'productFieldMap',
					// This should probably be dynamic so people can map custom meta.
					'type'        => 'field_map',
					'key_field'   => [
						'title' => 'Product Field',
					],
					'value_field' => [
						'title' => 'Form Field',
					],
					/**
					 * Filters the product field map settings in the feed settings.
					 *
					 * @param array<array> $field_map The field map settings.
					 *
					 * @since 1.0-beta-1
					 */
					'field_map'   => apply_filters( 'gspc_feed_settings_product_field_map', [
						[
							'name'                => 'weight',
							'label'               => esc_html__( 'Weight', 'gs-product-configurator' ),
							'field_type'          => [ 'number' ],
							/**
							 * @see GS_Product_Configurator::filter_gform_field_map_choices()
							 */
							'exclude_field_types' => [ 'gspc_field_map_override', 'gspc_field_map_override_weight' ],
							'tooltip'             => '<h6>' . esc_html__( 'Weight', 'gs-product-configurator' ) . '</h6>' . esc_html__( 'Map a field value to the weight of the product, which can be used for shipping calculations.', 'gs-product-configurator' ),
						],
						[
							'name'                => 'length',
							'label'               => esc_html__( 'Length', 'gs-product-configurator' ),
							'field_type'          => [ 'number' ],
							/**
							 * @see GS_Product_Configurator::filter_gform_field_map_choices()
							 */
							'exclude_field_types' => [ 'gspc_field_map_override', 'gspc_field_map_override_length' ],
							'tooltip'             => '<h6>' . esc_html__( 'Length', 'gs-product-configurator' ) . '</h6>' . esc_html__( 'Map a field value to the length of the product, which can be used for shipping calculations.', 'gs-product-configurator' ),
						],
						[
							'name'                => 'width',
							'label'               => esc_html__( 'Width', 'gs-product-configurator' ),
							'field_type'          => [ 'number' ],
							/**
							 * @see GS_Product_Configurator::filter_gform_field_map_choices()
							 */
							'exclude_field_types' => [ 'gspc_field_map_override', 'gspc_field_map_override_width' ],
							'tooltip'             => '<h6>' . esc_html__( 'Width', 'gs-product-configurator' ) . '</h6>' . esc_html__( 'Map a field value to the width of the product, which can be used for shipping calculations.', 'gs-product-configurator' ),
						],
						[
							'name'                => 'height',
							'label'               => esc_html__( 'Height', 'gs-product-configurator' ),
							'field_type'          => [ 'number' ],
							/**
							 * @see GS_Product_Configurator::filter_gform_field_map_choices()
							 */
							'exclude_field_types' => [ 'gspc_field_map_override', 'gspc_field_map_override_height' ],
							'tooltip'             => '<h6>' . esc_html__( 'Height', 'gs-product-configurator' ) . '</h6>' . esc_html__( 'Map a field value to the height of the product, which can be used for shipping calculations.', 'gs-product-configurator' ),
						],
						[
							'name'                => 'product_image',
							'label'               => esc_html__( 'Product Image', 'gs-product-configurator' ),
							'field_type'          => [ 'fileupload', 'select', 'radio', 'product', 'option' ],
							/**
							 * @see GS_Product_Configurator::filter_gform_field_map_choices()
							 */
							'exclude_field_types' => [ 'gspc_field_map_override', 'gspc_field_map_override_product_image' ],
							'tooltip'             => '<h6>' . esc_html__( 'Product Image', 'gs-product-configurator' ) . '</h6>' . esc_html__( 'Map a file upload field to be used as the product image when displayed in the cart, receipt, and more.', 'gs-product-configurator' ),
						],
						[
							'name'       => 'quantity',
							'label'      => esc_html__( 'Quantity', 'gs-product-configurator' ),
							'field_type' => [ 'number' ],
							'tooltip'    => '<h6>' . esc_html__( 'Quantity', 'gs-product-configurator' ) . '</h6>' . esc_html__( 'Map a number field to replace the default WooCommerce quantity input.', 'gs-product-configurator' ),
						],
					] ),
				],
			],
		];

		$fields[] = [
			'title'  => esc_html__( 'Product Structured Data', 'gs-product-configurator' ),
			'fields' => [
				[
					'name'        => 'structured_data_override_enable',
					'type'        => 'checkbox',
					'description' => '<p>' . esc_html__( 'Products with attached forms will likely have prices that differ
							from the regular price of the product. Enable this option to specify custom prices to be
							used in structured data.', 'gs-product-configurator' ) . '</p>' .
						'<p>' . esc_html__( 'Note, if you use an SEO plugin, these settings may be overwritten.', 'gs-product-configurator' ) . '</p>',
					'choices'     => [
						[
							'label' => esc_html__( 'Override Structured Data', 'gs-product-configurator' ),
							'name'  => 'structured_data_override_enable',
						],
					],
				],
				[
					'name'          => 'structured_data_price_type',
					'label'         => esc_html__( 'Price Type', 'gs-product-configurator' ),
					'type'          => 'radio',
					'horizontal'    => true,
					'default_value' => 'flat',
					'dependency'    => [
						'live'   => true,
						'fields' => [
							[
								'field'  => 'structured_data_override_enable',
								'values' => [ 1 ],
							],
						],
					],
					'choices'       => [
						[
							'label' => esc_html__( 'Flat Price', 'gs-product-configurator' ),
							'value' => 'flat',
						],
						[
							'label' => esc_html__( 'Price Range', 'gs-product-configurator' ),
							'value' => 'range',
						],
					],
					'fields'        => [
						[
							'name'       => 'structured_data_price',
							'type'       => 'text',
							'input_type' => 'number',
							'label'      => esc_html__( 'Price', 'gs-product-configurator' ),
							'dependency' => [
								'live'   => true,
								'fields' => [
									[
										'field'  => 'structured_data_price_type',
										'values' => [ 'flat' ],
									],
								],
							],
						],
						[
							'name'       => 'structured_data_min_price',
							'type'       => 'text',
							'input_type' => 'number',
							'label'      => esc_html__( 'Minimum Price', 'gs-product-configurator' ),
							'dependency' => [
								'live'   => true,
								'fields' => [
									[
										'field'  => 'structured_data_price_type',
										'values' => [ 'range' ],
									],
								],
							],
						],
						[
							'name'       => 'structured_data_max_price',
							'type'       => 'text',
							'input_type' => 'number',
							'label'      => esc_html__( 'Maximum Price', 'gs-product-configurator' ),
							'dependency' => [
								'live'   => true,
								'fields' => [
									[
										'field'  => 'structured_data_price_type',
										'values' => [ 'range' ],
									],
								],
							],
						],
						[
							'name' => 'structured_data_price_addition_callout',
							'type' => 'html',
							'html' => '<p>' . esc_html__( 'Any prices here will be added on top of the product (or variation) price(s).', 'gs-product-configurator' ) . '</p>',
						],
					],
				],
			],
		];

		return $fields;
	}

	/**
	 * Get the entry item quantity mode for a feed.
	 *
	 * After version 1.0, we deprecated "Entry per Quantity" mode for a variety of reasons including, but not limited to:
	 *   * Most of the compatibility reasons why we leaned on it are other perks which are under our direct control
	 *     and can be accommodated to work with "Entry per Line Item" mode, such as GP Inventory.
	 *   * It gets extremely complicated with GP Nested Forms in terms of duplicating the child entries, removing them, etc.
	 *   * Cart Item Editing with multiple entries is complicated, especially with GPNF.
	 *   * It is a burden on the site database.
	 *
	 * @param GSPCFeed $feed The feed to get the entry item quantity mode for.
	 *
	 * @return string
	 *
	 * @since 1.0
	 */
	public function get_entry_item_quantity_mode( $feed ) {
		$created_with_version = rgars( $feed, 'meta/created_with_version' );

		if ( is_scalar( $created_with_version ) ) {
			$created_with_version = (string) $created_with_version;
		} else {
			$created_with_version = '';
		}

		$feed_created_before_10 = $created_with_version
			&& version_compare( $created_with_version, '1.0-beta-2', '>=' ) === false;

		$default = $feed_created_before_10 ? 'entry_per_quantity' : 'entry_per_line_item';

		// @phpstan-ignore-next-line
		return (string) rgars( $feed, 'meta/entry_item_quantity_mode', $default );
	}

	/**
	 * Gets all fields in a form and outputs them as choices for the settings framework.
	 *
	 * Note, unlike GFAddOn::get_form_fields_as_choices(), it only outputs one choice per field no matter how many
	 * inputs there are.
	 *
	 * @param GFForm $form The form to get fields from to populate choices.
	 *
	 * @return FieldMapChoice[]
	 */
	public function get_form_fields_as_item_meta_choices( $form ) {
		// Initialize choices array.
		$choices = [];

		if ( empty( $form['fields'] ) ) {
			return $choices;
		}

		/**
		 * Loop through form fields, add as choices.
		 *
		 * @var \GF_Field $field
		 */
		foreach ( $form['fields'] as $field ) {
			if ( ! is_scalar( $field->id ) ) {
				continue;
			}

			$choices[] = [
				'value' => (string) $field->id,
				'label' => strip_tags( GFCommon::get_label( $field ) ),
			];
		}

		return $choices;
	}

	/**
	 * Override the value choices for the product field map.
	 *
	 * We override it to be able to put in more requirements for fields to show up and also fix a bug with
	 * the placeholder.
	 *
	 * The way we do this is a bit hacky, unfortunately, but it's the only way I found to do it outside of creating
	 * a new Settings API field type.
	 *
	 * We add a filter to `gform_field_map_choices` that will run only if gspc_field_map_override is an excluded field
	 * type. Weird, I know.
	 *
	 * @param FieldMapChoices $choices         The choices for the field map.
	 * @param int   $form_id           The ID of the form.
	 * @param string $input_type       The input type.
	 * @param string[] $excluded_types The excluded types.
	 *
	 * @return FieldMapChoices
	 */
	public function filter_gform_field_map_choices( $choices, $form_id, $input_type, $excluded_types ) {
		if ( empty( $excluded_types ) || ! in_array( 'gspc_field_map_override', $excluded_types, true ) ) {
			return $choices;
		}

		// Get the field that this is overriding by searching excluded types for `gspc_field_map_override_NAME`.
		$override_field = null;

		foreach ( $excluded_types as $excluded_type ) {
			if ( strpos( $excluded_type, 'gspc_field_map_override_' ) === 0 ) {
				$override_field = substr( $excluded_type, strlen( 'gspc_field_map_override_' ) );
				break;
			}
		}

		// Fix placeholder bug depending on which setting this override is for.
		if ( $override_field && empty( $choices ) ) {
			switch ( $override_field ) {
				case 'length':
				case 'width':
				case 'height':
				case 'weight':
					$choices[] = [
						'label' => esc_html__( 'Select a Number Field', 'gs-product-configurator' ),
						'value' => '',
					];
					break;
			}
		}

		// Filter out Select/Radio fields for the 'product_image' field that do not have a `gspc_product_image` choice template.
		if ( $override_field === 'product_image' && ! empty( $choices['fields'] ) && ! empty( $choices['fields']['choices'] ) ) {
			$choices['fields']['choices'] = array_values( array_filter(
				$choices['fields']['choices'],
				function( $choice ) {
					if ( ! isset( $choice['type'] ) || ! in_array( $choice['type'], [ 'select', 'radio' ], true ) ) {
						return true;
					}

					if ( ! function_exists( 'gp_populate_anything' ) ) {
						return true;
					}

					$field = GFFormsModel::get_field( (int) rgget( 'id' ), $choice['value'] );

					// Ensure that choices are dynamically populated
					if ( ! $field || ! gp_populate_anything()->is_field_dynamically_populated( $field, 'choices' ) ) {
						return false;
					}

					// Ensure a choice template row for 'gspc_product_image' exists.
					// @phpstan-ignore-next-line
					if ( ! rgars( $field, 'gppa-choices-templates/gspc_product_image' ) ) {
						return false;
					}

					return true;
				}
			) );
		}

		return $choices;
	}

	/**
	 * Lists out the products that are attached to a feed.
	 *
	 * @param \GF_Field $field
	 * @param boolean $echo
	 *
	 * @return string|void
	 */
	public function settings_feed_products( $field, $echo = true ) {
		/** @var GFForm $form */
		$form    = $this->get_current_form();
		$feed_id = $this->get_default_feed_id( $form['id'] );

		$products = $this->product_form_lookup->get_feed_products( $form['id'], $feed_id );

		ob_start();
		?>
		<?php if ( empty( $products ) ) : ?>
			<p><?php esc_html_e( 'No products found.', 'gs-product-configurator' ); ?></p>
		<?php else : ?>
			<ul style="padding: 0 0 0 1rem;">
				<?php foreach ( $products as $product ) : ?>
					<li style="list-style: disc;">
						<a href="<?php echo esc_url( (string) get_edit_post_link( $product->get_id() ) ); ?>" target="_blank">
							<?php echo esc_html( $product->get_formatted_name() ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
		/** @var string */
		$html = ob_get_clean();

		if ( $echo ) {
			echo $html;
		} else {
			return $html;
		}
	}

	/**
	 * @return array<string, string>
	 */
	public function feed_list_columns() {
		return [
			'feedName' => esc_html__( 'Name', 'gs-product-configurator' ),
			'products' => esc_html__( 'Products', 'gs-product-configurator' ),
		];
	}

	/**
	 * Column for the feeds to show a count of products attached to a feed.
	 *
	 * @param GSPCFeed $feed
	 *
	 * @return string
	 */
	public function get_column_value_products( $feed ) {
		return (string) count( $this->product_form_lookup->get_feed_product_ids( $feed['form_id'], $feed['id'] ) );
	}

	/**
	 * Adds support for filtering the entry list by the order item ID.
	 *
	 * @param EntryListArgs $args
	 *
	 * @return EntryListArgs
	 */
	public function filter_entry_list( $args ) {
		$order_item_id = rgget( self::ENTRY_WC_ORDER_ITEM_ID );

		if ( ! $order_item_id ) {
			return $args;
		}

		// set field filters if not already set
		if ( ! isset( $args['search_criteria']['field_filters'] ) ) {
			$args['search_criteria']['field_filters'] = [];
		}

		$args['search_criteria']['field_filters'][] = [
			'key'   => self::ENTRY_WC_ORDER_ITEM_ID,
			'value' => $order_item_id,
		];

		return $args;
	}

	/**
	 * Run core Gravity Forms filters on the add-on display values.
	 *
	 * @param string $display_value
	 * @param \GF_Field $field
	 * @param GFEntry $entry
	 * @param GFForm $form
	 *
	 * @return string
	 */
	public function addon_display_value_core_filters( $display_value, $field, $entry, $form ) {
		return apply_filters( 'gform_entry_field_value', $display_value, $field, $entry, $form );
	}
}
