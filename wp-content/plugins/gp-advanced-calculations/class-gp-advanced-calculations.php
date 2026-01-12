<?php

if ( ! class_exists( 'GP_Plugin' ) ) {
	return;
}

// Stub ParseError for PHP <7.
if ( ! class_exists( 'ParseError' ) ) {
	class ParseError extends Exception {
	}
}

class GP_Advanced_Calculations extends GP_Plugin {

	private static $instance = null;

	protected $_version     = GP_ADVANCED_CALCULATIONS_VERSION;
	protected $_path        = 'gp-advanced-calculations/gp-advanced-calculations.php';
	protected $_full_path   = __FILE__;
	protected $_slug        = 'gp-advanced-calculations';
	protected $_title       = 'Gravity Wiz Advanced Calculations';
	protected $_short_title = 'Advanced Calculations';

	/* pi() only goes to 13 decimal places by default and does not match the JS output. */
	const PI_20_DECIMAL_PLACES = 3.14159265358979323846;

	public static function get_instance() {
		if ( self::$instance === null ) {
			self::$instance = new self;
		}

		return self::$instance;
	}

	public function minimum_requirements() {
		return array(
			'gravityforms' => array(
				'version' => '1.8',
			),
			'wordpress'    => array(
				'version' => '5.5',
			),
		);
	}

	public function pre_init() {
		parent::pre_init();

		require_once plugin_dir_path( __FILE__ ) . 'includes/functions.php';
	}

	public function init() {
		parent::init();

		load_plugin_textdomain( 'gp-advanced-calculations', false, basename( dirname( __file__ ) ) . '/languages/' );

		add_filter( 'gform_register_init_scripts', array( $this, 'add_init_script' ) );
		add_action( 'gform_field_advanced_settings', array( $this, 'output_formula_cheatsheet' ) );

		// Priority of 15 so plugins such as GPECF can do their replacements first
		add_filter( 'gform_calculation_formula', array( $this, 'process_calculation_formula' ), 15, 4 );
	}

	public function scripts() {
		$scripts = array(
			array(
				'handle'  => 'gp-advanced-calculations',
				'src'     => $this->get_base_url() . '/js/built/gp-advanced-calculations.js',
				'version' => $this->_version,
				'deps'    => array(),
				'enqueue' => array(
					array( $this, 'is_applicable_form' ),
				),
			),
			array(
				'handle'   => 'gp-advanced-calculations-form-editor',
				'src'      => $this->get_base_url() . '/js/built/gp-advanced-calculations-form-editor.js',
				'version'  => $this->_version,
				'callback' => array( $this, 'localize_form_editor_script' ),
				'deps'     => array( 'gform_gravityforms', 'jquery' ),
				'enqueue'  => array(
					array( 'admin_page' => array( 'form_editor' ) ),
				),
			),
		);

		return array_merge( parent::scripts(), $scripts );
	}

	public function localize_form_editor_script() {
		wp_localize_script( 'gp-advanced-calculations-form-editor', 'GPAC', array(
			'strings' => array(
				'formulaCheatsheet' => esc_html__( 'Formula Cheatsheet', 'gp-advanced-calculations' ),
				'cheatsheetTitle'   => esc_html__( 'GP Advanced Calculations Formula Cheatsheet', 'gp-advanced-calculations' ),
				'formulaError'      => esc_html__( '🚫️ There appears to be a problem with the formula.', 'gp-advanced-calculations' ),
				'formulaValid'      => esc_html__( '✅ The formula appears to be valid.', 'gp-advanced-calculations' ),
			),
		) );
	}

	function add_init_script( $form ) {

		if ( ! $this->is_applicable_form( $form ) ) {
			return;
		}

		$script = 'new GPAdvancedCalculations({ formId: ' . $form['id'] . ' });';
		$slug   = sprintf( 'gp_advanced_calculations_%d', $form['id'] );

		GFFormDisplay::add_init_script( $form['id'], $slug, GFFormDisplay::ON_PAGE_RENDER, $script );

	}

	function process_calculation_formula( $formula, $field, $form, $entry ) {

		$formula = $this->replace_shorthand_variables( $formula, $form, $field, $entry );
		$formula = $this->process_conditionals( $formula, $field, $form, $entry );
		$formula = $this->process_exponents( $formula, $field, $form, $entry );
		$formula = $this->process_functions( $formula, $field, $form, $entry );

		return $formula;
	}

