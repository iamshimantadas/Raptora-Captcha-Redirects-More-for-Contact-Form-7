<?php
/**
 * Lost Password Captcha Module for Raptora
 * 
 * @package Raptora
 * @subpackage Modules
 */

namespace Raptora\Modules;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Load Composer autoloader
require_once RAPTORA_PLUGIN_DIR . 'vendor/autoload.php';

use Gregwar\Captcha\CaptchaBuilder;
use Gregwar\Captcha\PhraseBuilder;

/**
 * Lost Password Captcha Handler Class
 * 
 * @since 1.0.0
 */
class LostPasswordCaptcha {
    
    /**
     * @var int Captcha length
     */
    private $captcha_length = 5;
    
    /**
     * @var string Allowed characters for captcha
     */
    private $allowed_chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    
    /**
     * @var int Captcha width
     */
    private $captcha_width = 180;
    
    /**
     * @var int Captcha height
     */
    private $captcha_height = 50;
    
    /**
     * @var string Session key for captcha storage
     */
    private $session_key = 'raptora_lostpassword_captcha';
    
    /**
     * @var string Option key for enable/disable
     */
    private $option_key = 'raptora_lostpassword_captcha_enabled';
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }
    
    /**
     * Initialize all hooks
     */
    private function init_hooks() {
        // Start session
        add_action('init', [$this, 'start_session'], 1);
        
        // Check if enabled
        if (!$this->is_enabled()) {
            return;
        }
        
        // Add captcha to lost password form
        add_action('lostpassword_form', [$this, 'render_lostpassword_captcha']);
        
        // Validate lost password captcha
        add_action('lostpassword_post', [$this, 'validate_lostpassword_captcha'], 10, 1);
        
        // AJAX refresh for lost password page
        add_action('wp_ajax_raptora_refresh_lostpassword_captcha', [$this, 'refresh_captcha']);
        add_action('wp_ajax_nopriv_raptora_refresh_lostpassword_captcha', [$this, 'refresh_captcha']);
        
        // Enqueue assets for lost password page
        add_action('login_enqueue_scripts', [$this, 'enqueue_assets']);
        
        // Add settings to WordPress admin
        // add_action('admin_init', [$this, 'register_settings']);
        // add_action('admin_menu', [$this, 'add_settings_page']);
        
        // Add error messages to lost password form
        add_filter('lostpassword_errors', [$this, 'add_lostpassword_errors'], 10, 1);
    }
    
    /**
     * Start PHP session
     */
    public function start_session() {
        if (!session_id() && !headers_sent()) {
            session_start();
        }
    }
    
    // /**
    //  * Check if lost password captcha is enabled
    //  * 
    //  * @return bool
    //  */
    // private function is_enabled() {
    //     return (bool) get_option($this->option_key, true);
    // }

    /**
     * Check if lost password captcha is enabled
     * @since 1.0.2
     * @return bool
     */
    private function is_enabled() {
        return (bool) get_option('raptora_lostpassword_captcha_enabled', true);
    }
    
    /**
     * Generate captcha builder instance
     * 
     * @return CaptchaBuilder
     */
    private function get_captcha_builder() {
        $phrase_builder = new PhraseBuilder(
            $this->captcha_length,
            $this->allowed_chars
        );
        
        return new CaptchaBuilder(null, $phrase_builder);
    }
    
    /**
     * Store captcha in session
     * 
     * @param CaptchaBuilder $builder
     */
    private function store_captcha($builder) {
        $_SESSION[$this->session_key] = $builder->getPhrase();
    }
    
    /**
     * Check if we're on the lost password page
     * 
     * @return bool
     */
    private function is_lostpassword_page() {
        $current_action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : '';
        return in_array($current_action, ['lostpassword', 'rp', 'resetpass']);
    }
    
    /**
     * Render captcha on lost password form
     */
    public function render_lostpassword_captcha() {
        // Only show on lost password page
        if (!$this->is_lostpassword_page()) {
            return;
        }
        
        // Don't show on reset password page (after clicking the email link)
        $current_action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : '';
        if (in_array($current_action, ['rp', 'resetpass'])) {
            return;
        }
        
        $builder = $this->get_captcha_builder();
        $builder->build($this->captcha_width, $this->captcha_height);
        
        $this->store_captcha($builder);
        ?>
        <p class="raptora-lostpassword-captcha-wrap">
            <label for="raptora_lostpassword_captcha">
                <?php esc_html_e('Captcha', 'raptora'); ?>
                <span class="required">*</span>
            </label>
            
            <span class="raptora-lostpassword-captcha-container">
                <img class="raptora-lostpassword-captcha-image" 
                     src="<?php echo esc_attr($builder->inline()); ?>" 
                     alt="<?php esc_attr_e('Captcha', 'raptora'); ?>" />
                
                <button type="button" 
                        class="raptora-lostpassword-refresh-captcha button button-secondary" 
                        aria-label="<?php esc_attr_e('Refresh captcha', 'raptora'); ?>">
                    <span class="dashicons dashicons-image-rotate"></span>
                </button>
            </span>
            
            <input type="text" 
                   name="raptora_lostpassword_captcha" 
                   id="raptora_lostpassword_captcha" 
                   class="input" 
                   value="" 
                   size="20" 
                   autocomplete="off" 
                   placeholder="<?php esc_attr_e('Enter captcha code', 'raptora'); ?>" 
                   required />
        </p>
        <?php
    }
    
    /**
     * Validate captcha on lost password submission
     * 
     * @param WP_Error $errors Error object
     * @return WP_Error Modified error object
     */
    public function validate_lostpassword_captcha($errors) {
         // Skip for AJAX requests
        if (defined('DOING_AJAX') && DOING_AJAX) {
            return $errors;
        }
        
        // Skip for REST API requests
        if ($this->is_rest_request()) {
            return $errors;
        }
        
        // Skip for WP-CLI
        if (defined('WP_CLI') && WP_CLI) {
            return $errors;
        }
        
        // Skip for cron jobs
        if (defined('DOING_CRON') && DOING_CRON) {
            return $errors;
        }
        
        // Only validate on actual lost password form submission
        if (!$this->is_lostpassword_form_submission()) {
            return $errors;
        }
        
        // Check if captcha is submitted
        if (!isset($_POST['raptora_lostpassword_captcha'])) {
            $errors->add(
                'raptora_captcha_missing',
                __('<strong>ERROR</strong>: Please enter the captcha code.', 'raptora')
            );
            return $errors;
        }
        
        $submitted = sanitize_text_field(wp_unslash($_POST['raptora_lostpassword_captcha']));
        $captcha = isset($_SESSION[$this->session_key]) 
            ? $_SESSION[$this->session_key] 
            : '';
        
        // Check if empty
        if (empty($submitted)) {
            $errors->add(
                'raptora_captcha_empty',
                __('<strong>ERROR</strong>: Please enter the captcha code.', 'raptora')
            );
            return $errors;
        }
        
        // Validate captcha (case-insensitive)
        if (strtoupper($submitted) !== strtoupper($captcha)) {
            $errors->add(
                'raptora_captcha_invalid',
                __('<strong>ERROR</strong>: Invalid captcha code. Please try again.', 'raptora')
            );
            return $errors;
        }
        
        // Clear session after successful validation
        unset($_SESSION[$this->session_key]);
        
        return $errors;
    }

    /**
     * Check if current request is a REST API request
     * 
     * @return bool
     */
    private function is_rest_request() {
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return true;
        }
        
        if (!empty($_SERVER['REQUEST_URI'])) {
            $rest_prefix = trailingslashit(rest_get_url_prefix());
            if (strpos($_SERVER['REQUEST_URI'], $rest_prefix) !== false) {
                return true;
            }
        }
        
        if (isset($_GET['rest_route'])) {
            return true;
        }
        
        if (!empty($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], '/wp-json/') !== false) {
            return true;
        }
        
        return false;
    }

    /**
     * Check if this is an actual lost password form submission
     * 
     * @return bool
     */
    private function is_lostpassword_form_submission() {
        // Must be a POST request
        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return false;
        }
        
        // Must have the user_login field (lost password form field)
        if (!isset($_POST['user_login'])) {
            return false;
        }
        
        // Check if we're on wp-login.php with lostpassword action
        $current_action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : '';
        if ($current_action !== 'lostpassword') {
            return false;
        }
        
        if (isset($_SERVER['SCRIPT_NAME']) && strpos($_SERVER['SCRIPT_NAME'], 'wp-login.php') !== false) {
            return true;
        }
        
        if (isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'wp-login.php') !== false) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Add error messages to lostpassword_errors filter
     * 
     * @param WP_Error $errors Error object
     * @return WP_Error Modified error object
     */
    public function add_lostpassword_errors($errors) {
        // Check if we have error messages from our validation
        if (isset($_POST['raptora_lostpassword_captcha']) && empty($_POST['raptora_lostpassword_captcha'])) {
            $errors->add(
                'raptora_captcha_empty',
                __('<strong>ERROR</strong>: Please enter the captcha code.', 'raptora')
            );
        }
        
        return $errors;
    }
    
    /**
     * AJAX handler for refreshing captcha
     */
    public function refresh_captcha() {
        // Verify nonce
        check_ajax_referer('raptora_lostpassword_captcha_nonce', 'nonce');
        
        $builder = $this->get_captcha_builder();
        $builder->build($this->captcha_width, $this->captcha_height);
        
        $this->store_captcha($builder);
        
        wp_send_json_success([
            'image' => $builder->inline()
        ]);
    }
    
    /**
     * Enqueue assets for lost password page
     */
    public function enqueue_assets() {
        // Only load on lost password page
        if (!$this->is_lostpassword_page()) {
            return;
        }
        
        // Dashicons for refresh icon
        wp_enqueue_style('dashicons');
        
        // Register and enqueue script
        wp_register_script(
            'raptora-lostpassword-captcha',
            RAPTORA_PLUGIN_URL . 'assets/js/lostpassword-captcha.js',
            ['jquery'],
            RAPTORA_VERSION,
            true
        );
        wp_enqueue_script('raptora-lostpassword-captcha');
        
        // Localize script with AJAX data
        wp_localize_script('raptora-lostpassword-captcha', 'raptoraLostPasswordCaptcha', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('raptora_lostpassword_captcha_nonce'),
            'refreshText' => __('Refresh captcha', 'raptora')
        ]);
        
        // Register and enqueue styles
        wp_register_style(
            'raptora-lostpassword-captcha',
            RAPTORA_PLUGIN_URL . 'assets/css/lostpassword-captcha.css',
            [],
            RAPTORA_VERSION
        );
        wp_enqueue_style('raptora-lostpassword-captcha');
    }
    
    /**
     * Register plugin settings
     */
    public function register_settings() {
        register_setting(
            'raptora_lostpassword_captcha_settings',
            $this->option_key,
            [
                'type' => 'boolean',
                'default' => true,
                'sanitize_callback' => 'boolval'
            ]
        );
    }
    
    /**
     * Add settings page to admin menu
     */
    public function add_settings_page() {
        add_options_page(
            __('Raptora Lost Password Captcha', 'raptora'),
            __('Lost Password Captcha', 'raptora'),
            'manage_options',
            'raptora-lostpassword-captcha',
            [$this, 'render_settings_page']
        );
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Raptora - Lost Password Captcha Settings', 'raptora'); ?></h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('raptora_lostpassword_captcha_settings'); ?>
                <?php do_settings_sections('raptora_lostpassword_captcha_settings'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Enable Lost Password Captcha', 'raptora'); ?>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="<?php echo esc_attr($this->option_key); ?>" 
                                       value="1" 
                                       <?php checked($this->is_enabled(), true); ?> />
                                <?php esc_html_e('Enable captcha on WordPress lost password page', 'raptora'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Adds a text-based captcha to the lost password page for extra security.', 'raptora'); ?>
                            </p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button(); ?>
            </form>
            
            <div class="raptora-lostpassword-captcha-preview">
                <h2><?php esc_html_e('Preview', 'raptora'); ?></h2>
                <div class="raptora-preview-container">
                    <?php 
                    // Show preview of captcha
                    $builder = $this->get_captcha_builder();
                    $builder->build($this->captcha_width, $this->captcha_height);
                    ?>
                    <p>
                        <label><?php esc_html_e('Captcha', 'raptora'); ?> <span class="required">*</span></label>
                        <span class="raptora-lostpassword-captcha-container">
                            <img class="raptora-lostpassword-captcha-image" 
                                 src="<?php echo esc_attr($builder->inline()); ?>" 
                                 alt="<?php esc_attr_e('Captcha', 'raptora'); ?>" />
                            <button type="button" 
                                    class="raptora-lostpassword-refresh-captcha button button-secondary" 
                                    aria-label="<?php esc_attr_e('Refresh captcha', 'raptora'); ?>">
                                <span class="dashicons dashicons-image-rotate"></span>
                            </button>
                        </span>
                        <input type="text" 
                               class="input" 
                               value="" 
                               size="20" 
                               autocomplete="off" 
                               placeholder="<?php esc_attr_e('Enter captcha code', 'raptora'); ?>" 
                               disabled />
                    </p>
                </div>
            </div>
        </div>
        <?php
    }
}

// Initialize the module
new LostPasswordCaptcha();