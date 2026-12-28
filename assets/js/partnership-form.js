/**
 * Partnership Form JavaScript
 *
 * @package WB_Ad_Manager
 * @since   2.2.0
 */

(function($) {
	'use strict';

	$(document).ready(function() {
		var $form = $('#wbam-partnership-form');
		var $submitBtn = $form.find('.wbam-submit-btn');
		var $message = $form.find('.wbam-form-message');
		var $budgetFields = $('#wbam-budget-fields');
		var originalBtnText = $submitBtn.text();
		var submitted = false;
		var speed = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 300;
		// Server error "field" keys to their inputs.
		var fieldInputs = {
			name: '#wbam_partner_name',
			email: '#wbam_partner_email',
			website_url: '#wbam_partner_website',
			budget_max: '#wbam_budget_max'
		};

		// Show/hide budget fields based on partnership type
		$('#wbam_partnership_type').on('change', function() {
			var type = $(this).val();
			if (type === 'exchange') {
				$budgetFields.slideUp( speed );
			} else {
				$budgetFields.slideDown( speed );
			}
		}).trigger('change');

		// A field's error goes as soon as it is changed; either budget box
		// clears the pair's error, since the range is the two together.
		$form.on('input change', 'input, select, textarea', function() {
			var $scope = $(this).closest('.wbam-budget-row');
			var $fields = $scope.length ? $scope.find('[aria-invalid="true"]') : $(this).filter('[aria-invalid="true"]');
			$fields.each(function() {
				$('#' + $(this).attr('aria-describedby')).remove();
				$(this).removeAttr('aria-invalid aria-describedby');
			});
		});

		// Form submission
		$form.on('submit', function(e) {
			e.preventDefault();

			if (submitted) {
				return;
			}

			// Clear previous messages
			$message.removeClass('wbam-success wbam-error').attr('hidden', true).hide();
			clearFieldErrors();

			// Validate form
			if (!validateForm()) {
				return;
			}

			// Disable submit button
			$submitBtn.prop('disabled', true).text(wbamPartnership.i18n.submitting);

			// Prepare form data
			var formData = {
				action: 'wbam_submit_partnership',
				nonce: wbamPartnership.nonce,
				name: $('#wbam_partner_name').val(),
				email: $('#wbam_partner_email').val(),
				website_url: $('#wbam_partner_website').val(),
				partnership_type: $('#wbam_partnership_type').val(),
				target_post_id: $('#wbam_target_page').val() || '',
				anchor_text: $('#wbam_anchor_text').val(),
				budget_min: $('#wbam_budget_min').val(),
				budget_max: $('#wbam_budget_max').val(),
				message: $('#wbam_message').val(),
				partnership_id: $('#wbam_partnership_id').val() || ''
			};

			// Submit via AJAX
			$.ajax({
				url: wbamPartnership.ajaxUrl,
				type: 'POST',
				data: formData,
				success: function(response) {
					if (response.success) {
						submitted = true;
						showMessage(response.data.message, 'success');
						$form[0].reset();
						// Hide the fields and the Submit button: a second click on an
						// emptied form would replace the thank-you with an error.
						$form.find('.wbam-form-row').slideUp( speed );
					} else if (response.data && response.data.field && fieldInputs[response.data.field]) {
						showFieldError($(fieldInputs[response.data.field]), response.data.message);
					} else {
						showMessage((response.data && response.data.message) || wbamPartnership.i18n.error, 'error');
					}
				},
				error: function() {
					showMessage(wbamPartnership.i18n.error, 'error');
				},
				complete: function() {
					if (!submitted) {
						$submitBtn.prop('disabled', false).text(originalBtnText);
					}
				}
			});
		});

		/**
		 * Validate the form
		 */
		function validateForm() {
			var $name = $('#wbam_partner_name');
			var $email = $('#wbam_partner_email');
			var $website = $('#wbam_partner_website');
			var email = $email.val().trim();
			var website = $website.val().trim();

			// Required fields: the error goes on the first empty one.
			var $empty = [$name, $email, $website].filter(function($input) {
				return !$input.val().trim();
			});
			if ($empty.length) {
				showFieldError($empty[0], wbamPartnership.i18n.required);
				return false;
			}

			// Email validation
			var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
			if (!emailRegex.test(email)) {
				showFieldError($email, wbamPartnership.i18n.invalidEmail);
				return false;
			}

			// URL validation
			var urlRegex = /^https?:\/\/[^\s\/.]+\.[^\s]+/;
			if (!urlRegex.test(website)) {
				showFieldError($website, wbamPartnership.i18n.invalidUrl);
				return false;
			}

			// Budget range: "up to" never below "from". Hidden for exchanges.
			var min = $('#wbam_budget_min').val();
			var max = $('#wbam_budget_max').val();
			if ($budgetFields.is(':visible') && min !== '' && max !== '' && min !== undefined && max !== undefined && parseFloat(min) > parseFloat(max)) {
				showFieldError($('#wbam_budget_max'), wbamPartnership.i18n.budgetRange);
				return false;
			}

			return true;
		}

		/**
		 * Mark one field invalid and say why right under it.
		 */
		function showFieldError($input, text) {
			var id = $input.attr('id') + '-error';
			var $error = $('<p class="wbam-form-field__error"></p>').attr('id', id).text(text);
			$input.closest('.wbam-form-field').append($error);
			$input.attr({
				'aria-invalid': 'true',
				'aria-describedby': id
			}).trigger('focus');
		}

		function clearFieldErrors() {
			$form.find('.wbam-form-field__error').remove();
			$form.find('[aria-invalid]').removeAttr('aria-invalid aria-describedby');
		}

		/**
		 * Show message
		 */
		function showMessage(text, type) {
			$message
				.removeAttr('hidden')
				.removeClass('wbam-success wbam-error')
				.addClass('wbam-' + type)
				.html(text)
				.slideDown( speed );

			// Scroll to message
			$('html, body').animate({
				scrollTop: $message.offset().top - 100
			}, speed);
		}
	});

})(jQuery);
