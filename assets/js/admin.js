/**
 * WB Ad Manager - Admin Scripts
 */
(function($) {
	'use strict';

	$(document).ready(function() {

		// Ad Type Tab Switching lives inline in class-admin.php's
		// render_settings_metabox() — it also syncs the Sizing/Placements
		// panels to the selected type, which this file has no access to.

		// Image Upload
		var wbamMediaFrame = null;
		$(document).on('click', '.wbam-upload-image', function(e) {
			e.preventDefault();

			// Check if wp.media is available.
			if (typeof wp === 'undefined' || typeof wp.media === 'undefined') {
				window.wbamToast.error(wbamAdmin.i18n.noMedia || 'Media library not loaded. Please refresh the page.');
				return;
			}

			var $button = $(this);
			var $field = $button.closest('.wbam-field');
			var $input = $field.find('input[type="url"]').first();
			var $preview = $field.find('.wbam-image-preview');
			var $removeBtn = $field.find('.wbam-remove-image');

			// Create frame if not exists or reuse.
			if (wbamMediaFrame) {
				wbamMediaFrame.off('select');
			}

			wbamMediaFrame = wp.media({
				title: typeof wbamAdmin !== 'undefined' ? wbamAdmin.i18n.selectImage : 'Select Image',
				button: { text: typeof wbamAdmin !== 'undefined' ? wbamAdmin.i18n.useImage : 'Use This Image' },
				library: { type: 'image' },
				multiple: false
			});

			wbamMediaFrame.on('select', function() {
				var attachment = wbamMediaFrame.state().get('selection').first().toJSON();
				var url = attachment.url;
				$input.val(url).trigger('change');
				$preview.html('<img src="' + url + '" alt="" />');
				$removeBtn.show();
			});

			wbamMediaFrame.open();
		});

		// Image Remove
		$(document).on('click', '.wbam-remove-image', function(e) {
			e.preventDefault();
			var $field = $(this).closest('.wbam-field');
			$field.find('input[type="url"]').first().val('').trigger('change');
			$field.find('.wbam-image-preview').empty();
			$(this).hide();
		});

		// Image size, read in the browser (owner decision, card 10344381767):
		// the preview already loads the image, so its real size is known here
		// for Media Library and pasted URLs alike, with no server fetch. Fills
		// Custom W x H only while the format is on Auto-detect; an owner's own
		// choice is never overridden. The save upgrades a matching size to
		// its named format.
		function detectImageSize(url) {
			var $format = $('#wbam_ad_format'),
				$note   = $('.wbam-sizing-detect'),
				i18n    = window.wbamFormatData ? window.wbamFormatData.i18n : null;

			// Auto-detect, or a value detection set earlier; never the owner's own pick.
			if (!url || !$format.length || !i18n || ($format.val() !== '' && !$format.data('wbamDetected'))) {
				return;
			}

			var img = new Image();
			img.onload = function() {
				if (!img.naturalWidth || !img.naturalHeight) {
					img.onerror();
					return;
				}
				$('input[name="wbam_ad_width"]').val(img.naturalWidth);
				$('input[name="wbam_ad_height"]').val(img.naturalHeight);
				// A size that is a named format shows its name now, not only
				// after save (matrix A15: 728x90 read "Custom size" until saved).
				// A 2x or 3x export of a named size is that size (format-match.js).
				var named = window.wbamFormatMatch(window.wbamFormatData.formats || {}, img.naturalWidth, img.naturalHeight);
				if (!$format.find('option[value="' + named + '"]').length) {
					named = 'custom';
				}
				$format.val(named).data('wbamDetected', true).trigger('change');
				$note.text(i18n.detected.replace('%1$d', img.naturalWidth).replace('%2$d', img.naturalHeight)).prop('hidden', false);
			};
			img.onerror = function() {
				$note.text(i18n.detectFailed).prop('hidden', false);
			};
			img.src = url;
		}

		// "Auto-detect from image" only on image ads (matrix A8).
		$(document).on('change', '.wbam-adtype-radio', function() {
			var $opt = $('#wbam_ad_format option[value=""]');
			$opt.text($opt.data('image' === this.value ? 'image-label' : 'other-label'));
			// An ad with no image has no size to read: until the owner picks a size,
			// it starts Responsive, not a fixed size with nothing in it (matrix A8).
			var $section = $('.wbam-sizing-section');
			if ('image' !== this.value && '1' === String($section.data('sizing-unset')) && !$('#wbam_ad_format').val()) {
				$('input[name="wbam_sizing_mode"][value="responsive"]').prop('checked', true).trigger('change');
			}
			// Recompute the fit line for the new type.
			$('#wbam_ad_format').trigger('change');
		});

		// The owner's own format choice ends auto-detection (a trigger() from
		// detection has no originalEvent).
		$(document).on('change', '#wbam_ad_format', function(e) {
			if (e.originalEvent) {
				$(this).removeData('wbamDetected');
			}
		});

		// Image URL manual input - update preview.
		$(document).on('input change', '#wbam_image_url', function(e) {
			// On change only (a finished paste or a Media pick), so a
			// half-typed URL never flashes 'Couldn't read'.
			if ('change' === e.type) {
				detectImageSize($(this).val().trim());
			}
			var url = $(this).val().trim();
			var $field = $(this).closest('.wbam-field');
			var $preview = $field.find('.wbam-image-preview');
			var $removeBtn = $field.find('.wbam-remove-image');

			if (url && url.match(/\.(jpg|jpeg|png|gif|webp|svg)$/i)) {
				$preview.html('<img src="' + url + '" alt="" />');
				$removeBtn.show();
			} else if (!url) {
				$preview.empty();
				$removeBtn.hide();
			}
		});

		// Placement Settings Toggle
		$(document).on('change', 'input[name="wbam_placements[]"]', function() {
			$('.wbam-paragraph-settings').toggle($('input[value="after_paragraph"]').is(':checked'));
			$('.wbam-activity-settings').toggle($('input[value="bp_activity"]').is(':checked'));
			$('.wbam-placement-settings').each(function() {
				var slug = $(this).data('placement');
				$(this).prop('hidden', ! $('input[name="wbam_placements[]"]').filter(function() {
					return this.value === slug;
				}).is(':checked'));
			});
		});

		// Option rows that only apply to one choice of a select, e.g. the
		// popup delay: data-wbam-show-when="select_id:value|value".
		$(document).on('change', '.wbam-placement-settings select', function() {
			$('[data-wbam-show-when]').each(function() {
				var rule = String($(this).data('wbam-show-when')).split(':');
				$(this).prop('hidden', rule[1].split('|').indexOf($('#' + rule[0]).val()) === -1);
			});
		});
		// Trigger on page load to show/hide settings based on initial state
		$('input[name="wbam_placements[]"]').first().trigger('change');

		// Display Rules
		$(document).on('change', 'input[name="wbam_display_rules[display_on]"]', function() {
			$('.wbam-conditional-section').removeClass('wbam-visible');
			$('.wbam-conditional-section[data-show-when="' + $(this).val() + '"]').addClass('wbam-visible');
		});
		$('input[name="wbam_display_rules[display_on]"]:checked').trigger('change');

		// Device Options
		$('.wbam-device-option').each(function() {
			$(this).toggleClass('wbam-selected', $(this).find('input').is(':checked'));
		});
		$(document).on('change', '.wbam-device-option input', function() {
			$(this).closest('.wbam-device-option').toggleClass('wbam-selected', $(this).is(':checked'));
		});

		// Geo Toggle
		$(document).on('change', '.wbam-geo-enable', function() {
			$('.wbam-geo-options').toggle($(this).is(':checked'));
		});

		// Code Editor
		if (typeof wbamCodeEditor !== 'undefined' && $('#wbam_code').length) {
			wp.codeEditor.initialize($('#wbam_code'), wbamCodeEditor);
		}

		// Copy URL to Clipboard
		$(document).on('click', '.wbam-copy-btn, .wbam-copy-url', function(e) {
			e.preventDefault();
			var url = $(this).data('clipboard') || $(this).data('url');
			var $btn = $(this);
			var originalHtml = $btn.html();

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(url).then(function() {
					$btn.html('<span class="dashicons dashicons-yes"></span>');
					setTimeout(function() {
						$btn.html(originalHtml);
					}, 1500);
				}).catch(function() {
					fallbackCopy(url, $btn, originalHtml);
				});
			} else {
				fallbackCopy(url, $btn, originalHtml);
			}
		});

		function fallbackCopy(text, $btn, originalHtml) {
			var $temp = $('<textarea>');
			$('body').append($temp);
			$temp.val(text).select();
			try {
				document.execCommand('copy');
				$btn.html('<span class="dashicons dashicons-yes"></span>');
				setTimeout(function() {
					$btn.html(originalHtml);
				}, 1500);
			} catch (err) {
				window.wbamToast.error((wbamAdmin.i18n.copyFailed || 'Copy failed. URL: %s').replace('%s', text));
			}
			$temp.remove();
		}

	});

})(jQuery);

