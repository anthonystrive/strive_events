// eslint-disable-next-line import/no-unresolved
import './wc-edit-product.css';

const $ = window.jQuery;

// Show notice if selecting a GF form for the first time.
$(function () {
	$('#gspc_product_form_id').on('change', function () {
		toggleNoPriceNotice();

		const value = $(this).val()?.toString();

		$('#gspc_feed_button').hide();
		$('#gspc_product_form_id_notice').hide();

		if (value === '') {
			return;
		} else if (
			value === $('#gspc_feed_button').data('form-id')?.toString()
		) {
			$('#gspc_feed_button').show();
			return;
		}

		$('#gspc_product_form_id_notice').show();
	});

	// Show #gspc_no_price_configured_notice if the base price is empty.
	const toggleNoPriceNotice = () => {
		if (
			$('#gspc_product_form_id').val()?.toString() === '' ||
			$('#_regular_price').val()?.toString() !== '' ||
			$('select#product-type').val() === 'variable' ||
			$('select#product-type').val() === 'subscription' ||
			$('select#product-type').val() === 'variable-subscription' ||
			$('select#product-type').val() === 'booking'
		) {
			$('#gspc_no_price_configured_notice').hide();
			return;
		}

		$('#gspc_no_price_configured_notice').show();
	};

	toggleNoPriceNotice();

	$('#_regular_price').on('change', toggleNoPriceNotice);
});