	function process_conditionals( $formula, $field, $form, $entry ) {

		$pattern         = '/^if\s*\(([\s\S]+?)\)\s*:[\s]+(.+)[\s]+((?:elseif\s*\([\s\S]+?\)\s*:[\s]+.+[\s]+)*?)else\s*:[\s]+(.+)[\s]+endif\s*;/';
		$else_if_pattern = '/elseif\s*\(([\s\S]+?)\)\s*:[\s]+(.+)/';

		preg_match_all( $pattern, $formula, $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			$full_match = $match[0];
			$else_ifs   = $match[3];
			$statements = array();

			$statements[] = array(
				'tag'       => 'if',
				'condition' => $this->replace_calculation_variables( $match[1], $form, $field, $entry ),
				'formula'   => $match[2],
			);

			if ( $else_ifs ) {
				preg_match_all( $else_if_pattern, $else_ifs, $else_if_matches, PREG_SET_ORDER );

				foreach ( $else_if_matches as $else_if_match ) {
					$statements[] = array(
						'tag'       => 'elseif',
						'condition' => $this->replace_calculation_variables( $else_if_match[1], $form, $field, $entry ),
						'formula'   => $else_if_match[2],
					);
				}
			}

			$statements[] = array(
				'tag'       => 'else',
				'condition' => null,
				'formula'   => $match[4],
			);

			foreach ( $statements as $statement ) {
				$tag       = $statement['tag'];
				$condition = $statement['condition'];

				if ( $condition ) {
					$condition = $this->process_exponents( $condition, $field, $form, $entry );
					$condition = $this->process_functions( $condition, $field, $form, $entry );
				}

				if ( ( $tag === 'else' && $condition === null ) || ! ! $this->eval_formula( $condition, $field ) ) {
					$formula = str_replace( $full_match, $statement['formula'], $formula );
					break;
				}
			}
		}

		return $formula;
	}

	function process_exponents( $formula, $field, $form, $entry ) {

		$items     = $this->parse_formula( $formula );
		$processed = array();

		while ( ! empty( $items ) ) {

			$root_item = array_shift( $items );

			if ( $root_item['type'] !== 'operator' || $root_item['value'] !== '^' ) {
				$processed[] = $root_item;
				continue;
			}

			$target_depth = $root_item['depth'];

			// get the base: dip back into the processed items and find all items that are at the same or greater depth than our target
			$base = array();
			while ( ! empty( $processed ) ) {
				$item = array_pop( $processed );
				// accepts a single item at the same depth and only if an item of a greater depth has not already been added
				if ( $item['depth'] === $target_depth ) {
					if ( empty( $base ) ) {
						$base[] = $item;
					} else {
						$processed[] = $item;
					}
					break;
					// accepts multiple items at a greater depth
				} elseif ( $item['depth'] > $target_depth ) {
					$base[] = $item;
				} else {
					$processed[] = $item;
					break;
				}
			}
			$base = array_reverse( $base );

			// get the power: only the first item at target depth or all items below target depth
			$pow = array();
			while ( ! empty( $items ) ) {
				$item = array_shift( $items );
				// accepts a single item at the same depth and only if an item of a greater depth has not already been added
				if ( $item['depth'] === $target_depth ) {
					if ( empty( $pow ) ) {
						$pow[] = $item;
					} else {
						array_unshift( $items, $item );
					}
					break;
					// accepts multiple items at a greater depth
				} elseif ( $item['depth'] > $target_depth ) {
					$pow[] = $item;
					// if item is at a lesser depth, we're done collecting the pow. Add the current item back to the queue
					// so the outer while loop and loop for any other exponents.
				} else {
					array_unshift( $items, $item );
					break;
				}
			}

			$base = $this->build_formula( $base );
			$base = $this->replace_calculation_variables( $base, $form, $field, $entry );
			$base = $this->process_functions( $base, $field, $form, $entry );
			$base = $this->eval_formula( $base, $field );

			$pow = $this->build_formula( $pow );
			$pow = $this->replace_calculation_variables( $pow, $form, $field, $entry );
			$pow = $this->process_functions( $pow, $field, $form, $entry );
			$pow = $this->eval_formula( $pow, $field );

			$value = pow( $base, $pow );

			$root_item['value'] = $value;

			$processed[] = $root_item;
		}

		$formula = $this->build_formula( $processed );

		return $formula;
	}

	public function eval_formula( $formula, $field = null ) {
		return gpac_safe_eval_formula( $formula, $field, array( $this, 'log_formula_error' ) );
	}

	/**
	 * @param Exception $e
	 * @param GF_Field $field
	 *
	 * @return void
	 */
	public function log_formula_error( $e, $field = null ) {
		if ( $field ) {
			$this->log_debug( __METHOD__ . sprintf( '(): Formula field ID %d in form ID %d could not be parsed: "%s".', rgar( $field, 'id' ), rgar( $field, 'formId' ), $e->getMessage() ) );
		} else {
			$this->log_debug( __METHOD__ . sprintf( '(): Formula could not be parsed: "%s".', $e->getMessage() ) );
		}
	}

