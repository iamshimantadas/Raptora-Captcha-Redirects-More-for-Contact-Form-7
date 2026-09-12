/**
 * Raptora Lost Password Captcha JavaScript
 * 
 * @package Raptora
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        // Only run on lost password page
        if (!$('#raptora_lostpassword_captcha').length) {
            return;
        }

        // Refresh captcha on click
        $(document).on('click', '.raptora-lostpassword-refresh-captcha', function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $image = $button.closest('.raptora-lostpassword-captcha-container')
                               .find('.raptora-lostpassword-captcha-image');
            var $wrap = $button.closest('.raptora-lostpassword-captcha-wrap');
            
            // Add loading state
            $button.addClass('updating-message');
            $button.prop('disabled', true);
            
            // Show loading indicator on image
            $image.css('opacity', '0.5');
            
            $.post(
                raptoraLostPasswordCaptcha.ajaxurl,
                {
                    action: 'raptora_refresh_lostpassword_captcha',
                    nonce: raptoraLostPasswordCaptcha.nonce
                },
                function(response) {
                    if (response.success) {
                        $image.attr('src', response.data.image)
                              .attr('alt', raptoraLostPasswordCaptcha.refreshText);
                        
                        // Clear any previous captcha input
                        $('#raptora_lostpassword_captcha').val('');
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
        $(document).on('keydown', '.raptora-lostpassword-refresh-captcha', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                $(this).click();
            }
        });

        // Handle errors with wp-login.php
        if (window.location.search.indexOf('login_error') > -1) {
            // Refresh captcha if there was a login error
            setTimeout(function() {
                var $refreshBtn = $('.raptora-lostpassword-refresh-captcha');
                if ($refreshBtn.length) {
                    $refreshBtn.click();
                }
            }, 500);
        }

        // Auto-refresh captcha when page loads
        // This ensures a fresh captcha for each visit
        setTimeout(function() {
            var $refreshBtn = $('.raptora-lostpassword-refresh-captcha');
            if ($refreshBtn.length) {
                $refreshBtn.click();
            }
        }, 100);
    });

})(jQuery);