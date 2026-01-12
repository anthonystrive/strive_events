<?php
namespace GS_Product_Configurator;

use GFAPI;

defined( 'ABSPATH' ) || die();

/**
 * Class to handle various additions to the WooCommerce admin such as product metaboxes to link products
 * with forms.
 *
 * @phpstan-type GSPCNotice array{
 *  classes?: string[],
 *  message: string,
 *  dismissible?: boolean,
 * }
 */
class WC_Admin {
	/**
	 * @var GSPCNotice[] Array of notices that will be shown.
	 */
	public $notices = [];

	/**
	 * @var string Input name only to be used in a POST request to handle associating a product with a form.
	 */
	const SETTING_KEY_PRODUCT_FORM_ID = 'gspc_product_form_id';

	/**
	 * @var string Transient key for one-time notices.
	 */
	const TRANSIENT_KEY_ONE_TIME_NOTICES = 'gspc_one_time_notices';

	public function __construct() {
		add_action( 'woocommerce_product_data_panels', [ $this, 'product_data_panels' ] );
		add_action( 'woocommerce_process_product_meta', [ $this, 'save_product_meta' ] );

		add_filter( 'woocommerce_product_data_tabs', [ $this, 'tab' ] );

		add_action( 'shutdown', [ $this, 'save_notices' ] );
		add_action( 'admin_notices', [ $this, 'show_one_time_notices' ] );

		add_action( 'woocommerce_after_order_itemmeta', [ $this, 'add_item_view_entry_link' ], 10, 3 );

		add_filter( 'woocommerce_admin_html_order_item_class', [ $this, 'add_gspc_class_to_order_items' ], 10, 3 );

		add_action( 'woocommerce_before_order_itemmeta', [ $this, 'maybe_output_custom_item_meta' ], 10, 3 );
	}

	/**
	 * Add product data tab.
	 *
	 * @param array<string, array{
	 *   label: string,
	 *   target: string,
	 *   class: string[]
	 * }> $product_data_tabs
	 *
	 * @return array<string, array{
	 *   label: string,
	 *   target: string,
	 *   class: string[]
	 * }>
	 */
	public function tab( $product_data_tabs ) {
		$product_data_tabs['gs-product-configurator'] = [
			'label'  => __( 'Gravity Forms', 'gs-product-configurator' ),
			'target' => 'gs_product_configurator',
			'class'  => [
				'show_if_simple',
				'show_if_variable',
				'show_if_appointment',
				'show_if_booking',
			],
		];

		return $product_data_tabs;
	}

