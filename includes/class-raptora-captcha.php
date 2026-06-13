<?php
/**
 * Captcha functionality for Contact Form 7
 * 
 * @package Raptora
 * @subpackage Includes
 * @since 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Check if Captcha library exists
if (!file_exists(RAPTORA_PLUGIN_DIR . 'vendor/autoload.php')) {
    return;
}

require_once RAPTORA_PLUGIN_DIR . 'vendor/autoload.php';

use Gregwar\Captcha\CaptchaBuilder;
use Gregwar\Captcha\PhraseBuilder;

/**
 * Class Raptora_Captcha
 * 
 * Handles text captcha functionality for CF7 forms using WordPress Transients API
 * (No PHP sessions - better performance and caching compatibility)
 * 
 * @since 1.0.0
 */
class Raptora_Captcha {

    /**
     * Transient expiration time (15 minutes)
     *
     * @since 1.0.0
     * @var int
     */
    private $raptora_transient_expiration = 900;

    /**
     * Nonce action for captcha refresh
     *
     * @since 1.0.0
     * @var string
     */
    private $raptora_nonce_action = 'raptora_cf7_captcha_nonce';

    /**
     * Nonce name for captcha refresh
     *
     * @since 1.0.0
     * @var string
     */
    private $raptora_nonce_name = 'raptora_cf7_captcha_nonce_field';

    /**
     * Captcha phrase length
     *
     * @since 1.0.0
     * @var int
     */
    private $raptora_phrase_length = 6;

    /**
     * Captcha characters
     *
     * @since 1.0.0
     * @var string
     */
    private $raptora_characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Captcha width
     *
     * @since 1.0.0
     * @var int
     */
    private $raptora_width = 220;

    /**
     * Captcha height
     *
     * @since 1.0.0
     * @var int
     */
    private $raptora_height = 60;

    /**
     * Maximum number of transients per IP to prevent abuse
     *
     * @since 1.0.0
     * @var int
     */
    private $raptora_max_transients_per_ip = 10;

    /**
     * Constructor
     * 
     * @since 1.0.0
     */
    public function __construct() {
        $this->raptora_init_hooks();
    }

    /**
     * Initialize all hooks
     * 
     * @since 1.0.0
     * @access private
     */
    private function raptora_init_hooks() {
        // NO session_start() here - using WordPress Transients API instead
        add_action('wpcf7_init', array($this, 'raptora_register_captcha_tag'));
        add_filter('wpcf7_validate_text_captcha', array($this, 'raptora_validate_captcha'), 10, 2);
        add_filter('wpcf7_validate_text_captcha*', array($this, 'raptora_validate_captcha'), 10, 2);
        add_action('wp_ajax_raptora_refresh_captcha', array($this, 'raptora_refresh_captcha'));
        add_action('wp_ajax_nopriv_raptora_refresh_captcha', array($this, 'raptora_refresh_captcha'));
        add_action('wp_enqueue_scripts', array($this, 'raptora_enqueue_assets'));
        add_action('wpcf7_admin_init', array($this, 'raptora_add_tag_generator'), 55);
        add_action('wpcf7_admin_save_contact_form', array($this, 'raptora_verify_admin_nonce'), 10, 1);
    }

