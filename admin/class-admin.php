<?php
/**
 * Raptora Admin Class
 *
 * @package Raptora
 * @subpackage Admin
 */

namespace Raptora\Admin;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin Handler Class
 *
 * @since 1.0.2
 */
class Admin {
    
    /**
     * @var string Plugin logo URL
     */
    private $logo_url;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->logo_url = RAPTORA_PLUGIN_URL . 'assets/icon.png';
        $this->init_hooks();
    }
    
    /**
     * Initialize all hooks
     */
    private function init_hooks() {
        // Add admin menu
        add_action('admin_menu', [$this, 'add_admin_menu']);
        
        // Register settings
        add_action('admin_init', [$this, 'register_settings']);
        
        // Enqueue admin assets
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        
        // Add settings link on plugins page
        add_filter('plugin_action_links_' . RAPTORA_PLUGIN_BASENAME, [$this, 'add_settings_link']);
    }
    
    /**
     * Add admin menu pages
     */
    public function add_admin_menu() {
        // Main menu page - Raptora
        add_menu_page(
            __('Raptora', 'raptora'),
            __('Raptora', 'raptora'),
            'manage_options',
            'raptora',
            [$this, 'render_dashboard_page'],
            $this->logo_url,
            30
        );
        
        // Submenu: Dashboard (same as main)
        add_submenu_page(
            'raptora',
            __('Dashboard', 'raptora'),
            __('Dashboard', 'raptora'),
            'manage_options',
            'raptora',
            [$this, 'render_dashboard_page']
        );
        
        // Submenu: Settings
        add_submenu_page(
            'raptora',
            __('Settings', 'raptora'),
            __('Settings', 'raptora'),
            'manage_options',
            'raptora-settings',
            [$this, 'render_settings_page']
        );
    }
    
    /**
     * Register plugin settings
     */
    public function register_settings() {
        // Register login captcha setting
        register_setting(
            'raptora_settings',
            'raptora_login_captcha_enabled',
            [
                'type' => 'boolean',
                'default' => true,
                'sanitize_callback' => [$this, 'sanitize_checkbox']
            ]
        );
        
        // Register lost password captcha setting
        register_setting(
            'raptora_settings',
            'raptora_lostpassword_captcha_enabled',
            [
                'type' => 'boolean',
                'default' => true,
                'sanitize_callback' => [$this, 'sanitize_checkbox']
            ]
        );
    }
    
    /**
     * Sanitize checkbox value
     *
     * @param mixed $value Input value
     * @return int
     */
    public function sanitize_checkbox($value) {
        return !empty($value) ? 1 : 0;
    }
    
    /**
     * Render dashboard page
     */
    public function render_dashboard_page() {
        ?>
        <div class="wrap raptora-admin-wrap">
            <div class="raptora-header">
                <div class="raptora-logo">
                    <img src="<?php echo esc_url($this->logo_url); ?>" 
                         alt="<?php esc_attr_e('Raptora', 'raptora'); ?>" 
                         class="raptora-logo-image" />
                    <h1 class="raptora-title"><?php esc_html_e('Raptora', 'raptora'); ?></h1>
                </div>
                <p class="raptora-version"><?php esc_html_e('Version', 'raptora'); ?> <?php echo esc_html(RAPTORA_VERSION); ?></p>
            </div>

            <div class="raptora-dashboard-grid">
                <!-- Welcome Card -->
                <div class="raptora-card raptora-card-welcome">
                    <h2><?php esc_html_e('Welcome to Raptora!', 'raptora'); ?></h2>
                    <p><?php esc_html_e('Smart addons like page redirect, text captcha, and more for Contact Form 7.', 'raptora'); ?></p>
                    <div class="raptora-features">
                        <div class="feature-item">
                            <span class="dashicons dashicons-shield"></span>
                            <span><?php esc_html_e('Text Captcha for Contact Form 7', 'raptora'); ?></span>
                        </div>
                        <div class="feature-item">
                            <span class="dashicons dashicons-lock"></span>
                            <span><?php esc_html_e('Login Page Captcha', 'raptora'); ?></span>
                        </div>
                        <div class="feature-item">
                            <span class="dashicons dashicons-key"></span>
                            <span><?php esc_html_e('Lost Password Captcha', 'raptora'); ?></span>
                        </div>
                        <div class="feature-item">
                            <span class="dashicons dashicons-redo"></span>
                            <span><?php esc_html_e('Page Redirect for CF7', 'raptora'); ?></span>
                        </div>
                        <div class="feature-item">
                            <span class="dashicons dashicons-performance"></span>
                            <span><?php esc_html_e('No PHP Sessions - Caching Compatible', 'raptora'); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Status Card -->
                <div class="raptora-card raptora-card-status">
                    <h2><?php esc_html_e('Quick Status', 'raptora'); ?></h2>
                    <ul class="status-list">
                        <li>
                            <span class="status-label"><?php esc_html_e('Contact Form 7', 'raptora'); ?></span>
                            <span class="status-value <?php echo $this->is_cf7_active() ? 'active' : 'inactive'; ?>">
                                <?php echo $this->is_cf7_active() ? '✓ ' . esc_html__('Active', 'raptora') : '✗ ' . esc_html__('Not Active', 'raptora'); ?>
                            </span>
                        </li>
                        <li>
                            <span class="status-label"><?php esc_html_e('Login Captcha', 'raptora'); ?></span>
                            <span class="status-value <?php echo get_option('raptora_login_captcha_enabled', true) ? 'active' : 'inactive'; ?>">
                                <?php echo get_option('raptora_login_captcha_enabled', true) ? '✓ ' . esc_html__('Enabled', 'raptora') : '✗ ' . esc_html__('Disabled', 'raptora'); ?>
                            </span>
                        </li>
                        <li>
                            <span class="status-label"><?php esc_html_e('Lost Password Captcha', 'raptora'); ?></span>
                            <span class="status-value <?php echo get_option('raptora_lostpassword_captcha_enabled', true) ? 'active' : 'inactive'; ?>">
                                <?php echo get_option('raptora_lostpassword_captcha_enabled', true) ? '✓ ' . esc_html__('Enabled', 'raptora') : '✗ ' . esc_html__('Disabled', 'raptora'); ?>
                            </span>
                        </li>
                    </ul>
                    <a href="<?php echo admin_url('admin.php?page=raptora-settings'); ?>" class="button button-primary">
                        <?php esc_html_e('Manage Settings', 'raptora'); ?>
                    </a>
                </div>

                <!-- Getting Started Card -->
                <div class="raptora-card raptora-card-help">
                    <h2><?php esc_html_e('Getting Started', 'raptora'); ?></h2>
                    <div class="help-items">
                        <div class="help-item">
                            <h3><?php esc_html_e('CF7 Captcha', 'raptora'); ?></h3>
                            <p><?php esc_html_e('Add', 'raptora'); ?> <code>[text_captcha* captcha]</code> <?php esc_html_e('to your Contact Form 7 form.', 'raptora'); ?></p>
                        </div>
                        <div class="help-item">
                            <h3><?php esc_html_e('Login Captcha', 'raptora'); ?></h3>
                            <p><?php esc_html_e('Enabled by default. Go to Settings to disable.', 'raptora'); ?></p>
                        </div>
                        <div class="help-item">
                            <h3><?php esc_html_e('Lost Password Captcha', 'raptora'); ?></h3>
                            <p><?php esc_html_e('Enabled by default. Go to Settings to disable.', 'raptora'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap raptora-admin-wrap">
            <div class="raptora-header">
                <div class="raptora-logo">
                    <img src="<?php echo esc_url($this->logo_url); ?>" 
                         alt="<?php esc_attr_e('Raptora', 'raptora'); ?>" 
                         class="raptora-logo-image" />
                    <h1 class="raptora-title"><?php esc_html_e('Raptora Settings', 'raptora'); ?></h1>
                </div>
            </div>

            <div class="raptora-card">
                <form method="post" action="options.php">
                    <?php settings_fields('raptora_settings'); ?>
                    <?php do_settings_sections('raptora_settings'); ?>
                    
                    <h2><?php esc_html_e('Captcha Settings', 'raptora'); ?></h2>
                    <p class="description"><?php esc_html_e('Configure where the text captcha should appear.', 'raptora'); ?></p>
                    
                    <table class="form-table">
                        <tbody>
                            <!-- Login Captcha Setting -->
                            <tr>
                                <th scope="row">
                                    <label for="raptora_login_captcha_enabled">
                                        <?php esc_html_e('Login Page Captcha', 'raptora'); ?>
                                    </label>
                                </th>
                                <td>
                                    <label>
                                        <input type="checkbox" 
                                               id="raptora_login_captcha_enabled"
                                               name="raptora_login_captcha_enabled" 
                                               value="1" 
                                               <?php checked(get_option('raptora_login_captcha_enabled', true), 1); ?> />
                                        <?php esc_html_e('Enable text captcha on WordPress login page', 'raptora'); ?>
                                    </label>
                                    <p class="description">
                                        <?php esc_html_e('Adds a text-based captcha to the login page for extra security.', 'raptora'); ?>
                                    </p>
                                    <?php if (get_option('raptora_login_captcha_enabled', true)): ?>
                                        <div class="raptora-preview-badge">
                                            <span class="dashicons dashicons-yes-alt"></span>
                                            <?php esc_html_e('Currently active on login page', 'raptora'); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            
                            <!-- Lost Password Captcha Setting -->
                            <tr>
                                <th scope="row">
                                    <label for="raptora_lostpassword_captcha_enabled">
                                        <?php esc_html_e('Lost Password Page Captcha', 'raptora'); ?>
                                    </label>
                                </th>
                                <td>
                                    <label>
                                        <input type="checkbox" 
                                               id="raptora_lostpassword_captcha_enabled"
                                               name="raptora_lostpassword_captcha_enabled" 
                                               value="1" 
                                               <?php checked(get_option('raptora_lostpassword_captcha_enabled', true), 1); ?> />
                                        <?php esc_html_e('Enable text captcha on WordPress lost password page', 'raptora'); ?>
                                    </label>
                                    <p class="description">
                                        <?php esc_html_e('Adds a text-based captcha to the lost password page for extra security.', 'raptora'); ?>
                                    </p>
                                    <?php if (get_option('raptora_lostpassword_captcha_enabled', true)): ?>
                                        <div class="raptora-preview-badge">
                                            <span class="dashicons dashicons-yes-alt"></span>
                                            <?php esc_html_e('Currently active on lost password page', 'raptora'); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    
                    <?php submit_button(__('Save Settings', 'raptora'), 'primary', 'submit', true); ?>
                </form>
            </div>
        </div>
        <?php
    }
    
    /**
     * Check if Contact Form 7 is active
     *
     * @return bool
     */
    private function is_cf7_active() {
        return class_exists('WPCF7');
    }
    
    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page
     */
    public function enqueue_assets($hook) {
        // Only load on our plugin pages
        if (!in_array($hook, ['toplevel_page_raptora', 'raptora_page_raptora-settings'])) {
            return;
        }
        
        // Enqueue styles
        wp_enqueue_style(
            'raptora-admin',
            RAPTORA_PLUGIN_URL . 'assets/css/admin.css',
            ['dashicons'],
            RAPTORA_VERSION
        );
    }
    
    /**
     * Add settings link on plugins page
     *
     * @param array $links Existing action links
     * @return array Modified action links
     */
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=raptora-settings') . '">' . 
                         esc_html__('Settings', 'raptora') . 
                         '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}

// Initialize the admin class
new Admin();
?>