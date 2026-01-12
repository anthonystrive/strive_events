<?php
namespace GS_Product_Configurator\Abstracts;

defined( 'ABSPATH' ) || die();

/**
 * Abstract class to allow intercepting specific WooCommerce templates using an output buffer.
 *
 * It can be useful for injecting content before the template is output as well as filtering the template contents.
 */
abstract class WC_Template_Intercept {
	/**
	 * @var bool Whether the template is being output buffered.
	 */
	public $output_buffer_active = false;

	public function __construct() {
		add_action( 'woocommerce_before_template_part', [ $this, 'before_template_part' ], PHP_INT_MAX, 4 );
		add_action( 'woocommerce_after_template_part', [ $this, 'after_template_part' ], -999, 4 );
	}

	/**
	 * Get the WooCommerce templates that this class should intercept.
	 *
	 * @return string[]
	 */
	abstract public function get_templates();

	/**
	 * Filter the contents of the template that is being intercepted.
	 *
	 * @param string $template
	 * @param string $template_name
	 * @param string $template_path
	 * @param string $located
	 * @param array<string, mixed> $args
	 *
	 * @return string
	 */
	abstract public function filter_template( $template, $template_name, $template_path, $located, $args );

	/**
	 * Runs before the output buffer is started. Return `false` to prevent output buffering on the template.
	 *
	 * This method is useful for running various checks and also outputting content before the template is output.
	 *
	 * @param string $template_name
	 * @param string $template_path
	 * @param string $located
	 * @param array<string, mixed> $args
	 *
	 * @return false|void
	 */
	abstract public function before_output_buffer( $template_name, $template_path, $located, $args );

	/**
	 * Runs during `woocommerce_before_template_part` and starts the output buffer if the template matches
	 * the provided list in `get_templates()`.
	 *
	 * If the `before_output_buffer` method exists, it will be called before the output buffer is started and
	 * output buffering can be cancelled by returning `false` from that method.
	 *
	 * @param string $template_name
	 * @param string $template_path
	 * @param string $located
	 * @param array<string, mixed> $args
	 *
	 * @return void
	 */
	public final function before_template_part( $template_name, $template_path, $located, $args ) {
		if ( ! in_array( $template_name, $this->get_templates() ) ) {
			return;
		}

		if ( $this->before_output_buffer( $template_name, $template_path, $located, $args ) === false ) {
			return;
		}

		ob_start();

		$this->output_buffer_active = true;
	}

	/**
	 * Runs during `woocommerce_after_template_part` and flushes the output buffer if the template matches and the
	 * output buffer is active from `before_template_part()`.
	 *
	 * If the `filter_template` method exists, it will be used to filter the template content. Additionally,
	 *the `gspc_template_override` filter will be applied to the template content.
	 *
	 * @param string $template_name
	 * @param string $template_path
	 * @param string $located
	 * @param array<string, mixed> $args
	 *
	 * @return void
	 */
	public final function after_template_part( $template_name, $template_path, $located, $args ) {
		if ( ! in_array( $template_name, $this->get_templates() ) || ! $this->output_buffer_active ) {
			return;
		}

		$flushed                    = ob_get_clean();
		$flushed                    = $flushed ?: '';
		$this->output_buffer_active = false;

		if ( method_exists( $this, 'filter_template' ) ) {
			$flushed = $this->filter_template( $flushed, $template_name, $template_path, $located, $args );
		}

		/**
		 * Filter the contents of an intercepted WooCommerce template.
		 *
		 * @param string $flushed The template contents.
		 * @param string $template_name The template name.
		 * @param string $template_path The template path.
		 * @param string $located The located template path.
		 * @param array<string, mixed> $args The template arguments.
		 *
		 * @since 1.0-beta-1
		 */
		$flushed = apply_filters( 'gspc_template_override', $flushed, $template_name, $template_path, $located, $args );

		echo $flushed;
	}
}
