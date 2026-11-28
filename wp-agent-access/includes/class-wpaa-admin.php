<?php
/**
 * Admin settings page: API key generate / rotate / enable.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WPAA_Admin
{
    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'register_menu'));
        add_action('admin_init', array(__CLASS__, 'handle_actions'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('admin_notices', array(__CLASS__, 'activation_notice'));
        add_filter('plugin_action_links_' . WPAA_PLUGIN_BASENAME, array(__CLASS__, 'action_links'));
    }

    public static function register_menu()
    {
        add_options_page(
            __('WP Agent Access', 'wp-agent-access'),
            __('WP Agent Access', 'wp-agent-access'),
            'manage_options',
            'wp-agent-access',
            array(__CLASS__, 'render_page')
        );
    }

    public static function action_links($links)
    {
        $url = admin_url('options-general.php?page=wp-agent-access');
        array_unshift(
            $links,
            '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'wp-agent-access') . '</a>'
        );
        return $links;
    }

    public static function enqueue_assets($hook)
    {
        if ($hook !== 'settings_page_wp-agent-access') {
            return;
        }

        wp_enqueue_style(
            'wpaa-admin',
            WPAA_PLUGIN_URL . 'assets/admin.css',
            array(),
            WPAA_VERSION
        );

        wp_enqueue_script(
            'wpaa-admin',
            WPAA_PLUGIN_URL . 'assets/admin.js',
            array(),
            WPAA_VERSION,
            true
        );

        wp_localize_script('wpaa-admin', 'wpaaAdmin', array(
            'copied' => __('Copied!', 'wp-agent-access'),
            'copyFailed' => __('Copy failed', 'wp-agent-access'),
        ));
    }

    public static function handle_actions()
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        if (empty($_POST['wpaa_action']) || empty($_POST['_wpnonce'])) {
            return;
        }

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'wpaa_admin_action')) {
            return;
        }

        $action = sanitize_key(wp_unslash($_POST['wpaa_action']));

        if ($action === 'save_settings') {
            $enabled = isset($_POST['wpaa_api_enabled']) ? '1' : '0';
            update_option(WPAA_OPTION_ENABLED, $enabled, false);
            add_settings_error(
                'wpaa',
                'wpaa_saved',
                __('Settings saved.', 'wp-agent-access'),
                'updated'
            );
        }

        if ($action === 'generate_key' || $action === 'rotate_key') {
            $key = WPAA_Auth::rotate_key();
            set_transient('wpaa_show_new_key', $key, 10 * MINUTE_IN_SECONDS);
            add_settings_error(
                'wpaa',
                'wpaa_key_rotated',
                __('A new API key was generated. Copy it now — it will stay visible on this page until you leave.', 'wp-agent-access'),
                'updated'
            );
        }
    }

    public static function activation_notice()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $key = get_transient('wpaa_show_new_key');
        if (!$key) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && $screen->id === 'settings_page_wp-agent-access') {
            return;
        }

        $url = admin_url('options-general.php?page=wp-agent-access');
        echo '<div class="notice notice-warning is-dismissible"><p>';
        echo esc_html__('WP Agent Access is active. Open settings to view or rotate your API key.', 'wp-agent-access');
        echo ' <a href="' . esc_url($url) . '">' . esc_html__('Go to settings', 'wp-agent-access') . '</a>';
        echo '</p></div>';
    }

    public static function render_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $key = WPAA_Auth::get_key();
        $enabled = WPAA_Auth::is_enabled();
        $created = get_option(WPAA_OPTION_KEY_CREATED, '');
        $rest_base = esc_url_raw(rest_url(WPAA_REST::NS));
        $rtl = WPAA_I18n::is_rtl_ui();

        settings_errors('wpaa');
        ?>
        <div class="wrap wpaa-wrap<?php echo $rtl ? ' wpaa-rtl' : ''; ?>" <?php echo $rtl ? 'dir="rtl"' : 'dir="ltr"'; ?>>
            <h1><?php echo esc_html__('WP Agent Access', 'wp-agent-access'); ?></h1>
            <p class="wpaa-lead">
                <?php echo esc_html__('Grant secure remote access to files, database, and WordPress internals using a rotatable API key.', 'wp-agent-access'); ?>
            </p>

            <div class="wpaa-grid">
                <section class="wpaa-card">
                    <h2><?php echo esc_html__('API status', 'wp-agent-access'); ?></h2>
                    <form method="post">
                        <?php wp_nonce_field('wpaa_admin_action'); ?>
                        <input type="hidden" name="wpaa_action" value="save_settings" />
                        <label class="wpaa-toggle">
                            <input type="checkbox" name="wpaa_api_enabled" value="1" <?php checked($enabled); ?> />
                            <span><?php echo esc_html__('Enable remote API access', 'wp-agent-access'); ?></span>
                        </label>
                        <p class="description">
                            <?php echo esc_html__('When disabled, all agent endpoints return HTTP 403.', 'wp-agent-access'); ?>
                        </p>
                        <?php submit_button(__('Save settings', 'wp-agent-access'), 'secondary', 'submit', false); ?>
                    </form>
                </section>

                <section class="wpaa-card">
                    <h2><?php echo esc_html__('API key', 'wp-agent-access'); ?></h2>
                    <?php if ($key === '') : ?>
                        <p><?php echo esc_html__('No key yet. Generate one to start.', 'wp-agent-access'); ?></p>
                    <?php else : ?>
                        <p class="description">
                            <?php
                            if ($created) {
                                printf(
                                    /* translators: %s: datetime */
                                    esc_html__('Created / last rotated: %s', 'wp-agent-access'),
                                    esc_html($created)
                                );
                            }
                            ?>
                        </p>
                        <div class="wpaa-key-box">
                            <code id="wpaa-api-key" data-full="<?php echo esc_attr($key); ?>"><?php echo esc_html($key); ?></code>
                            <button type="button" class="button" id="wpaa-copy-key"><?php echo esc_html__('Copy key', 'wp-agent-access'); ?></button>
                        </div>
                        <p class="description">
                            <?php echo esc_html__('Keep this key secret.', 'wp-agent-access'); ?>
                        </p>
                    <?php endif; ?>

                    <form method="post" class="wpaa-inline-form" onsubmit="return confirm('<?php echo esc_js(__('Generate a new key? The previous key will stop working immediately.', 'wp-agent-access')); ?>');">
                        <?php wp_nonce_field('wpaa_admin_action'); ?>
                        <input type="hidden" name="wpaa_action" value="rotate_key" />
                        <?php
                        submit_button(
                            $key === '' ? __('Generate API key', 'wp-agent-access') : __('Rotate API key', 'wp-agent-access'),
                            'primary',
                            'submit',
                            false
                        );
                        ?>
                    </form>
                </section>
            </div>

            <section class="wpaa-card wpaa-card-wide">
                <h2><?php echo esc_html__('How to connect', 'wp-agent-access'); ?></h2>
                <p>
                    <?php echo esc_html__('Send the key with every request using one of these methods:', 'wp-agent-access'); ?>
                </p>
                <ul class="wpaa-list">
                    <li><code>Header: X-Agent-Key: YOUR_KEY</code></li>
                    <li><code>Header: X-Secret-Key: YOUR_KEY</code></li>
                    <li><code>Header: Authorization: Bearer YOUR_KEY</code></li>
                    <li><code>?key=YOUR_KEY</code> <?php echo esc_html__('(query string — less preferred)', 'wp-agent-access'); ?></li>
                </ul>
                <p><strong><?php echo esc_html__('REST base URL:', 'wp-agent-access'); ?></strong></p>
                <div class="wpaa-key-box">
                    <code id="wpaa-rest-base"><?php echo esc_html($rest_base); ?></code>
                    <button type="button" class="button" id="wpaa-copy-rest"><?php echo esc_html__('Copy URL', 'wp-agent-access'); ?></button>
                </div>
                <p><strong><?php echo esc_html__('Quick test:', 'wp-agent-access'); ?></strong></p>
                <pre class="wpaa-code">GET <?php echo esc_html(trailingslashit($rest_base) . 'ping'); ?>
X-Agent-Key: YOUR_KEY</pre>
                <p class="description">
                    <?php echo esc_html__('Available groups: files (list/read/write/upload/…), database (tables/query/options), and site report (/wp).', 'wp-agent-access'); ?>
                </p>
            </section>

            <section class="wpaa-card wpaa-card-wide wpaa-danger">
                <h2><?php echo esc_html__('Security notice', 'wp-agent-access'); ?></h2>
                <p>
                    <?php echo esc_html__('This plugin grants powerful access. Only install it on sites you control, rotate the key after sharing it, and disable the API when not needed.', 'wp-agent-access'); ?>
                </p>
            </section>
        </div>
        <?php
    }

}