	function process_functions( $formula, $field, $form, $entry ) {

		$items = $this->parse_formula( $formula );

		// Short-circuit if there are no functions.
		if ( ! count( array_filter( $items, function( $item ) {
			return $item['type'] === 'function';
		} ) ) ) {
			return $formula;
		}

		$functions = array(
			'abs'     => function ( $value ) {
				return abs( $value );
			},
			'average' => function () {
				return array_sum( func_get_args() ) / count( func_get_args() );
			},
			'ceil'    => function ( $value ) {
				return ceil( $value );
			},
			'exp'     => function ( $value ) {
				return exp( $value );
			},
			'floor'   => function ( $value ) {
				return floor( $value );
			},
			'fv'      => function( $rate, $number_of_periods, $payment_amount, $present_value, $end_or_beginning = 0 ) {
				$pow = pow( 1 + $rate, $number_of_periods );

				if ( $rate ) {
					$fv = ( $payment_amount * ( 1 + $rate * $end_or_beginning ) * ( 1 - $pow ) / $rate ) - $present_value * $pow;
				} else {
					$fv = -1 * ( $present_value + $payment_amount * $number_of_periods );
				}

				return $fv;
			},
			'ln'      => function ( $value ) {
				return log( $value, M_E );
			},
			'log'     => function ( $value ) {
				return log( $value, 10 );
			},
			'max'     => function () {
				/*
				 * max and min will throw a TypeError if only given one argument that is not an array. We intentionally
				 * pass func_get_args() directly to always pass an array.
				 */
				return max( func_get_args() );
			},
			'min'     => function () {
				/*
				 * max and min will throw a TypeError if only given one argument that is not an array. We intentionally
				 * pass func_get_args() directly to always pass an array.
				 */
				return min( func_get_args() );
			},
			'pi'      => function () {
				return self::PI_20_DECIMAL_PLACES;
			},
			'round'   => function ( $value ) {
				// JavaScript half-rounding behaves differently from PHP's, and is not configurable.
				// As a result, we need to make PHP behave the same way that JS does.
				//
				// see: https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/Math/round#description
				return round( $value, 0, $value < 0 ? PHP_ROUND_HALF_DOWN : PHP_ROUND_HALF_UP );
			},
			'sqrt'    => function ( $value ) {
				return sqrt( $value );
			},
			'sin'     => function ( $value ) {
				return sin( $value );
			},
			'cos'     => function ( $value ) {
				return cos( $value );
			},
			'tan'     => function ( $value ) {
				return tan( $value );
			},
			'asin'    => function ( $value ) {
				return asin( $value );
			},
			'acos'    => function ( $value ) {
				return acos( $value );
			},
			'atan'    => function ( $value ) {
				return atan( $value );
			},
		);

		/**
		 * Filter the functions list used by GP Advanced Calculations on the backend (during submission). This
		 * hook needs to be used in conjunction with the `gpac_functions` JavaScript hook on the frontend.
		 *
		 * @since 1.0.21
		 *
		 * @param array $functions The functions list. The key is the function name and the value is a callable.
		 */
		$functions = apply_filters( 'gpac_functions', $functions );

		// Find the highest depth in the remaining items.
		$target_depth = max( array_map( function ( $item ) {
			return $item['depth'];
		}, $items ) );

		/*
		 * Work through the formula by highest depth and working our way down to the root.
		 *
		 * Find groups of items that are at the same depth and process them as a group and remove them from items.
		 */
		while ( count( array_filter( $items, function( $item ) {
			return isset( $item['processed_at_depth'] );
		} ) ) !== count( $items ) ) {
			// Find items at the target depth and stop when we find an item not in the current group.
			$group_items = array();

			/**
			 * @var int $index_to_insert_result_at
			 */
			$index_to_insert_result_at = null;

			for ( $i = 0; $i < count( $items ); $i ++ ) {
				// Skip items that were unset in a previous iteration.
				if ( empty( $items[ $i ] ) ) {
					continue;
				}

				$item = $items[ $i ];

				// Use GTE here in case there were a lot of parentheses and some items with inflated depths.
				if (
					$item['depth'] >= $target_depth &&
					( ! isset( $item['processed_at_depth'] ) ||
						$item['processed_at_depth'] !== $target_depth )
				) {
					$group_items[] = $item;
					$items[ $i ]   = null;

					if ( $index_to_insert_result_at === null ) {
						$index_to_insert_result_at = $i;
					}
				} elseif ( ! empty( $group_items ) ) {
					// Break out of the for loop if we find an item that is not in the current group.
					break;
				}
			}

			// No items found at this depth, reduce target depth and start at the top of the loop again.
			if ( empty( $group_items ) ) {
				$target_depth--;
				continue;
			}

			/*
			 * If there are is a function present, we need to split up the group into chunks and handle each.
			 */
			if ( in_array( 'function', array_column( $group_items, 'type' ) ) ) {
				$sub_groups = array( array() );

				foreach ( $group_items as $group_item ) {
					/*
					 * If the current item is a function and matches the current depth, create a new subgroup, so we can
					 * add arguments to the function in the next iterations of this for loop.
					 */
					if ( $group_item['type'] === 'function' && $group_item['depth'] === $target_depth ) {
						$sub_groups[]                             = array();
						$sub_groups[ count( $sub_groups ) - 1 ][] = $group_item;
						continue;
					}

					// Function arguments are at a depth of at least 1 greater than the function.
					if ( $group_item['depth'] > $target_depth ) {
						$sub_groups[ count( $sub_groups ) - 1 ][] = array_merge(
							$group_item,
							array(
								'non_function_item' => false,
							)
						);
					} else {
						/*
						 * If the last subgroup contains one item, it is a function without params, and we need to
						 * create a new subgroup.
						 */
						if ( count( $sub_groups[ count( $sub_groups ) - 1 ] ) === 1 ) {
							$sub_groups[] = array();
						}

						/*
						 * If the last subgroup item depth is greater than the current item depth, we need to create a
						 * new subgroup as we've likely encountered an operator following a function.
						 */
						if (
							! empty( $sub_groups[ count( $sub_groups ) - 1 ] ) &&
							$sub_groups[ count( $sub_groups ) - 1 ][ count( $sub_groups[ count( $sub_groups ) - 1 ] ) - 1 ]['depth'] > $group_item['depth']
						) {
							$sub_groups[] = array();
						}

						/*
						 * Items that are not part of a function need to be added into their own subgroup but with a
						 * flag to not touch them. We put them into a subgroup to re-add to items without losing their
						 * order.
						 */
						$sub_groups[ count( $sub_groups ) - 1 ][] = array_merge(
							$group_item,
							array(
								'non_function_item'  => true,
								'processed_at_depth' => $target_depth,
							)
						);
					}
				}

				// Create a new array to hold the results of the subgroups. This will be spliced back into items.
				$sub_group_items = array();

				foreach ( $sub_groups as $sub_group ) {
					if ( empty( $sub_group ) ) {
						continue;
					}

					/*
					 * If the subgroup contains non function items, just queue the subgroup items to be added back
					 * into items.
					 */
					if ( count( array_filter( $sub_group, function( $sub_group_item ) {
						return isset( $sub_group_item['non_function_item'] ) && $sub_group_item['non_function_item'];
					} ) ) ) {
						$sub_group_items = array_merge( $sub_group_items, $sub_group );
						continue;
					}

					$function_name = strtolower( $sub_group[0]['value'] );
					$function_args = array_filter( array_map( function ( $item ) use ( $form, $field, $entry ) {
						return $item['type'] === 'value' ? $this->replace_calculation_variables( $item['value'], $form, $field, $entry ) : null;
					}, array_slice( $sub_group, 1 ) ), array( $this, 'is_not_null' ) );

					if ( isset( $functions[ $function_name ] ) ) {
						try {
							// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
							$value = @call_user_func_array( $functions[ $function_name ], $function_args );
						} catch ( Exception $e ) {
							$this->log_formula_error( $e, $field );
							$value = 0;
						// phpcs:ignore
						} catch ( Error $e ) {
							$this->log_formula_error( $e, $field );
							$value = 0;
						}

						$sub_group_items[] = array(
							'processed_at_depth' => $target_depth,
							'depth'              => $target_depth,
							'type'               => 'value',
							'value'              => $value,
						);
					} else {
						$this->log_formula_error( new Exception( 'Unknown function: ' . $function_name ), $field );
					}
				}

				array_splice( $items, $index_to_insert_result_at, 0, $sub_group_items );

				$items = array_values( array_filter( $items, array( $this, 'is_not_null' ) ) );

				continue;
			}

			/*
			 * If there aren't any operators in this group, there is nothing to do at this point in the loop as
			 * functions will have already been processed and the only thing left are handling operators.
			 *
			 * Just mark the items as processed and re-add them to the items array, so they're handled at lower depths.
			 */
			if ( ! in_array( 'operator', array_column( $group_items, 'type' ) ) ) {
				// Re-add the items that were removed and mark them as processed.
				foreach ( $group_items as $i => $group_item ) {
					$group_items[ $i ]['processed_at_depth'] = $target_depth;
				}

				array_splice( $items, $index_to_insert_result_at, 0, $group_items );

				$items = array_values( array_filter( $items, array( $this, 'is_not_null' ) ) );

				continue;
			}

			/*
			 * At this point, we should have a mixture of values and operators that need their merge tags replaced
			 * and the results evaluated.
			 *
			 * We will create subgroups for each much like we do with functions. If there are no separators, then
			 * we will only have one subgroup.
			 */
			$sub_groups_seps = array( array() );

			foreach ( $group_items as $group_item ) {
				if ( $group_item['type'] === 'sep' ) {
					$sub_groups_seps[] = array();
				} else {
					$sub_groups_seps[ count( $sub_groups_seps ) - 1 ][] = $group_item;
				}
			}

			$sub_group_seps_items = array();

			foreach ( $sub_groups_seps as $sub_group ) {
				$contained = $this->replace_calculation_variables( $this->build_formula( $sub_group, $target_depth ), $form, $field, $entry );

				$sub_group_seps_items[] = array(
					'depth'              => $target_depth,
					'processed_at_depth' => $target_depth,
					'type'               => 'value',
					'value'              => $this->eval_formula( $contained, $field ),
				);
			}

			array_splice( $items, $index_to_insert_result_at, 0, $sub_group_seps_items );

			$items = array_values( array_filter( $items, array( $this, 'is_not_null' ) ) );
		}

		$formula = $this->build_formula( $items );

		return $formula;
	}

