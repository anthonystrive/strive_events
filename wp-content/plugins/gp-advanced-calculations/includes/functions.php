<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates a formula using eval() and checks it against token_get_all() to ensure the formula is safe.
 *
 * @param string $formula
 * @param \GF_Field $field
 * @param callable $log_formula_error
 *
 * @return int|mixed
 */
function gpac_safe_eval_formula( $formula, $field, $log_formula_error ) {
	// If the formula is empty, return 0.
	if ( $formula === '' ) {
		return 0;
	}

	// If the formula is a single character and NOT a number, return 0.
	if ( strlen( $formula ) === 1 && ! is_numeric( $formula ) ) {
		call_user_func( $log_formula_error, new Exception( 'Formula is a single character and not a number.' ), $field );
		return 0;
	}

	// As an added precaution, block system(), exec(), and similar functions. Check for any amount of whitespace after the function name and before the opening parenthesis.
	if ( preg_match( '/\b(system|exec|shell_exec|passthru|proc_open|popen|pcntl_exec|eval|assert|include|require|include_once|require_once)\s*\(/i', $formula ) ) {
		call_user_func( $log_formula_error, new Exception( 'Disallowed function in the expression.' ), $field );
		return 0;
	}

	$allowed_tokens = array(
		T_OPEN_TAG,
		T_CONSTANT_ENCAPSED_STRING,
		T_WHITESPACE,
		T_IS_EQUAL,
		T_IS_NOT_EQUAL,
		T_IS_IDENTICAL,
		T_IS_NOT_IDENTICAL,
		T_IS_GREATER_OR_EQUAL,
		T_IS_SMALLER_OR_EQUAL,
		T_BOOLEAN_OR,
		T_BOOLEAN_AND,
		T_LNUMBER,
		T_DNUMBER,
	);

	if ( ! function_exists( 'token_get_all' ) ) {
		call_user_func( $log_formula_error, new Exception( 'token_get_all() is not available.' ), $field );
		return 0;
	}

	$tokens = token_get_all( "<?php $formula" );

	foreach ( $tokens as $token ) {
		if ( is_array( $token ) ) {
			if ( ! in_array( $token[0], $allowed_tokens ) ) {
				call_user_func( $log_formula_error, new Exception( 'Disallowed token in the expression: ' . json_encode( $token ) ), $field );
				return 0;
			}
		}

		// Disallow concatenation.
		if ( $token === '.' ) {
			call_user_func( $log_formula_error, new Exception( 'Disallowed concatenation in the expression.' ), $field );
			return 0;
		}

		// Disallow shorthand array syntax.
		if ( $token === '[' || $token === ']' ) {
			call_user_func( $log_formula_error, new Exception( 'Disallowed shorthand array syntax in the expression.' ), $field );
			return 0;
		}

		// Disallow ternary operator.
		if ( $token === '?' || $token === ':' ) {
			call_user_func( $log_formula_error, new Exception( 'Disallowed ternary operator in the expression.' ), $field );
			return 0;
		}
	}

	// Disallow hex values unless inside quotes (e.g. strings). Hex matches inside of quotes are allowed as they won't be eval()'d as hex but as normal strings.
	if ( preg_match( '/(?<!["\'])0x[0-9a-f]+(?!["\'])/i', $formula ) ) {
		call_user_func( $log_formula_error, new Exception( 'Disallowed hex value in the expression.' ), $field );
		return 0;
	}

	// Add a check for expressions like `${7*7}`
	if ( preg_match( '/\$\{.*}/', $formula ) ) {
		call_user_func( $log_formula_error, new Exception( 'Disallowed complex expression in the formula.' ), $field );
		return 0;
	}

	if ( $formula ) {
		$prev_reporting_level = error_reporting( 0 );

		// Split the formula into parts on OR (||)
		$formula_parts  = preg_split( '/\|\|/', $formula );
		$has_valid_part = false;

		foreach ( $formula_parts as $part ) {
			$part = trim( $part );

			// Regex to check for loose comparisons (==) between numeric and non-numeric types
			$is_bad = preg_match( '/(?:0|[1-9]\d*)\s*==\s*["\'][^\d"\']+["\']/', $part )
				|| preg_match( '/["\'][^\d"\']+["\']\s*==\s*(?:0|[1-9]\d*)/', $part );

			if ( ! $is_bad ) {
				$has_valid_part = true;
			}
		}

		// If all parts are bad then block, otherwise allow
		if ( ! $has_valid_part ) {
			return false;
		}

		try {
			// Eval is checked prior to eval-ing.
			// phpcs:ignore Squiz.PHP.Eval.Discouraged
			$result = eval( "return {$formula};" );
		} catch ( ParseError $e ) { // phpcs:ignore PHPCompatibility.Classes.NewClasses.parseerrorFound
			call_user_func( $log_formula_error, $e, $field );
			$result = 0;
		} catch ( Exception $e ) {
			call_user_func( $log_formula_error, $e, $field );
			$result = 0;
			// phpcs:ignore
		} catch ( DivisionByZeroError $e ) {
			call_user_func( $log_formula_error, $e, $field );
			$result = 0;
		} catch ( Throwable $e ) {
			call_user_func( $log_formula_error, $e, $field );
			$result = 0;
		}

		error_reporting( $prev_reporting_level );
	} else {
		$result = 0;
	}

	return $result;
}