	/**
	 * Display the product data panel.
	 *
	 * @return void
	 */
	public function product_data_panels() {
		global $post;
		$forms = GFAPI::get_forms( true, false, 'title' );

		$product = wc_get_product( $post );

		$product_form_id = $product ? gspc_get_product_form_id( $product ) : null;
		$product_feed    = $product && $product_form_id ? gspc_get_product_feed( $product ) : null;
		?>
		<div id="gs_product_configurator" class="panel woocommerce_options_panel">
			<div class="options_group">
				<?php
				woocommerce_wp_select( [
					'id'      => self::SETTING_KEY_PRODUCT_FORM_ID,
					'label'   => __( 'Form', 'gs-product-configurator' ),
					'options' => [ '' => __( 'Select a Form', 'gs-product-configurator' ) ] + wp_list_pluck( $forms, 'title', 'id' ),
					'value'   => $product_form_id,
					'class'   => 'wc-enhanced-select',
				] );
				?>
			</div>
			<?php if ( $product_feed ) : ?>
				<?php
				$feed_edit_url = add_query_arg( [
					'page'    => 'gf_edit_forms',
					'view'    => 'settings',
					'subview' => gs_product_configurator()->get_slug(),
					'id'      => $product_feed['form_id'],
				], admin_url( 'admin.php' ) );
				?>
				<div class="options_group" id="gspc_feed_button" data-form-id="<?php echo esc_attr( (string) $product_feed['form_id'] ); ?>">
					<p>
						<a href="<?php echo esc_url( $feed_edit_url ); ?>" target="_blank" class="button button-secondary">
							<?php esc_html_e( 'Open Product Configurator Settings', 'gs-product-configurator' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>

			<div id="gspc_product_form_id_notice" class="notice notice-alt inline">
				<p>
					<?php esc_html_e( 'Save this product to configure Product Configurator on the form.', 'gs-product-configurator' ); ?>
				</p>
			</div>

			<div id="gspc_no_price_configured_notice" class="notice notice-error inline">
				<p>
					<?php
					esc_html_e( 'The Regular Price is not configured on this product. The form may not show until it
					has been set. If you are basing the price off of the form total, set the Regular Price to 0.', 'gs-product-configurator' );
					?>
				</p>
			</div>
			
			<?php if ( $this->is_cart_or_checkout_using_blocks() ) : ?>
				<div id="gspc_no_price_configured_notice" class="notice notice-error inline" style="display: block;">
					<p>
						<?php
						esc_html_e(
							'Your checkout is using WooCommerce’s Cart and Checkout blocks which are not supported. WooCommerce’s blocks are still in early development and do not provide the necessary hooks.',
							'gs-product-configurator'
						);
						?>
					</p>
					<p>
						<b><?php esc_html_e( 'Solution:', 'gs-product-configurator' ); ?></b>
						<?php
						esc_html_e(
							'Use the classic shortcode for Cart and Checkout instead of blocks.',
							'gs-product-configurator'
						);
						?>
						<a href="<?php echo esc_url( 'https://woocommerce.com/document/woocommerce-store-editing/blocks/#reverting-to-the-classic-cart-and-checkout' ); ?>">
							<?php esc_html_e( 'Here’s a WooCommerce tutorial on how to do this.', 'gs-product-configurator' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Check whether the WooCommerce Cart or Checkout pages
	 * are using WooCommerce Blocks instead of shortcodes.
	 *
	 * @return bool True if either Cart or Checkout page uses blocks.
	 */
	function is_cart_or_checkout_using_blocks() {
		// Ensure WooCommerce is active and helper functions exist.
		if ( ! function_exists( 'wc_get_page_id' ) || ! function_exists( 'has_block' ) ) {
			return false;
		}

		$pages_to_check = array(
			'cart'     => 'woocommerce/cart',
			'checkout' => 'woocommerce/checkout',
		);

		foreach ( $pages_to_check as $page_key => $block_name ) {
			$page_id = wc_get_page_id( $page_key );

			if ( $page_id && $page_id > 0 ) {
				if ( \WC_Blocks_Utils::has_block_in_page( $page_id, $block_name ) ) {
					return true;
				}
			}
		}

		return false;
	}


	/**
	 * Save the additional product data.
	 *
	 * @param int $post_id
	 *
	 * @return void
	 */
	public function save_product_meta( $post_id ) {
		$product = wc_get_product( $post_id );

		if ( ! $product ) {
			return;
		}

		$form_id = (int) rgpost( self::SETTING_KEY_PRODUCT_FORM_ID );

		$this->update_product_form_attachment( $product, $form_id );
	}

	/**
	 * Handles attaching/detaching a product from a form.
	 *
	 * @param \WC_Product $product
	 * @param int|null $form_id
	 *
	 * @return void
	 */
	public function update_product_form_attachment( $product, $form_id ) {
		$feeds = gs_product_configurator()->get_feeds( $form_id );

		/*
		 * If the form is already associated with the submitted form ID, we don't need to save anything or
		 * show any notices.
		 */
		if ( $form_id === gspc_get_product_form_id( $product ) ) {
			return;
		}

		/**
		 * If the form ID is empty, only detach it. No need to show a notice.
		 */
		if ( empty( $form_id ) || ! is_scalar( $form_id ) ) {
			gs_product_configurator()->product_form_lookup->detach_product( $product );
			return;
		}

		$form_id = (int) $form_id;

		if ( empty( $feeds ) ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Creating new feed for form ' . $form_id );

			// Create a feed if one does not exist.
			$feed_id = $this->create_feed( $form_id, $product );

			// Add a notice to let the user know that a feed was created with a link to configure it.
			$this->notices[] = [
				'classes' => [ 'notice-success' ],
				'message' => sprintf(
					/* translators: %s: Feed edit URL. */
					esc_html__( 'Product Configurator has created a new feed for this product. %s', 'gs-product-configurator' ),
					sprintf(
						'<a href="%s">%s</a>',
						esc_url(
							add_query_arg(
								[
									'page'    => 'gf_edit_forms',
									'view'    => 'settings',
									'subview' => gs_product_configurator()->get_slug(),
									'id'      => $form_id,
								],
								admin_url( 'admin.php' )
							)
						),
						esc_html__( 'Configure the feed', 'gs-product-configurator' )
					)
				),
			];
		} else {
			// Otherwise just associate the product with the first feed.
			$feed_id = (int) $feeds[0]['id'];

			gs_product_configurator()->log_debug( __METHOD__ . '() Attaching product to form ' . $form_id . ' with feed ' . $feed_id );

			// Add a notice to let the user know that the product was attached to an existing feed.
			$this->notices[] = [
				'classes' => [ 'notice-success' ],
				'message' => sprintf(
					/* translators: %s: Feed edit URL. */
					esc_html__( 'Product Configurator has attached this product to an existing feed. %s', 'gs-product-configurator' ),
					sprintf(
						'<a href="%s">%s</a>',
						esc_url(
							add_query_arg(
								[
									'page'    => 'gf_edit_forms',
									'view'    => 'settings',
									'subview' => gs_product_configurator()->get_slug(),
									'id'      => $form_id,
								],
								admin_url( 'admin.php' )
							)
						),
						esc_html__( 'Configure the feed', 'gs-product-configurator' )
					)
				),
			];
		}

		if ( ! is_wp_error( $feed_id ) ) {
			gs_product_configurator()->product_form_lookup->detach_product( $product );
			gs_product_configurator()->product_form_lookup->attach_product( $product, $form_id, $feed_id );
		}
	}

	/**
	 * Creates a new GSPC feed for a form.
	 *
	 * @param GFForm|int $form_or_id
	 * @param \WC_Product $product
	 *
	 * @return int|\WP_Error
	 */
	public function create_feed( $form_or_id, $product ) {
		$form_id = is_array( $form_or_id ) ? $form_or_id['id'] : $form_or_id;

		return GFAPI::add_feed( (int) $form_id, [
			'feedName'             => $product->get_name(),
			'created_with_version' => GSPC_VERSION,
		], gs_product_configurator()->get_slug() );
	}

	/**
	 * Save any one-time notices that were added so they can be shown on the next page load.
	 *
	 * @return void
	 */
	public function save_notices() {
		if ( ! empty( $this->notices ) ) {
			set_transient( self::TRANSIENT_KEY_ONE_TIME_NOTICES, $this->notices );
		}
	}

	/**
	 * Outputs one-time notices. Currently only used when saving a product and attaching it to a product.
	 *
	 * @return void
	 */
	public function show_one_time_notices() {
		/** @var GSPCNotice[] $notices */
		$notices = get_transient( self::TRANSIENT_KEY_ONE_TIME_NOTICES );

		if ( empty( $notices ) ) {
			return;
		}

		foreach ( $notices as $notice ) {
			$classes = [ 'notice' ];

			if ( ! empty( $notice['classes'] ) ) {
				$classes = array_merge( $classes, $notice['classes'] );
			}

			?>
			<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
				<p><?php echo wp_kses_post( $notice['message'] ); ?></p>
			</div>
			<?php
		}

		delete_transient( self::TRANSIENT_KEY_ONE_TIME_NOTICES );
	}

	/**
	 * Displays a link after the item meta to allow for easy navigation to the Gravity Forms
	 * entry (or entries if there is multiple quantity).
	 *
	 * @param int $item_id
	 * @param \WC_Order_Item_Product $item
	 * @param \WC_Product $product
	 *
	 * @return void
	 */
	public function add_item_view_entry_link( $item_id, $item, $product ) {
		$item    = WC_Order_Item::from( $item );
		$entries = $item->get_entries();

		if ( empty( $entries ) ) {
			return;
		}

		if ( count( $entries ) === 1 ) {
			$entry = $entries[0];

			$entry_url = esc_attr( add_query_arg(
				[
					'page' => 'gf_entries',
					'view' => 'entry',
					'id'   => $entry['form_id'],
					'lid'  => $entry['id'],
				],
				admin_url( 'admin.php' )
			) );

			echo sprintf(
				'<span class="dashicons dashicons-cart" style="width: 16px;height:16px;font-size: 16px;"></span> <a href="%s" class="gspc-view-entry">%s</a>',
				$entry_url,
				esc_html__( 'View Gravity Forms Entry', 'gs-product-configurator' )
			);
		} else {
			$entries_url = esc_attr( add_query_arg(
				[
					'page' => 'gf_entries',
					'id'   => $entries[0]['form_id'],
					\GS_Product_Configurator::ENTRY_WC_ORDER_ITEM_ID => $item_id,
				],
				admin_url( 'admin.php' )
			) );

			echo sprintf(
				'<span class="dashicons dashicons-cart" style="width: 16px;height:16px;font-size: 16px;"></span> <a href="%s" class="gspc-view-entry gspc-view-entries">%s</a>',
				$entries_url,
				esc_html__( 'View Gravity Forms Entries', 'gs-product-configurator' )
			);
		}
	}

	/**
	 * Adds a class to individual order items in the order admin screen so we can disable editing meta for items
	 * with GSPC feeds attached.
	 *
	 * Additionally, we add a class if the item meta display is set to custom so we can hide the default meta.
	 *
	 * @param string $class The classes to apply to the row.
	 * @param \WC_Order_Item $item The order item.
	 * @param \WC_Order $order The order the item is in.
	 *
	 * @return string
	 */
	public function add_gspc_class_to_order_items( $class, $item, $order ) {
		if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
			return $class;
		}

		/** @var WC_Order_Item */
		$gspc_order_item = WC_Order_Item::from( $item );

		if ( ! empty( $gspc_order_item->get_entry_ids() ) ) {
			$class .= ' gspc-order-item';
		}

		// Determine if the item meta is set to custom by looking at the feed.
		$feed = $gspc_order_item->get_feed();

		/** @phpstan-ignore-next-line */
		if ( rgars( $feed, 'meta/item_meta_display' ) === 'custom' ) {
			$class .= ' gspc-order-item-meta-custom';
		}

		return $class;
	}

	/**
	 * Output the custom item meta display for order items in the admin if the feed is configured to do so.
	 *
	 * Unfortunately, the only way to do this that I've found is to use `woocommerce_before_order_itemmeta` and then
	 * hide the default meta using CSS.
	 *
	 * @param int $item_id The order item ID.
	 * @param \WC_Order_Item $item The order item.
	 * @param \WC_Product $product The product.
	 *
	 * @return void
	 */
	public function maybe_output_custom_item_meta( $item_id, $item, $product ) {
		if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
			return;
		}

		/** @var WC_Order_Item */
		$gspc_order_item = WC_Order_Item::from( $item );

		if ( empty( $gspc_order_item->get_entry_ids() ) ) {
			return;
		}

		// Determine if the item meta is set to custom by looking at the feed.
		$feed = $gspc_order_item->get_feed();

		if ( ! $feed || rgars( $feed, 'meta/item_meta_display' ) !== 'custom' ) {
			return;
		}

		echo gs_product_configurator()->wc_cart_item_data_display->render_item_meta_template( $feed, $gspc_order_item );
	}
}
