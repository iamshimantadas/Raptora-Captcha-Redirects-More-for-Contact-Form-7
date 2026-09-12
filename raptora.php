<?php
/**
 * Plugin Name: Raptora — Simple CAPTCHA. Stronger Security
 * Plugin URI: https://wordpress.org/plugins/raptora/
 * Description: Smart addons like page redirect, text captcha and many more in one platform for Contact Form 7.
 * Version: 1.0.2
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

// Plugin constants
define('RAPTORA_VERSION', '1.0.2');
define('RAPTORA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RAPTORA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('RAPTORA_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Load admin class
require_once RAPTORA_PLUGIN_DIR . 'admin/class-admin.php';

// Text captcha for cf7
require_once RAPTORA_PLUGIN_DIR . 'modules/text-captcha.php';

// login captcha
require_once RAPTORA_PLUGIN_DIR . 'modules/login-captcha.php';

// Load lost password captcha (works independently)
require_once RAPTORA_PLUGIN_DIR . 'modules/lostpassword-captcha.php';