/**
 * Searchable checkbox picker for multi-selects marked .wbam-select2.
 *
 * The markup always asked for Select2, which neither plugin ships, so the
 * pickers rendered as bare Ctrl-click lists. This keeps the original select
 * as the form field (same POST shape) and drives it from a filterable
 * checkbox list. A select with data-rest (wp/v2/pages, wp/v2/search,
 * wp/v2/categories, wp/v2/tags) also searches the REST API, so a site with thousands of pages
 * or tags only renders a first page.
 */
(function($) {
	'use strict';

	var cfg = window.wbamAdmin || {};
	var i18n = cfg.i18n || {};

	function addChoice($list, $select, value, label, checked) {
		var id = $select.attr('id') + '-opt-' + value;
		if ($list.find('#' + id).length) {
			return;
		}
		var $row = $('<label class="wbam-picker__item"></label>').attr('for', id);
		$('<input type="checkbox">').attr({ id: id, value: value }).prop('checked', !!checked).appendTo($row);
		$('<span></span>').text(label).appendTo($row);
		$list.append($row);
	}

	function enhance(select) {
		var $select = $(select);
		if ($select.data('wbamPicker')) {
			return;
		}
		$select.data('wbamPicker', true).addClass('wbam-picker__source').attr('aria-hidden', 'true').attr('tabindex', '-1');

		var $wrap = $('<div class="wbam-picker"></div>');
		var $search = $('<input type="search" class="wbam-picker__search">').attr({
			placeholder: $select.data('placeholder') || '',
			'aria-label': $select.data('placeholder') || ''
		});
		var $list = $('<div class="wbam-picker__list" role="group"></div>').attr('aria-label', $('label[for="' + select.id + '"]').text());
		var $empty = $('<p class="wbam-picker__empty"></p>').text(i18n.noMatches || 'No matches.').hide();

		// Selected first, so what is already chosen is visible without scrolling.
		$select.find('option:selected').each(function() {
			addChoice($list, $select, this.value, $(this).text().trim(), true);
		});
		$select.find('option:not(:selected)').each(function() {
			addChoice($list, $select, this.value, $(this).text().trim(), false);
		});

		$wrap.append($search, $list, $empty).insertAfter($select);

		$list.on('change', 'input', function() {
			var value = this.value;
			var $opt = $select.find('option').filter(function() { return this.value === value; });
			if (!$opt.length) {
				$opt = $('<option></option>').val(value).text($(this).next().text()).appendTo($select);
			}
			$opt.prop('selected', this.checked);
			$select.trigger('change');
		});

		function applyFilter() {
			var q = $.trim($search.val()).toLowerCase();
			var shown = 0;
			$list.children().each(function() {
				var match = !q || $(this).text().toLowerCase().indexOf(q) !== -1;
				$(this).toggle(match);
				shown += match ? 1 : 0;
			});
			$empty.toggle(0 === shown);
			return q;
		}

		var timer = null;
		$search.on('input', function() {
			var q = applyFilter();

			var route = $select.data('rest');
			if (!route || q.length < 2 || !cfg.restUrl) {
				return;
			}
			clearTimeout(timer);
			timer = setTimeout(function() {
				load({ search: q, per_page: 20 });
			}, 250);
		});

		function load(data) {
			return $.ajax({
				url: cfg.restUrl + $select.data('rest'),
				data: $.extend({ _fields: 'id,title,name' }, data),
				headers: { 'X-WP-Nonce': cfg.restNonce }
			}).done(function(items) {
				$.each(items || [], function(_, item) {
					// Posts carry title.rendered, search results a plain title, terms carry name.
					var raw = item.title ? ('string' === typeof item.title ? item.title : item.title.rendered) : item.name;
					var title = raw ? $('<div>').html(raw).text() : '#' + item.id;
					addChoice($list, $select, String(item.id), title, false);
				});
				applyFilter();
			});
		}

		// Scrolling to the end brings the next 50, so everything can be browsed without typing.
		var page = 0;
		var busy = false;
		$list.on('scroll', function() {
			if (busy || page < 0 || !$select.data('rest') || !cfg.restUrl || $.trim($search.val()) || this.scrollTop + this.clientHeight < this.scrollHeight - 40) {
				return;
			}
			busy = true;
			load({ per_page: 50, page: page + 1 }).done(function(items) {
				page = (items || []).length < 50 ? -1 : page + 1;
			}).fail(function(xhr) {
				// Past the last page the API answers 400; anything else may be tried again.
				page = 400 === xhr.status ? -1 : page;
			}).always(function() {
				busy = false;
			});
		});
	}

	$(function() {
		$('select[multiple].wbam-select2').each(function() {
			enhance(this);
		});
	});

	// Colour fields show their hex value beside the swatch (matrix A22).
	$(document).on('input change', '.wbam-color-field input[type="color"]', function () {
		$(this).siblings('.wbam-color-field__value').text(this.value);
	});

})(jQuery);