	/**
	 * Helper callback to filter out null values.
	 */
	function is_not_null( $v ) {
		return ! is_null( $v );
	}

	/**
	 * Moves the pointer forward when parsing the formula until the end of a specified pattern.
	 *
	 * char is always returned even if there's no match.
	 *
	 * @param  $formula string The formula being parsed.
	 * @param  $char    string The current character being read. Can be thought of as the pointer.
	 * @param  $pattern string The regular expression to find the end of the match.
	 */
	function match_until( $formula, $char, $pattern ) {
		if ( preg_match( $pattern, $formula, $last_letter, PREG_OFFSET_CAPTURE ) ) {
			$last_letter = strlen( $last_letter[0][0] );
			$value       = $char . substr( $formula, 0, $last_letter );
			$formula     = substr( $formula, $last_letter );
		} else {
			$value = $char;
		}

		return array(
			$formula,
			$value,
		);
	}

	function parse_formula( $formula ) {

		$formula = trim( preg_replace( '/\s+/', ' ', $formula ) );

		$items = array(); // 'group', 'value', 'operator'
		$depth = 0;

		while ( $formula !== '' ) {

			$char    = substr( $formula, 0, 1 );
			$formula = substr( $formula, 1 );

			// substr's behavior changed in PHP 8 (they claim), but I've seen behavior be different between PHP 5.6 and 7.3
			if ( $formula === false ) {
				$formula = '';
			}

			$item = array();

			if ( $char === '(' ) {
				$depth ++;
			} elseif ( $char === ')' ) {
				$depth --;
			} elseif ( in_array( $char, array( '*', '-', '+', '/', '^', '%' ), true ) ) {
				$item = array(
					'depth' => $depth,
					'type'  => 'operator',
					'value' => $char,
				);
			} elseif ( $char === '{' ) {
				$closing_brace = strpos( $formula, '}' );
				$value         = $char . substr( $formula, 0, $closing_brace + 1 );
				$formula       = substr( $formula, $closing_brace + 1 );
				$item          = array(
					'depth' => $depth,
					'type'  => 'value',
					'value' => $value,
				);
			} elseif ( $char === ',' ) {
				$item = array(
					'depth' => $depth,
					'type'  => 'sep',
					'value' => ',',
				);
			} elseif ( is_numeric( $char ) || $char === '.' ) {
				list( $formula, $value ) = $this->match_until( $formula, $char, '/^[0-9.]+/' ); // Includes decimals; could be stricter.

				$item = array(
					'depth' => $depth,
					'type'  => 'value',
					'value' => $value,
				);
			} elseif ( $char === "'" ) {
				list( $formula, $value ) = $this->match_until( $formula, $char, '/[^\\\\]+?\'/' );

				$item = array(
					'depth' => $depth,
					'type'  => 'value',
					'value' => $value,
				);
			} elseif ( $char === '"' ) {
				list( $formula, $value ) = $this->match_until( $formula, $char, '/[^\\\\]+?"/' );

				$item = array(
					'depth' => $depth,
					'type'  => 'value',
					'value' => $value,
				);
			} elseif ( (bool) preg_match( '/[a-zA-Z]/i', $char ) ) {
				list( $formula, $value ) = $this->match_until( $formula, $char, '/^[a-zA-Z]+/' );

				$item = array(
					'depth' => $depth,
					'type'  => 'function',
					'value' => $value,
				);
			} elseif ( (bool) preg_match( '/[<>!=]/', $char ) ) {
				list( $formula, $value ) = $this->match_until( $formula, $char, '/^=+/' );

				$item = array(
					'depth' => $depth,
					'type'  => 'comparisonOp',
					'value' => ' ' . $value . ' ',
				);
			} elseif ( (bool) preg_match( '/[&|]/', $char ) ) {
				list( $formula, $value ) = $this->match_until( $formula, $char, '/^[&|]+/' );

				/* char is always returned in match_until(). We can't do anything with a single & or | so we throw it out. */
				if ( strlen( $value ) === 1 ) {
					continue;
				}

				$item = array(
					'depth' => $depth,
					'type'  => 'logicalOp',
					'value' => ' ' . $value . ' ',
				);
			}

			if ( ! empty( $item ) ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * @param $parsed_formula
	 * @param $starting_depth
	 *
	 * @return string
	 */
	function build_formula( $parsed_formula, $starting_depth = 0 ) {

		$depth   = 0;
		$formula = '';

		foreach ( $parsed_formula as $item ) {

			/*
			 * Remove starting depth from the item. For instance, if we're taking only items from inside a
			 * function call, we give it the starting depth of the function to avoid building a formula that is wrapped
			 * in numerous parentheses.
			 */
			$item['depth'] -= $starting_depth;

			if ( $depth < $item['depth'] ) {
				$formula .= str_repeat( '(', $item['depth'] - $depth );
				$depth    = $item['depth'];
			} elseif ( $depth > $item['depth'] ) {
				$formula .= str_repeat( ')', $depth - $item['depth'] );
				$depth    = $item['depth'];
			}

			// Add whitespace around operators.
			if ( $item['type'] === 'operator' ) {
				$formula .= ' ' . $item['value'] . ' ';
			} else {
				$formula .= $item['value'];
			}
		}

		if ( $depth > 0 ) {
			$formula .= str_repeat( ')', $depth );
		}

		return $formula;
	}

	function handle_calculation_variable_replacement( $expr, $form, $field, $entry, $pattern, $replace_full_match = true ) {
		preg_match_all( $pattern, $expr, $matches, PREG_SET_ORDER );

		if ( is_array( $matches ) ) {
			foreach ( $matches as $match ) {
				list( $text, $input_id ) = $match;

				$merge_tag_field = GFAPI::get_field( $form, $input_id );

				$value = GFCommon::get_calculation_value( $input_id, $form, $entry, $field->numberFormat );

				/*
				 * Create $gf_merge_tag using the following thought process:
				 *
				 * 1. If this is a shorthand variable, construct new GF merge tag with ":value" appended.
				 * 2. If this is already a GF merge tag, do not append if ":value", ":label", ":choice_label"
				 *   (custom to GPAC as we default to adding :value), or ":price" are present.
				 */
				if (
					(
						strpos( $text, ':value' ) === false
							&& strpos( $text, ':label' ) === false
							&& strpos( $text, ':price' ) === false
							&& strpos( $text, ':choice_label' ) === false
					)
					||
					(
						strpos( $text, 'F' ) === 0
					)
				) {
					$gf_merge_tag = '{:' . $input_id . ':value}';
				} else {
					$gf_merge_tag = $text;
				}

				preg_match_all( '/{[^{]*?:(\d+(\.\d+)?)(:(.*?))?}/mi', $gf_merge_tag, $gf_merge_tag_matches, PREG_SET_ORDER );

				$value_string = GFCommon::replace_field_variable(
					$gf_merge_tag,
					$form,
					$entry,
					false,
					true,
					false,
					'text',
					$input_id,
					$gf_merge_tag_matches[0]
				);

				// Use format from merge tag field if available, fallback to field we're calculating.
				$number_format = rgar( $merge_tag_field, 'numberFormat', rgars( $field, 'numberFormat' ) );

				// If the $merge_tag_field is a pricing field, try converting the value to a number to strip currency, etc.
				// But only if it actually looks like a currency value (contains currency symbols or decimal formatting).
				if ( $merge_tag_field && GFCommon::has_currency_value( $merge_tag_field ) && GFCommon::is_numeric( $value_string, 'currency' ) ) {
					// Additional check: ensure the value actually looks like currency (has currency symbols, decimals, or comma separators).
					// This prevents alphanumeric values like "B2", "C3" from being converted to numbers.
					if ( preg_match( '/[\p{Sc}]/u', $value_string ) ) {
						$value_string_to_number = GFCommon::to_number( $value_string );

						if ( $value_string_to_number !== false ) {
							$value_string = $value_string_to_number;
						}
					}
				}

				/**
				 * Filter whether a number from a merge tag replacement should be cleaned (e.g. commas and currency removed).
				 *
				 * @since 1.1.6
				 *
				 * @param mixed $should_clean The value of the merge tag.
				 * @param mixed $value The value of the merge tag.
				 * @param string $value_string The string value of the merge tag.
				 * @param int $input_id The ID of the field.
				 * @param GF_Field $field The field object.
				 * @param array $form The form object.
				 * @param array $entry The entry object.
				 */
				$should_clean_merge_tag_value = gf_apply_filters( array( 'gpac_should_clean_merge_tag_value', $form['id'] ), true, $value, $value_string, $input_id, $field, $form, $entry );

				// Handle numbers like normal.
				if (
					(
						(
							(
								GFCommon::is_numeric( $value, $number_format ) ||
								GFCommon::is_numeric( $value )
							) &&
							GFCommon::is_numeric( $value_string, $number_format )
						) ||
						(
							$value === 0 &&
							$value_string === ''
						)
					) && $should_clean_merge_tag_value
				) {
					$value = apply_filters( 'gform_merge_tag_value_pre_calculation', $value, $input_id, rgar( $match, 4 ), $field, $form, $entry );

					// If the value starts with a decimal, add a leading zero.
					if ( strpos( $value, '.' ) === 0 ) {
						$value = '0' . $value;
					}
				} else {
					// For value comparison, we ensure that non-ASCII characters are preserved in their original form by using Unescaped Unicode.
					// Also slashes should be maintained in their original form for string comparisons.
					$value = json_encode( $value_string, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				}

				$expr = $replace_full_match
					? str_replace( $text, $value, $expr )
					/* Use negative lookahead to prevent partial matches. e.g. if replacing F4, don't replace F43. */
					: preg_replace( '/' . $text . '(?!\d)/', $value, $expr );
			}
		}

		return $expr;
	}

	function replace_calculation_variables( $expr, $form, $field, $entry ) {
		$expr    = trim( preg_replace( '/\s+/', ' ', $expr ) );
		$pattern = '/{[^{]*?:(\d+(\.\d+)?)(:(.*?))?}/mi';

		$expr = $this->handle_calculation_variable_replacement( $expr, $form, $field, $entry, $pattern );

		return $this->replace_shorthand_variables( $expr, $form, $field, $entry );
	}

	function replace_shorthand_variables( $expr, $form, $field, $entry ) {
		$pattern = '/F(\d+(?:\.\d+)?)/m';

		return $this->handle_calculation_variable_replacement( $expr, $form, $field, $entry, $pattern, false );
	}

	function is_applicable_form( $form ) {
		if ( empty( $form['fields'] ) ) {
			return false;
		}

		foreach ( $form['fields'] as $field ) {
			if ( $field->has_calculation() ) {
				return true;
			}
		}

		return false;
	}

	function output_formula_cheatsheet() {
		?>
		<div id="gpac_cheatsheet" style="display:none;">

			<style>
				#gpac-cheatsheet-content h2:first-child {
					margin-top: 0;
				}
				#gpac-cheatsheet-content p {
					padding: 0;
				}
				.gpac-operators {
					margin-bottom: calc( 1em + 10px );
				}
				th.gpac-operators-header,
				.gpac-operators tbody td:first-child {
					width: 5rem;
					text-align: center;
				}
			</style>

			<div id="gpac-cheatsheet-content">

				<h2><?php esc_html_e( 'Rules', 'gp-advanced-calculations' ); ?></h2>

				<ul class="description-list">
					<li><?php _e( 'Numbers must be entered as decimal dot format (good: <code>5.20</code>) and cannot include thousands separators (bad: <code>1,000</code>) or currency symbols (bad: <code>$10</code>).', 'gp-advanced-calculations' ); ?></li>
					<li><?php esc_html_e( 'Fields referenced in variables must be positioned before the calculation field and must not be hidden by conditional logic.', 'gp-advanced-calculations' ); ?></li>
				</ul>

				<p>
					<?php
					// translators: placeholder is a URL to Gravity Forms documentation
					printf( __( 'For a more exhaustive list of rules, see the official <a href="%s" target="_blank">Gravity Forms documentation</a>.', 'gp-advanced-calculations' ), 'https://docs.gravityforms.com/using-calculations/#:~:text=C)%20Final%20formula-,Number%20Formatting%20Rules,-This%20section%20explains' );
					?>
				</p>

				<h2><?php esc_html_e( 'Arithmetic', 'gp-advanced-calculations' ); ?></h2>

				<table class="gpac-operators widefat fixed">
					<thead>
					<tr>
						<th class="gpac-operators-header"><?php esc_html_e( 'Operator', 'gp-advanced-calculations' ); ?></th>
						<th><?php esc_html_e( 'Description', 'gp-advanced-calculations' ); ?></th>
					</tr>
					</thead>
					<tbody>
					<tr class="alternate">
						<td><strong class="code">+</strong></td>
						<td><?php esc_html_e( 'Add', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td><strong class="code">-</strong></td>
						<td><?php esc_html_e( 'Subtract', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td><strong class="code">*</strong></td>
						<td><?php esc_html_e( 'Multiply', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td><strong class="code">/</strong></td>
						<td><?php esc_html_e( 'Divide', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td><strong class="code">( )</strong></td>
						<td><?php esc_html_e( 'Parenthesis; enclose parts of the formula to be calculated first.', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td><strong class="code">%</strong></td>
						<td><?php esc_html_e( 'Modulo; returns the remainder of a division.', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td><strong class="code">^</strong></td>
						<td><?php esc_html_e( 'Exponentiation; raise a number to the power of an exponent.', 'gp-advanced-calculations' ); ?></td>
					</tr>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Field Variables', 'gp-advanced-calculations' ); ?></h2>

				<p><?php esc_html_e( 'Use values from other fields in your calculations. Fields may be referenced in various ways but they functionally identical. Use the style that makes your formula most readable.', 'gp-advanced-calculations' ); ?></p>

				<table class="widefat fixed">
					<thead>
					<tr>
						<th><?php esc_html_e( 'Style', 'gp-advanced-calculations' ); ?></th>
						<th><?php esc_html_e( 'Examples', 'gp-advanced-calculations' ); ?></th>
					</tr>
					</thead>
					<tbody>
					<tr class="alternate">
						<td><?php esc_html_e( 'Shorthand', 'gp-advanced-calculations' ); ?></td>
						<td><strong class="code">F1</strong>, <strong class="code">F2.3</strong></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Merge Tag', 'gp-advanced-calculations' ); ?></td>
						<td><strong class="code">{Field A:1}</strong>, <strong class="code">{Field B:2.3}</strong></td>
					</tr>
					<tr class="alternate">
						<td><?php esc_html_e( 'Abbreviated Merge Tag', 'gp-advanced-calculations' ); ?></td>
						<td><strong class="code">{:1}</strong>, <strong class="code">{:2.3}</strong></td>
					</tr>
					</tbody>
				</table>

				<p><?php _e( '<strong>Tip:</strong> Hover over shorthand and abbreviated merge tag variables in the formula editor to see the field\'s label.', 'gp-advanced-calculations' ); ?></p>

				<h2><?php esc_html_e( 'Conditional Statements', 'gp-advanced-calculations' ); ?></h2>

				<p><?php esc_html_e( 'Use conditional statements to specify different formulas to be used when different conditions are met. Conditions are evaluated from left to right, top to bottom. Multiple expressions/statements are allowed per block.', 'gp-advanced-calculations' ); ?></p>

				<h3><?php esc_html_e( 'if/else', 'gp-advanced-calculations' ); ?></h3>

				<pre class="code" style="padding: 1rem;background: #f5f5f5;border: 1px solid #d5d5d5;border-radius: 2px;">
if( F1 < 5.5 ):
	F1 * 50
else:
	0
endif;</pre>

				<h3><?php esc_html_e( 'if/elseif/else', 'gp-advanced-calculations' ); ?></h3>

				<pre class="code" style="padding: 1rem;background: #f5f5f5;border: 1px solid #d5d5d5;border-radius: 2px;">
if( F1 < 5.5 ):
	F1 * 50
elseif( F1 >= 10 ):
	F1 * 25
else:
	0
endif;</pre>

				<p><?php _e( '<strong>Tip:</strong> You may use as many elseif statements as needed.', 'gp-advanced-calculations' ); ?></p>

				<h3><?php esc_html_e( 'Conditional Operators', 'gp-advanced-calculations' ); ?></h3>

				<table class="gpac-operators widefat fixed">
					<thead>
					<tr>
						<th class="gpac-operators-header"><?php esc_html_e( 'Operator', 'gp-advanced-calculations' ); ?></th>
						<th><?php esc_html_e( 'Description', 'gp-advanced-calculations' ); ?></th>
					</tr>
					</thead>
					<tbody>
					<tr class="alternate">
						<td><strong class="code">==</strong></td>
						<td><?php esc_html_e( 'Equal to', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td><strong class="code">!=</strong></td>
						<td><?php esc_html_e( 'Not equal to', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td><strong class="code">&gt;</strong></td>
						<td><?php esc_html_e( 'Greater than', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td><strong class="code">&lt;</strong></td>
						<td><?php esc_html_e( 'Less than', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td><strong class="code">&gt;=</strong></td>
						<td><?php esc_html_e( 'Greater than or equal to', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td><strong class="code">&lt;=</strong></td>
						<td><?php esc_html_e( 'Less than or equal to', 'gp-advanced-calculations' ); ?></td>
					</tr>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Functions', 'gp-advanced-calculations' ); ?></h2>

				<table class="widefat fixed">
					<thead>
					<tr>
						<th><?php esc_html_e( 'Function/Usage', 'gp-advanced-calculations' ); ?></th>
						<th><?php esc_html_e( 'Description', 'gp-advanced-calculations' ); ?></th>
					</tr>
					</thead>
					<tbody>
					<tr class="alternate">
						<td>
							<strong class="code"><?php esc_html_e( 'abs( value )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns absolute value of a number', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td>
							<strong class="code"><?php esc_html_e( 'average( value1, [value2, ...] )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns the average value in the args', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td>
							<strong class="code"><?php esc_html_e( 'ceil( value )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Rounds number up to the next largest integer', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td>
							<strong class="code"><?php esc_html_e( 'exp( value )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns e^x, where e is Euler\'s number and x is the provided argument', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td>
							<strong class="code"><?php esc_html_e( 'floor( value )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns the largest integer less than or equal to a number', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td>
							<strong class="code"><?php esc_html_e( 'fv( rate, numberOfPeriods, paymentAmount, presentValue, [endOrBeginning] )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns the future value of an investment based on a constant interest rate', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td>
							<strong class="code"><?php esc_html_e( 'ln( value )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns the logarithm of a number, base e', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td>
							<strong class="code"><?php esc_html_e( 'log( value )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns the logarithm of a number, base 10', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td>
							<strong class="code"><?php esc_html_e( 'max( value1, [value2, ...] )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns the largest value in the list of arguments', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td>
							<strong class="code"><?php esc_html_e( 'min( value1, [value2, ...] )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns the smallest value in the list of arguments', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td>
							<strong class="code"><?php esc_html_e( 'round( value )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Rounds a number to the nearest integer', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr>
						<td>
							<strong class="code"><?php esc_html_e( 'pi()', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns pi (&pi;) to 20 decimal places.', 'gp-advanced-calculations' ); ?></td>
					</tr>
					<tr class="alternate">
						<td>
							<strong class="code"><?php esc_html_e( 'sqrt( value )', 'gp-advanced-calculations' ); ?></strong>
						</td>
						<td><?php esc_html_e( 'Returns square root of a number', 'gp-advanced-calculations' ); ?></td>
					</tr>
					</tbody>
				</table>

			</div>

		</div>
		<?php
	}

}

function gp_advanced_calculations() {
	return GP_Advanced_Calculations::get_instance();
}

GFAddon::register( 'GP_Advanced_Calculations' );
