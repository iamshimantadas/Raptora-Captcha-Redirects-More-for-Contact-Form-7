<?php
/**
 * Text Captcha Module for Raptora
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
 * Text Captcha Handler Class
 * 
 * @since 1.0.0
 */
class TextCaptcha {
    
    /**
     * @var int Captcha length
     */
    private $captcha_length = 6;
    
    /**
     * @var string Allowed characters for captcha
     */
    private $allowed_chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    
    /**
     * @var int Captcha width
     */
    private $captcha_width = 220;
    
    /**
     * @var int Captcha height
     */
    private $captcha_height = 60;
    
    /**
     * @var string Session key for captcha storage
     */
    private $session_key = 'raptora_text_captcha';
    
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
        
        // Register CF7 tag
        add_action('wpcf7_init', [$this, 'register_captcha_tag']);
        
        // Validation hooks
        add_filter('wpcf7_validate_text_captcha', [$this, 'validate_captcha'], 10, 2);
        add_filter('wpcf7_validate_text_captcha*', [$this, 'validate_captcha'], 10, 2);
        
        // AJAX refresh
        add_action('wp_ajax_raptora_refresh_captcha', [$this, 'refresh_captcha']);
        add_action('wp_ajax_nopriv_raptora_refresh_captcha', [$this, 'refresh_captcha']);
        
        // Enqueue assets
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        
        // Tag generator
        add_action('wpcf7_admin_init', [$this, 'add_tag_generator'], 55);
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
     * Register the captcha form tag
     */
    public function register_captcha_tag() {
        wpcf7_add_form_tag(
            ['text_captcha', 'text_captcha*'],
            [$this, 'render_captcha_field'],
            ['name-attr' => true]
        );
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
     * Render the captcha field HTML
     * 
     * @param object $tag CF7 tag object
     * @return string HTML output
     */
    public function render_captcha_field($tag) {
        $name = $tag->name;
        $builder = $this->get_captcha_builder();
        $builder->build($this->captcha_width, $this->captcha_height);
        
        $this->store_captcha($builder);
        
        ob_start();
        ?>
        <div class="raptora-captcha-wrap">
            <img class="raptora-captcha-image" 
                 src="<?php echo esc_attr($builder->inline()); ?>" 
                 alt="<?php esc_attr_e('Captcha', 'raptora'); ?>" />
            
            <span class="dashicons dashicons-image-rotate raptora-refresh-captcha" 
                  aria-hidden="true" 
                  role="button" 
                  tabindex="0">
            </span>
            
            <span class="wpcf7-form-control-wrap" data-name="<?php echo esc_attr($name); ?>">
                <br>
                <input type="text" 
                       name="<?php echo esc_attr($name); ?>" 
                       value="" 
                       class="wpcf7-form-control wpcf7-text raptora-captcha-input" 
                       autocomplete="off" 
                       placeholder="<?php esc_attr_e('Enter the captcha', 'raptora'); ?>" />
            </span>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Validate captcha input
     * 
     * @param object $result CF7 validation result
     * @param object $tag CF7 tag object
     * @return object Modified validation result
     */
    public function validate_captcha($result, $tag) {
        $name = $tag->name;
        
        $submitted = isset($_POST[$name]) 
            ? sanitize_text_field(wp_unslash($_POST[$name])) 
            : '';
        
        $captcha = isset($_SESSION[$this->session_key]) 
            ? $_SESSION[$this->session_key] 
            : '';
        
        // Check if empty
        if (empty($submitted)) {
            $result->invalidate($tag, __('Please enter the captcha code.', 'raptora'));
            return $result;
        }
        
        // Validate captcha (case-insensitive)
        if (strtoupper($submitted) !== strtoupper($captcha)) {
            $result->invalidate($tag, __('Invalid captcha code. Please try again.', 'raptora'));
            return $result;
        }
        
        // Clear session after successful validation
        unset($_SESSION[$this->session_key]);
        
        return $result;
    }
    
    /**
     * AJAX handler for refreshing captcha
     */
    public function refresh_captcha() {
        // Verify nonce
        check_ajax_referer('raptora_captcha_nonce', 'nonce');
        
        $builder = $this->get_captcha_builder();
        $builder->build($this->captcha_width, $this->captcha_height);
        
        $this->store_captcha($builder);
        
        wp_send_json_success([
            'image' => $builder->inline()
        ]);
    }
    
    /**
     * Enqueue frontend assets
     */
    public function enqueue_assets() {
        // Dashicons for refresh icon
        wp_enqueue_style('dashicons');
        
        // Register and enqueue script
        wp_register_script(
            'raptora-captcha',
            RAPTORA_PLUGIN_URL . 'assets/js/captcha.js',
            ['jquery'],
            RAPTORA_VERSION,
            true
        );
        wp_enqueue_script('raptora-captcha');
        
        // Localize script with AJAX data
        wp_localize_script('raptora-captcha', 'raptoraCaptcha', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('raptora_captcha_nonce'),
            'refreshText' => __('Refresh captcha', 'raptora')
        ]);
        
        // Register and enqueue styles
        wp_register_style(
            'raptora-captcha',
            RAPTORA_PLUGIN_URL . 'assets/css/captcha.css',
            [],
            RAPTORA_VERSION
        );
        wp_enqueue_style('raptora-captcha');
    }
    
    /**
     * Add tag generator for CF7 admin
     */
    public function add_tag_generator() {
        if (!class_exists('WPCF7_TagGenerator')) {
            return;
        }
        
        $tag_generator = \WPCF7_TagGenerator::get_instance();
        
        $tag_generator->add(
            'text_captcha',
            __('Text Captcha', 'raptora'),
            [$this, 'tag_generator_callback']
        );
    }
    
    /**
     * Tag generator callback
     * 
     * @param object $contact_form Current contact form
     * @param array $args Arguments
     */
    public function tag_generator_callback($contact_form, $args = []) {
        ?>
        <div class="control-box">
            <p>
                <?php esc_html_e('Generates a text-based captcha field for spam protection.', 'raptora'); ?>
            </p>
            <p>
                <?php esc_html_e('The captcha displays a generated image with random characters that users must type correctly.', 'raptora'); ?>
            </p>
        </div>
        <footer class="insert-box">
            <input type="text" 
                   class="tag code" 
                   value="[text_captcha* captcha]" 
                   readonly />
        </footer>
        <?php
    }
}

// Initialize the module
new TextCaptcha();