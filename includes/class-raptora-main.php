<?php
/**
 * Main plugin class for Raptora
 * 
 * @package Raptora
 * @subpackage Includes
 * @since 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Load module classes
require_once RAPTORA_PLUGIN_DIR . 'includes/class-raptora-redirect.php';
require_once RAPTORA_PLUGIN_DIR . 'includes/class-raptora-captcha.php';

/**
 * Class Raptora
 * 
 * Main plugin class that initializes all modules
 * 
 * @since 1.0.0
 */
class Raptora {

    /**
     * Singleton instance of the class
     *
     * @since 1.0.0
     * @access private
     * @var Raptora|null
     */
    private static $raptora_instance = null;

    /**
     * Array of loaded modules
     *
     * @since 1.0.0
     * @access private
     * @var array
     */
    private $raptora_modules = array();

    /**
     * Constructor
     * 
     * @since 1.0.0
     * @access private
     */
    private function __construct() {
        $this->raptora_check_dependencies();
        $this->raptora_init_modules();
    }

    /**
     * Check if required plugins/dependencies are active
     * 
     * @since 1.0.0
     * @access private
     */
    private function raptora_check_dependencies() {
        // Check if Contact Form 7 is active
        if (!class_exists('WPCF7')) {
            add_action('admin_notices', array($this, 'raptora_cf7_missing_notice'));
            return;
        }
        
        // Check if Captcha library exists (for captcha module)
        if (!file_exists(RAPTORA_PLUGIN_DIR . 'vendor/autoload.php')) {
            add_action('admin_notices', array($this, 'raptora_captcha_library_missing_notice'));
        }
    }

    /**
     * Display notice if CF7 is missing
     * 
     * @since 1.0.0
     */
    public function raptora_cf7_missing_notice() {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <?php 
                echo wp_kses(
                    sprintf(
                        __('<strong>Raptora</strong> requires <strong>Contact Form 7</strong> plugin to be installed and activated. %s', 'raptora'),
                        '<a href="' . esc_url(admin_url('plugin-install.php?tab=search&s=Contact+Form+7')) . '">' . __('Install Contact Form 7', 'raptora') . '</a>'
                    ),
                    array(
                        'strong' => array(),
                        'a' => array('href' => array())
                    )
                );
                ?>
            </p>
        </div>
        <?php
    }
    
    /**
     * Display notice if Captcha library is missing
     * 
     * @since 1.0.0
     */
    public function raptora_captcha_library_missing_notice() {
        if (!current_user_can('install_plugins')) {
            return;
        }
        ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <?php 
                esc_html_e('<strong>Raptora</strong>: Captcha module requires the Gregwar/Captcha library. Please run "composer require gregwar/captcha" to install it.', 'raptora');
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Get singleton instance of the class
     *
     * @since 1.0.0
     * @access public
     * @static
     * @return Raptora Singleton instance
     */
    public static function get_instance() {
        if (null === self::$raptora_instance) {
            self::$raptora_instance = new self();
        }
        return self::$raptora_instance;
    }

    /**
     * Initialize all plugin modules
     * 
     * @since 1.0.0
     * @access private
     */
    private function raptora_init_modules() {
        // Only initialize modules if CF7 exists
        if (!class_exists('WPCF7')) {
            return;
        }

        // Initialize Redirect module
        if (class_exists('Raptora_Redirect')) {
            $this->raptora_modules['redirect'] = new Raptora_Redirect();
        }
        
        // Initialize Captcha module (only if library exists)
        if (class_exists('Raptora_Captcha') && file_exists(RAPTORA_PLUGIN_DIR . 'vendor/autoload.php')) {
            $this->raptora_modules['captcha'] = new Raptora_Captcha();
        }
        
    }

    /**
     * Get loaded modules
     * 
     * @since 1.0.0
     * @access public
     * @return array Loaded modules
     */
    public function raptora_get_modules() {
        return $this->raptora_modules;
    }
}