/**
 * Raptora Captcha JavaScript
 * 
 * @package Raptora
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        // Refresh captcha on click
        $(document).on('click', '.raptora-refresh-captcha', function() {
            var wrapper = $(this).closest('.raptora-captcha-wrap');
            var $this = $(this);
            
            // Add loading state
            $this.addClass('spinner is-active');
            
            $.post(
                raptoraCaptcha.ajaxurl,
                {
                    action: 'raptora_refresh_captcha',
                    nonce: raptoraCaptcha.nonce
                },
                function(response) {
                    if (response.success) {
                        wrapper.find('.raptora-captcha-image')
                            .attr('src', response.data.image)
                            .attr('alt', raptoraCaptcha.refreshText);
                    }
                }
            )
            .always(function() {
                $this.removeClass('spinner is-active');
            });
        });

        // Also refresh on Enter/Space keypress for accessibility
        $(document).on('keydown', '.raptora-refresh-captcha', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                $(this).click();
            }
        });
    });

})(jQuery);