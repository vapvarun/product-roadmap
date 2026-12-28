<?php
/**
 * Admin entry to the demo content: the notice on a new site and the action behind Settings > General.
 *
 * The demo itself is Roadmap_Demo.
 *
 * @package Product_Roadmap
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Roadmap_Demo_Import
 * The setup notice and the add/remove action.
 */
class Roadmap_Demo_Import {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_notices', array($this, 'show_setup_notice'));
        add_action('wp_ajax_roadmap_dismiss_setup_notice', array($this, 'dismiss_setup_notice'));
        add_action('admin_post_roadmap_demo', array($this, 'handle_demo_action'));
    }
    
    
    /**
     * Show setup notice for new installations
     */
    public function show_setup_notice() {
        // Only show on roadmap pages
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'roadmap') === false) {
            return;
        }
        
        // Check if notice was dismissed or demo was already imported
        if (get_option('roadmap_setup_notice_dismissed') || get_option(Roadmap_Demo::OPTION)) {
            return;
        }
        
        // Check if there are any roadmap items
        $items_count = wp_count_posts('roadmap_item');
        if ($items_count->publish > 0) {
            return;
        }
        
        ?>
        <div class="notice notice-info is-dismissible" id="roadmap-setup-notice">
            <p>
                <strong><?php esc_html_e('Welcome to Product Roadmap!', 'product-roadmap'); ?></strong>
                <?php esc_html_e('Get started quickly by importing demo content to see how the plugin works.', 'product-roadmap'); ?>
            </p>
            <p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=roadmap-setup-wizard')); ?>" class="button button-primary">
                    <?php esc_html_e('Run Setup Wizard', 'product-roadmap'); ?>
                </a>
                <a href="#" class="button roadmap-dismiss-setup-notice" data-nonce="<?php echo esc_attr(wp_create_nonce('roadmap_dismiss_notice')); ?>">
                    <?php esc_html_e('Dismiss', 'product-roadmap'); ?>
                </a>
            </p>
        </div>
        <?php
    }
    
    /**
     * Dismiss setup notice
     */
    public function dismiss_setup_notice() {
        check_ajax_referer('roadmap_dismiss_notice', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'product-roadmap')), 403);
        }

        update_option('roadmap_setup_notice_dismissed', true);
        wp_die();
    }

    /**
     * Add or remove the demo content (Settings > General > Demo Content).
     */
    public function handle_demo_action() {
        check_admin_referer('roadmap_demo');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'product-roadmap'), '', array('response' => 403));
        }

        $task   = isset($_GET['task']) ? sanitize_key($_GET['task']) : '';
        $result = 'remove' === $task ? Roadmap_Demo::remove() : Roadmap_Demo::seed();
        if (!is_wp_error($result)) {
            $message = $result['notes'] ? implode(' ', $result['notes']) : ('remove' === $task ? __('Demo content removed.', 'product-roadmap') : __('Demo content added.', 'product-roadmap'));
            add_settings_error('roadmap_demo', 'roadmap_demo', $message, $result['notes'] ? 'warning' : 'success');
        } else {
            add_settings_error('roadmap_demo', 'roadmap_demo', $result->get_error_message());
        }
        set_transient('settings_errors', get_settings_errors(), 30);
        wp_safe_redirect(admin_url('admin.php?page=roadmap-settings&settings-updated=1'));
        exit;
    }
}

// Initialize the demo import class
new Roadmap_Demo_Import();