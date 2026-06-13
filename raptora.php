<?php
/**
 * Plugin Name: Raptora – Captcha, Redirects & More for Contact Form 7
 * Plugin URI: https://wordpress.org/plugins/raptora/
 * Description: Smart addons like page redirect, text captcha and many more in one platform for Contact Form 7.
 * Version: 1.0.0
 * Author: microcodes
 * Author URI: https://microcodes.in
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: raptora
 * Requires Plugins: contact-form-7
 * 
 * @package Raptora
 * 
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// plugin constants
define('RAPTORA_VERSION', '1.0.0');
define('RAPTORA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RAPTORA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('RAPTORA_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Session key constant (not session_start)
define('RAPTORA_SESSION_KEY', 'raptora_captcha_');

require_once RAPTORA_PLUGIN_DIR . 'includes/class-raptora-main.php';

// Initialize plugin
add_action('plugins_loaded', function () {
    // Plugin main initialize
    Raptora::get_instance();
});

// Add after the plugin constants
register_deactivation_hook(__FILE__, array('Raptora_Captcha', 'raptora_deactivate'));