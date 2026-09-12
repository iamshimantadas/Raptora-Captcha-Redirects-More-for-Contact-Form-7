<?php
/**
 * Login Captcha Module for Raptora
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
 * Login Captcha Handler Class
 * 
 * @since 1.0.0
 */
class LoginCaptcha {
    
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
    private $session_key = 'raptora_login_captcha';
    
    /**
     * @var string Option key for enable/disable
     */
    private $option_key = 'raptora_login_captcha_enabled';
    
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
        
        // Add captcha to login form
        add_action('login_form', [$this, 'render_login_captcha']);
        
        // Validate login captcha
        add_action('wp_authenticate_user', [$this, 'validate_login_captcha'], 10, 2);
        
        // AJAX refresh for login page
        add_action('wp_ajax_raptora_refresh_login_captcha', [$this, 'refresh_captcha']);
        add_action('wp_ajax_nopriv_raptora_refresh_login_captcha', [$this, 'refresh_captcha']);
        
        // Enqueue assets for login page
        add_action('login_enqueue_scripts', [$this, 'enqueue_assets']);
        
        // Add settings to WordPress admin
        // add_action('admin_init', [$this, 'register_settings']);
        // add_action('admin_menu', [$this, 'add_settings_page']);
    }

    /**
     * Check if login captcha is enabled
     * @since 1.0.2
     * @return bool
     */
    private function is_enabled() {
        return (bool) get_option('raptora_login_captcha_enabled', true);
    }
    
    /**
     * Start PHP session
     */
    public function start_session() {
        if (!session_id() && !headers_sent()) {
            session_start();
        }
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
     * Render captcha on login form
     */
    public function render_login_captcha() {
        // Don't show on registration or lost password pages
        $current_action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : '';
        if (in_array($current_action, ['register', 'lostpassword', 'rp', 'resetpass'])) {
            return;
        }
        
        $builder = $this->get_captcha_builder();
        $builder->build($this->captcha_width, $this->captcha_height);
        
        $this->store_captcha($builder);
        ?>
        <p class="raptora-login-captcha-wrap">
            <label for="raptora_login_captcha">
                <?php esc_html_e('Captcha', 'raptora'); ?>
                <span class="required">*</span>
            </label>
            
            <span class="raptora-login-captcha-container">
                <img class="raptora-login-captcha-image" 
                     src="<?php echo esc_attr($builder->inline()); ?>" 
                     alt="<?php esc_attr_e('Captcha', 'raptora'); ?>" />
                
                <button type="button" 
                        class="raptora-login-refresh-captcha button button-secondary" 
                        aria-label="<?php esc_attr_e('Refresh captcha', 'raptora'); ?>">
                    <span class="dashicons dashicons-image-rotate"></span>
                </button>
            </span>
            
            <input type="text" 
                   name="raptora_login_captcha" 
                   id="raptora_login_captcha" 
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
     * Validate captcha on login
     * 
     * @param WP_User $user WP_User object
     * @param string $password Password
     * @return WP_User|WP_Error
     */
    public function validate_login_captcha($user, $password) {

        // Skip if user is already an error
    if (is_wp_error($user)) {
        return $user;
    }
    
    // Skip for XML-RPC requests
    if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
        return $user;
    }
    
    // Skip for REST API requests (check multiple ways)
    if ($this->is_rest_request()) {
        return $user;
    }
    
    // Skip for WP-CLI
    if (defined('WP_CLI') && WP_CLI) {
        return $user;
    }
    
    // Skip for cron jobs
    if (defined('DOING_CRON') && DOING_CRON) {
        return $user;
    }
    
    // Skip for AJAX requests (except our own login form if needed)
    if (defined('DOING_AJAX') && DOING_AJAX) {
        return $user;
    }
    
    // Only validate on actual wp-login.php form submission
    if (!$this->is_login_form_submission()) {
        return $user;
    }
        
        // Check if captcha is submitted
        if (!isset($_POST['raptora_login_captcha'])) {
            return new \WP_Error(
                'raptora_captcha_missing',
                __('<strong>ERROR</strong>: Please enter the captcha code.', 'raptora')
            );
        }
        
        $submitted = sanitize_text_field(wp_unslash($_POST['raptora_login_captcha']));
        $captcha = isset($_SESSION[$this->session_key]) 
            ? $_SESSION[$this->session_key] 
            : '';
        
        // Check if empty
        if (empty($submitted)) {
            return new \WP_Error(
                'raptora_captcha_empty',
                __('<strong>ERROR</strong>: Please enter the captcha code.', 'raptora')
            );
        }
        
        // Validate captcha (case-insensitive)
        if (strtoupper($submitted) !== strtoupper($captcha)) {
            return new \WP_Error(
                'raptora_captcha_invalid',
                __('<strong>ERROR</strong>: Invalid captcha code. Please try again.', 'raptora')
            );
        }
        
        // Clear session after successful validation
        unset($_SESSION[$this->session_key]);
        
        return $user;
    }

    /**
     * Check if current request is a REST API request
     * 
     * @return bool
     */
    private function is_rest_request() {
        // Check REST_REQUEST constant
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return true;
        }
        
        // Check if this is a REST URL
        if (!empty($_SERVER['REQUEST_URI'])) {
            $rest_prefix = trailingslashit(rest_get_url_prefix());
            if (strpos($_SERVER['REQUEST_URI'], $rest_prefix) !== false) {
                return true;
            }
        }
        
        // Check if REST API is being used via query var
        if (isset($_GET['rest_route'])) {
            return true;
        }
        
        // Check for wp-json in URL
        if (!empty($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], '/wp-json/') !== false) {
            return true;
        }
        
        return false;
    }

    /**
     * Check if this is an actual login form submission
     * 
     * @return bool
     */
    private function is_login_form_submission() {
        // Must be a POST request
        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return false;
        }
        
        // Must have the log and pwd fields (login form fields)
        if (!isset($_POST['log']) || !isset($_POST['pwd'])) {
            return false;
        }
        
        // Check if we're on wp-login.php
        if (isset($_SERVER['SCRIPT_NAME']) && strpos($_SERVER['SCRIPT_NAME'], 'wp-login.php') !== false) {
            return true;
        }
        
        // Also check REQUEST_URI for wp-login.php
        if (isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'wp-login.php') !== false) {
            return true;
        }
        
        return false;
    }
    
    /**
     * AJAX handler for refreshing captcha
     */
    public function refresh_captcha() {
        // Verify nonce
        check_ajax_referer('raptora_login_captcha_nonce', 'nonce');
        
        $builder = $this->get_captcha_builder();
        $builder->build($this->captcha_width, $this->captcha_height);
        
        $this->store_captcha($builder);
        
        wp_send_json_success([
            'image' => $builder->inline()
        ]);
    }
    
    /**
     * Enqueue assets for login page
     */
    public function enqueue_assets() {
        // Dashicons for refresh icon
        wp_enqueue_style('dashicons');
        
        // Register and enqueue script
        wp_register_script(
            'raptora-login-captcha',
            RAPTORA_PLUGIN_URL . 'assets/js/login-captcha.js',
            ['jquery'],
            RAPTORA_VERSION,
            true
        );
        wp_enqueue_script('raptora-login-captcha');
        
        // Localize script with AJAX data
        wp_localize_script('raptora-login-captcha', 'raptoraLoginCaptcha', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('raptora_login_captcha_nonce'),
            'refreshText' => __('Refresh captcha', 'raptora')
        ]);
        
        // Register and enqueue styles
        wp_register_style(
            'raptora-login-captcha',
            RAPTORA_PLUGIN_URL . 'assets/css/login-captcha.css',
            [],
            RAPTORA_VERSION
        );
        wp_enqueue_style('raptora-login-captcha');
    }
    
    /**
     * Register plugin settings
     */
    public function register_settings() {
        register_setting(
            'raptora_login_captcha_settings',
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
            __('Raptora Login Captcha', 'raptora'),
            __('Login Captcha', 'raptora'),
            'manage_options',
            'raptora-login-captcha',
            [$this, 'render_settings_page']
        );
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Raptora - Login Captcha Settings', 'raptora'); ?></h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('raptora_login_captcha_settings'); ?>
                <?php do_settings_sections('raptora_login_captcha_settings'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Enable Login Captcha', 'raptora'); ?>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="<?php echo esc_attr($this->option_key); ?>" 
                                       value="1" 
                                       <?php checked($this->is_enabled(), true); ?> />
                                <?php esc_html_e('Enable captcha on WordPress login page', 'raptora'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Adds a text-based captcha to the login page for extra security.', 'raptora'); ?>
                            </p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button(); ?>
            </form>
            
            <div class="raptora-login-captcha-preview">
                <h2><?php esc_html_e('Preview', 'raptora'); ?></h2>
                <div class="raptora-preview-container">
                    <?php 
                    // Show preview of captcha
                    $builder = $this->get_captcha_builder();
                    $builder->build($this->captcha_width, $this->captcha_height);
                    ?>
                    <p>
                        <label><?php esc_html_e('Captcha', 'raptora'); ?> <span class="required">*</span></label>
                        <span class="raptora-login-captcha-container">
                            <img class="raptora-login-captcha-image" 
                                 src="<?php echo esc_attr($builder->inline()); ?>" 
                                 alt="<?php esc_attr_e('Captcha', 'raptora'); ?>" />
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
new LoginCaptcha();