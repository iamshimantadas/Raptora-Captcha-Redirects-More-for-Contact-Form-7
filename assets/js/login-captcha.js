/**
 * Raptora Login Captcha JavaScript
 * 
 * @package Raptora
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        // Refresh captcha on click
        $(document).on('click', '.raptora-login-refresh-captcha', function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $image = $button.closest('.raptora-login-captcha-container')
                               .find('.raptora-login-captcha-image');
            var $wrap = $button.closest('.raptora-login-captcha-wrap');
            
            // Add loading state
            $button.addClass('updating-message');
            $button.prop('disabled', true);
            
            // Show loading indicator on image
            $image.css('opacity', '0.5');
            
            $.post(
                raptoraLoginCaptcha.ajaxurl,
                {
                    action: 'raptora_refresh_login_captcha',
                    nonce: raptoraLoginCaptcha.nonce
                },
                function(response) {
                    if (response.success) {
                        $image.attr('src', response.data.image)
                              .attr('alt', raptoraLoginCaptcha.refreshText);
                        
                        // Clear any previous captcha input
                        $('#raptora_login_captcha').val('');
                    }
                }
            )
            .always(function() {
                $button.removeClass('updating-message');
                $button.prop('disabled', false);
                $image.css('opacity', '1');
            });
        });

        // Enter key support for accessibility
        $(document).on('keydown', '.raptora-login-refresh-captcha', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                $(this).click();
            }
        });

        // Auto-refresh if captcha input has wrong value (optional)
        // Uncomment if you want to refresh after failed attempt
        /*
        $(document).on('submit', '#loginform', function() {
            var $captchaInput = $('#raptora_login_captcha');
            if ($captchaInput.length && !$captchaInput.val()) {
                // Refresh captcha on empty submission
                $('.raptora-login-refresh-captcha').click();
            }
        });
        */

        // Handle errors with wp-login.php
        if (window.location.search.indexOf('login_error') > -1) {
            // Refresh captcha if there was a login error
            setTimeout(function() {
                var $refreshBtn = $('.raptora-login-refresh-captcha');
                if ($refreshBtn.length) {
                    $refreshBtn.click();
                }
            }, 500);
        }
    });

})(jQuery);