    /**
     * Get client IP address for rate limiting
     *
     * @since 1.0.0
     * @return string Client IP address
     */
    private function raptora_get_client_ip() {
        $ip = '';

        // Check for HTTP_CLIENT_IP
        if (isset($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CLIENT_IP']));
        } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
        } elseif (isset($_SERVER['REMOTE_ADDR'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        }

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /**
     * Check rate limit for transient creation
     *
     * @since 1.0.0
     * @return bool True if rate limit exceeded
     */
    private function raptora_is_rate_limited() {
        $ip = $this->raptora_get_client_ip();
        $rate_key = 'raptora_captcha_rate_' . md5($ip);
        $transient_count = get_transient($rate_key);
        
        if (false === $transient_count) {
            set_transient($rate_key, 1, $this->raptora_transient_expiration);
            return false;
        }
        
        if ($transient_count >= $this->raptora_max_transients_per_ip) {
            return true;
        }
        
        set_transient($rate_key, $transient_count + 1, $this->raptora_transient_expiration);
        return false;
    }

    /**
     * Sanitize and validate form ID
     *
     * @since 1.0.0
     * @param string $form_id Raw form ID
     * @return string|false Sanitized form ID or false if invalid
     */
    private function raptora_sanitize_form_id($form_id) {
        // Only allow alphanumeric, hyphens, and underscores
        $sanitized = preg_replace('/[^a-zA-Z0-9_-]/', '', $form_id);
        
        // Limit length to prevent abuse
        if (strlen($sanitized) > 32) {
            return false;
        }
        
        return $sanitized;
    }

    /**
     * Generate unique transient key for a form
     *
     * @since 1.0.0
     * @param string $form_id Form ID
     * @return string|false Unique transient key or false if invalid
     */
    private function raptora_get_transient_key($form_id = '') {
        $form_id = $this->raptora_sanitize_form_id($form_id);
        
        if (false === $form_id || empty($form_id)) {
            // Generate a secure random ID if none provided
            $form_id = wp_generate_password(16, false);
        }
        
        // Add session/nonce component for additional uniqueness
        $unique_component = wp_create_nonce('raptora_captcha_' . session_id());
        return 'raptora_captcha_' . md5($form_id . '_' . $unique_component);
    }

    /**
     * Register CF7 captcha tag
     * 
     * @since 1.0.0
     */
    public function raptora_register_captcha_tag() {
        if (!function_exists('wpcf7_add_form_tag')) {
            return;
        }

        wpcf7_add_form_tag(
            array('text_captcha', 'text_captcha*'),
            array($this, 'raptora_render_captcha_field'),
            array(
                'name-attr' => true,
            )
        );
    }

    /**
     * Render captcha field with nonce field
     * 
     * @since 1.0.0
     * @param object $tag CF7 tag object
     * @return string HTML output
     */
    public function raptora_render_captcha_field($tag) {
        $name = $tag->name;
        
        // Generate a secure random form ID instead of using uniqid()
        $form_id = wp_generate_password(16, false);
        
        // Check rate limit before generating captcha
        if ($this->raptora_is_rate_limited()) {
            return '<div class="wpcf7-form-control-wrap">' .
                   esc_html__('Too many captcha requests. Please try again later.', 'raptora') .
                   '</div>';
        }
        
        // Generate new captcha
        $captcha_data = $this->raptora_generate_captcha($form_id);
        
        if (!$captcha_data) {
            return '';
        }

        // Store captcha phrase in transient with form-specific key
        $transient_key = $this->raptora_get_transient_key($form_id);
        set_transient($transient_key, $captcha_data['phrase'], $this->raptora_transient_expiration);

        ob_start();
        ?>
        <div class="raptora-cf7-captcha-wrap" data-form-id="<?php echo esc_attr($form_id); ?>">
            <img class="raptora-cf7-captcha-image" src="<?php echo esc_attr($captcha_data['image']); ?>" alt="<?php esc_attr_e('Captcha', 'raptora'); ?>"/>
            
            <span class="dashicons dashicons-image-rotate raptora-cf7-refresh-captcha" aria-hidden="true"></span>
            
            <span class="wpcf7-form-control-wrap" data-name="<?php echo esc_attr($name); ?>">
                <br>
                <input type="text" 
                       name="<?php echo esc_attr($name); ?>" 
                       value="" 
                       class="wpcf7-form-control wpcf7-text raptora-cf7-captcha-input" 
                       autocomplete="off" 
                       placeholder="<?php esc_attr_e('Enter the captcha', 'raptora'); ?>"/>
            </span>
            
            <?php wp_nonce_field($this->raptora_nonce_action, $this->raptora_nonce_name); ?>
            <input type="hidden" name="raptora_captcha_form_id" value="<?php echo esc_attr($form_id); ?>" />
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Generate new captcha image and phrase
     * 
     * @since 1.0.0
     * @access private
     * @param string $form_id Form ID for context
     * @return array|false Array with image and phrase, or false on failure
     */
    private function raptora_generate_captcha($form_id = '') {
        if (!class_exists('Gregwar\Captcha\CaptchaBuilder')) {
            return false;
        }

        try {
            $phrase_builder = new PhraseBuilder(
                $this->raptora_phrase_length,
                $this->raptora_characters
            );

            $builder = new CaptchaBuilder(null, $phrase_builder);
            $builder->build($this->raptora_width, $this->raptora_height);

            return array(
                'image' => $builder->inline(),
                'phrase' => $builder->getPhrase()
            );
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Validate captcha input with nonce verification
     * 
     * @since 1.0.0
     * @param object $result CF7 validation result
     * @param object $tag CF7 tag object
     * @return object Modified validation result
     */
    public function raptora_validate_captcha($result, $tag) {
        // Verify nonce for form submission
        if (!isset($_POST[$this->raptora_nonce_name]) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$this->raptora_nonce_name])), $this->raptora_nonce_action)) {
            $result->invalidate(
                $tag,
                __('Security verification failed. Please refresh the page and try again.', 'raptora')
            );
            return $result;
        }
        
        $name = $tag->name;
        
        // Get submitted value with proper validation
        $submitted = '';
        if (isset($_POST[$name])) {
            $submitted = sanitize_text_field(wp_unslash($_POST[$name]));
        }
        
        // Get form ID from hidden field
        $form_id = '';
        if (isset($_POST['raptora_captcha_form_id'])) {
            $form_id = sanitize_text_field(wp_unslash($_POST['raptora_captcha_form_id']));
        }
        
        // Validate form ID format
        $form_id = $this->raptora_sanitize_form_id($form_id);
        if (false === $form_id) {
            $result->invalidate(
                $tag,
                __('Invalid form data. Please refresh the page and try again.', 'raptora')
            );
            return $result;
        }
        
        // Get stored captcha from transient
        $transient_key = $this->raptora_get_transient_key($form_id);
        $captcha = get_transient($transient_key);
        
        // Check if captcha is empty
        if (empty($submitted)) {
            $result->invalidate(
                $tag,
                __('Please enter the captcha code.', 'raptora')
            );
            return $result;
        }
        
        // Check if transient captcha exists
        if (false === $captcha || empty($captcha)) {
            $result->invalidate(
                $tag,
                __('Captcha expired. Please refresh and try again.', 'raptora')
            );
            return $result;
        }
        
        // Validate captcha (case-insensitive)
        if (strtoupper($submitted) !== strtoupper($captcha)) {
            $result->invalidate(
                $tag,
                __('Invalid captcha code. Please try again.', 'raptora')
            );
            return $result;
        }
        
        // Delete used captcha transient
        delete_transient($transient_key);
        
        return $result;
    }

    /**
     * Refresh captcha via AJAX with nonce verification and rate limiting
     * 
     * @since 1.0.0
     */
    public function raptora_refresh_captcha() {
        // Verify nonce for AJAX request
        $nonce = '';
        if (isset($_POST['nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
        }
        
        if (empty($nonce) || !wp_verify_nonce($nonce, $this->raptora_nonce_action)) {
            wp_send_json_error(array('message' => __('Security check failed. Please reload the page.', 'raptora')));
            return;
        }
        
        // Check rate limit before refreshing captcha
        if ($this->raptora_is_rate_limited()) {
            wp_send_json_error(array('message' => __('Too many requests. Please try again later.', 'raptora')));
            return;
        }
        
        $form_id = '';
        if (isset($_POST['form_id'])) {
            $form_id = sanitize_text_field(wp_unslash($_POST['form_id']));
        }
        
        // Validate form ID format
        $form_id = $this->raptora_sanitize_form_id($form_id);
        if (false === $form_id) {
            wp_send_json_error(array('message' => __('Invalid form data. Please refresh the page.', 'raptora')));
            return;
        }
        
        // Generate new captcha
        $captcha_data = $this->raptora_generate_captcha($form_id);
        
        if (!$captcha_data) {
            wp_send_json_error(array('message' => __('Failed to generate captcha. Please try again.', 'raptora')));
            return;
        }
        
        // Update transient
        $transient_key = $this->raptora_get_transient_key($form_id);
        set_transient($transient_key, $captcha_data['phrase'], $this->raptora_transient_expiration);
        
        wp_send_json_success(array(
            'image' => $captcha_data['image']
        ));
    }

    /**
     * Enqueue frontend assets
     * 
     * @since 1.0.0
     */
    public function raptora_enqueue_assets() {
        if (!function_exists('wpcf7_contact_form')) {
            return;
        }
        
        // Enqueue Dashicons
        wp_enqueue_style('dashicons');
        
        // Enqueue external CSS file - fixed filename typo
        wp_enqueue_style(
            'raptora-cf7-captcha-style',
            RAPTORA_PLUGIN_URL . 'assets/css/captcha.css',
            array(),
            RAPTORA_VERSION
        );
        
        // Enqueue external JS file
        wp_enqueue_script(
            'raptora-cf7-captcha',
            RAPTORA_PLUGIN_URL . 'assets/js/captcha.js',
            array('jquery'),
            RAPTORA_VERSION,
            true
        );
        
        // Localize script with AJAX URL and nonce
        wp_localize_script(
            'raptora-cf7-captcha',
            'raptoraCf7Captcha',
            array(
                'ajaxurl' => esc_url(admin_url('admin-ajax.php')),
                'nonce'   => wp_create_nonce($this->raptora_nonce_action),
                'strings' => array(
                    'error' => __('Error refreshing captcha.', 'raptora'),
                    'invalid' => __('Invalid security token.', 'raptora')
                )
            )
        );
    }

    /**
     * Add tag generator to CF7 admin with nonce field
     * 
     * @since 1.0.0
     */
    public function raptora_add_tag_generator() {
        if (!function_exists('wpcf7_add_form_tag')) {
            return;
        }
        
        $tag_generator = WPCF7_TagGenerator::get_instance();
        
        $tag_generator->add(
            'text_captcha',
            __('Text Captcha', 'raptora'),
            array($this, 'raptora_tag_generator_callback')
        );
    }

    /**
     * Tag generator callback with nonce field
     * 
     * @since 1.0.0
     * @param object $contact_form CF7 contact form object
     * @param array $args Tag generator arguments
     */
    public function raptora_tag_generator_callback($contact_form, $args) {
        // Add nonce field for security
        wp_nonce_field($this->raptora_nonce_action, $this->raptora_nonce_name);
        ?>
        <div class="control-box">
            <fieldset>
                <legend><?php esc_html_e('Generates a text captcha field to prevent spam submissions.', 'raptora'); ?></legend>
                
                <table class="form-table">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label for="tag-generator-panel-text-captcha-name">
                                    <?php esc_html_e('Name', 'raptora'); ?>
                                </label>
                            </th>
                            <td>
                                <input type="text" 
                                       name="name" 
                                       class="tg-name oneline" 
                                       id="tag-generator-panel-text-captcha-name"
                                       value="captcha" />
                                <p class="description">
                                    <?php esc_html_e('The name of the form field.', 'raptora'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label>
                                    <?php esc_html_e('Required Field', 'raptora'); ?>
                                </label>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" 
                                           name="required" 
                                           value="on" 
                                           checked="checked" />
                                    <?php esc_html_e('Make this field required', 'raptora'); ?>
                                </label>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </fieldset>
        </div>

        <div class="insert-box">
            <input type="text" 
                   name="text_captcha" 
                   class="tag code" 
                   readonly="readonly" 
                   onfocus="this.select()" />

            <div class="submitbox">
                <input type="button" 
                       class="button button-primary insert-tag" 
                       value="<?php esc_attr_e('Insert Tag', 'raptora'); ?>" />
            </div>
        </div>
        <?php
    }

    /**
     * Verify admin nonce when saving contact form
     * 
     * @since 1.0.0
     * @param object $contact_form CF7 contact form object
     */
    public function raptora_verify_admin_nonce($contact_form) {
        // Skip if this is not our tag generator
        if (!isset($_POST['tag-generator'])) {
            return;
        }
        
        // Verify nonce for admin action
        if (!isset($_POST[$this->raptora_nonce_name]) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$this->raptora_nonce_name])), $this->raptora_nonce_action)) {
            
            // Nonce verification failed
            wp_die(
                esc_html__('Security check failed. Please go back and try again.', 'raptora'),
                esc_html__('Security Error', 'raptora'),
                array('response' => 403)
            );
        }
        
        // Verify user capabilities
        if (!current_user_can('wpcf7_edit_contact_forms', $contact_form->id())) {
            wp_die(
                esc_html__('You do not have permission to perform this action.', 'raptora'),
                esc_html__('Permission Error', 'raptora'),
                array('response' => 403)
            );
        }
    }
}

?>