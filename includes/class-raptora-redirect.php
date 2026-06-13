<?php
/**
 * Redirect functionality for Contact Form 7
 * 
 * @package Raptora
 * @subpackage Includes
 * @since 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Raptora_Redirect
 * 
 * Handles redirect after form submission for CF7 forms
 * 
 * @since 1.0.0
 */
class Raptora_Redirect {

    /**
     * Meta key for storing redirect page ID
     *
     * @since 1.0.0
     * @var string
     */
    private $raptora_meta_key = '_raptora_redirect_page';

    /**
     * Nonce action for redirect settings
     *
     * @since 1.0.0
     * @var string
     */
    private $raptora_nonce_action = 'raptora_cf7_redirect_nonce_action';

    /**
     * Nonce name for redirect settings
     *
     * @since 1.0.0
     * @var string
     */
    private $raptora_nonce_name = 'raptora_cf7_redirect_nonce';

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
        add_filter('wpcf7_editor_panels', array($this, 'raptora_add_redirect_panel'));
        add_action('wpcf7_save_contact_form', array($this, 'raptora_save_redirect_page'), 10, 1);
        add_action('wp_footer', array($this, 'raptora_add_redirect_script'));
        add_action('admin_enqueue_scripts', array($this, 'raptora_enqueue_admin_scripts'));
    }

    /**
     * Enqueue admin scripts for nonce handling
     * 
     * @since 1.0.0
     * @param string $hook Current admin page hook
     */
    public function raptora_enqueue_admin_scripts($hook) {
        // Only load on CF7 edit pages
        if ('toplevel_page_wpcf7' !== $hook && 'contact_page_wpcf7-new' !== $hook) {
            return;
        }

        wp_register_script(
            'raptora-cf7-admin',
            false,
            array('jquery'),
            RAPTORA_VERSION,
            true
        );
        
        wp_enqueue_script('raptora-cf7-admin');
        
        wp_add_inline_script('raptora-cf7-admin', 
            'var raptoraCf7RedirectNonce = ' . wp_json_encode(array(
                'nonce' => wp_create_nonce($this->raptora_nonce_action)
            )) . ';'
        );
    }

    /**
     * Add redirect panel to CF7 editor
     * 
     * @since 1.0.0
     * @param array $panels Existing panels
     * @return array Modified panels
     */
    public function raptora_add_redirect_panel($panels) {
        // Check if user has permission to edit CF7 forms
        if (!current_user_can('wpcf7_edit_contact_forms')) {
            return $panels;
        }

        $panels['redirect-panel'] = array(
            'title' => __('Redirect Settings', 'raptora'),
            'callback' => array($this, 'raptora_render_redirect_panel')
        );
        return $panels;
    }

    /**
     * Render redirect panel content
     * 
     * @since 1.0.0
     * @param object $post Current CF7 form post object
     */
    public function raptora_render_redirect_panel($post) {
        // Verify user capabilities
        if (!current_user_can('wpcf7_edit_contact_forms', $post->id())) {
            echo '<p>' . esc_html__('You do not have permission to edit these settings.', 'raptora') . '</p>';
            return;
        }

        $form_id = $post->id();
        $selected_page = get_post_meta($form_id, $this->raptora_meta_key, true);
        
        // Validate stored value
        if (!empty($selected_page) && !get_post($selected_page)) {
            $selected_page = '';
        }
        
        $pages = get_pages(array(
            'sort_column' => 'post_title',
            'sort_order' => 'ASC',
            'post_status' => 'publish'
        ));
        
        // Add security nonce field
        wp_nonce_field($this->raptora_nonce_action, $this->raptora_nonce_name);
        ?>
        <div class="raptora-cf7-redirect-wrap">
            <h2><?php echo esc_html__('Select Redirect Page', 'raptora'); ?></h2>
            <p><?php echo esc_html__('If selected, user will be redirected after form submission.', 'raptora'); ?></p>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="raptora-cf7-redirect-page">
                            <?php echo esc_html__('Redirect Page', 'raptora'); ?>
                        </label>
                    </th>
                    <td>
                        <select name="raptora_cf7_redirect_page" id="raptora-cf7-redirect-page">
                            <option value="" <?php selected($selected_page, ''); ?>>
                                <?php echo esc_html__('— No Redirect —', 'raptora'); ?>
                            </option>
                            <?php foreach ($pages as $page) : ?>
                                <option value="<?php echo esc_attr($page->ID); ?>" <?php selected($selected_page, $page->ID); ?>>
                                    <?php echo esc_html($page->post_title); ?>
                                    <?php echo esc_html('(' . $page->post_status . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">
                            <?php echo esc_html__('Choose a page to redirect users after successful form submission.', 'raptora'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>
        <?php
    }

    /**
     * Save redirect page setting with security checks
     * 
     * @since 1.0.0
     * @param object $contact_form Current CF7 form object
     */
    public function raptora_save_redirect_page($contact_form) {
        // Security Check 1: Verify nonce
        if (!isset($_POST[$this->raptora_nonce_name]) || 
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$this->raptora_nonce_name])), $this->raptora_nonce_action)) {
            // Nonce verification failed - possible CSRF attack
            return;
        }

        // Security Check 2: Verify user capabilities
        if (!current_user_can('wpcf7_edit_contact_forms', $contact_form->id())) {
            return;
        }

        // Security Check 3: Check if redirect page is set
        if (!isset($_POST['raptora_cf7_redirect_page'])) {
            return;
        }

        // Sanitize and validate input
        $page_id = sanitize_text_field(wp_unslash($_POST['raptora_cf7_redirect_page']));
        
        if (!empty($page_id)) {
            // Validate that it's a positive integer
            $page_id = absint($page_id);
            
            // Additional validation: Check if page actually exists
            $page = get_post($page_id);
            if (!$page || 'page' !== $page->post_type) {
                // Invalid page ID, don't save
                return;
            }
            
            // Check if page is published or user has permission to view private pages
            if ('publish' !== $page->post_status && !current_user_can('read_private_pages')) {
                return;
            }
        }

        // Save the meta value
        update_post_meta(
            $contact_form->id(),
            $this->raptora_meta_key,
            $page_id
        );
    }

    /**
     * Add redirect script to footer with security measures
     * 
     * @since 1.0.0
     */
    public function raptora_add_redirect_script() {
        // Only load if CF7 is active and we're on frontend
        if (is_admin() || !function_exists('wpcf7_contact_form')) {
            return;
        }

        $forms = get_posts(array(
            'post_type' => 'wpcf7_contact_form',
            'numberposts' => -1,
            'post_status' => 'publish',
            'fields' => 'ids' // Only get IDs for better performance
        ));

        if (empty($forms)) {
            return;
        }

        $redirect_rules = array();
        
        foreach ($forms as $form_id) {
            // Validate form ID
            $form_id = absint($form_id);
            if ($form_id <= 0) {
                continue;
            }
            
            $page_id = get_post_meta($form_id, $this->raptora_meta_key, true);
            
            if (!empty($page_id)) {
                $page_id = absint($page_id);
                $url = get_permalink($page_id);
                
                // Validate URL
                if ($url && wp_http_validate_url($url)) {
                    $redirect_rules[$form_id] = esc_url_raw($url);
                }
            }
        }

        if (empty($redirect_rules)) {
            return;
        }

        // Use wp_add_inline_script for secure JS injection
        wp_register_script(
            'raptora-cf7-redirect',
            false,
            array(),
            RAPTORA_VERSION,
            true
        );
        
        wp_enqueue_script('raptora-cf7-redirect');
        
        // Escape JSON data properly
        $json_data = wp_json_encode($redirect_rules);
        if (false === $json_data) {
            return; // JSON encoding failed
        }
        
        // Use JavaScript best practices with unique namespace
        $script = "
            (function() {
                'use strict';
                
                document.addEventListener('wpcf7mailsent', function(event) {
                    if (!event.detail || !event.detail.contactFormId) {
                        return;
                    }
                    
                    var formID = parseInt(event.detail.contactFormId, 10);
                    var raptoraRedirectRules = {$json_data};
                    
                    if (raptoraRedirectRules && raptoraRedirectRules[formID]) {
                        var redirectUrl = raptoraRedirectRules[formID];
                        
                        // Additional client-side validation
                        if (redirectUrl && redirectUrl.indexOf('http') === 0) {
                            window.location.href = redirectUrl;
                        }
                    }
                });
            })();
        ";
        
        wp_add_inline_script('raptora-cf7-redirect', $script);
    }
}