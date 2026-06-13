/**
 * Captcha functionality for Raptora
 * @package Raptora
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        
        // Validate that the localized object exists
        if (typeof raptoraCf7Captcha === 'undefined') {
            console.warn('Raptora CF7 Captcha: Localization data missing');
            return;
        }

        // Handle captcha refresh
        $(document).on('click', '.raptora-cf7-refresh-captcha', function(e) {
            e.preventDefault();
            
            var wrapper = $(this).closest('.raptora-cf7-captcha-wrap');
            var refreshButton = $(this);
            var nonce = raptoraCf7Captcha.nonce;
            var formId = wrapper.data('form-id') || '';
            
            // Validate wrapper exists
            if (!wrapper.length) {
                return;
            }
            
            // Add loading state
            refreshButton.addClass('dashicons-update spinning');
            refreshButton.prop('disabled', true);
            
            // Make AJAX request
            $.ajax({
                url: raptoraCf7Captcha.ajaxurl,
                type: 'POST',
                data: {
                    action: 'raptora_refresh_captcha',
                    nonce: nonce,
                    form_id: formId
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success && response.data.image) {
                        // Update captcha image
                        wrapper.find('.raptora-cf7-captcha-image')
                            .attr('src', response.data.image);
                        
                        // Update nonce field if new nonce is provided
                        if (response.data.nonce) {
                            wrapper.find('input[name="raptora_cf7_captcha_nonce"]')
                                .val(response.data.nonce);
                        }
                        
                        // Clear input field
                        wrapper.find('.raptora-cf7-captcha-input').val('');
                    } else {
                        var errorMsg = response.data && response.data.message 
                            ? response.data.message 
                            : raptoraCf7Captcha.strings.error;
                        alert(errorMsg);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Captcha refresh error:', error);
                    alert(raptoraCf7Captcha.strings.error);
                },
                complete: function() {
                    refreshButton.removeClass('dashicons-update spinning');
                    refreshButton.prop('disabled', false);
                }
            });
        });
    });

})(jQuery);

/**
 * Tag generator
 */
(function ($) {
    $('#tag-generator-panel-text-captcha-name').on('keyup change', function () {
        var name = $(this).val();
        var required = $('input[name="required"]').is(':checked');
        var tag = required ? '[text_captcha* ' + name + ']' : '[text_captcha ' + name + ']';
        $('input[name="text_captcha"]').val(tag);
    });

    $('input[name="required"]').on('change', function () {
        var name = $('#tag-generator-panel-text-captcha-name').val();
        var required = $(this).is(':checked');
        var tag = required ? '[text_captcha* ' + name + ']' : '[text_captcha ' + name + ']';
        $('input[name="text_captcha"]').val(tag);
    });
})(jQuery);