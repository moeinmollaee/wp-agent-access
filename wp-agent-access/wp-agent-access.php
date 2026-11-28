<?php
/**
 * Plugin Name: WP Agent Access
 * Plugin URI: https://moeinmollaee.com
 * Description: Secure remote access for AI agents to WordPress files, database, and site internals via a rotatable API key.
 * Version: 1.0.0
 * Author: Moein Mollaee
 * Author URI: https://moeinmollaee.com
 * Text Domain: wp-agent-access
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WPAA_VERSION', '1.0.0');
define('WPAA_PLUGIN_FILE', __FILE__);
define('WPAA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WPAA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WPAA_PLUGIN_BASENAME', plugin_basename(__FILE__));

define('WPAA_OPTION_KEY', 'wpaa_api_key');
define('WPAA_OPTION_ENABLED', 'wpaa_api_enabled');
define('WPAA_OPTION_KEY_CREATED', 'wpaa_api_key_created');

define('WPAA_MAX_READ_BYTES', 1048576);
define('WPAA_MAX_WRITE_BYTES', 2097152);
define('WPAA_MAX_UPLOAD_BYTES', 10485760);
define('WPAA_MAX_DB_ROWS', 500);

require_once WPAA_PLUGIN_DIR . 'includes/class-wpaa-i18n.php';
require_once WPAA_PLUGIN_DIR . 'includes/class-wpaa-auth.php';
require_once WPAA_PLUGIN_DIR . 'includes/class-wpaa-files.php';
require_once WPAA_PLUGIN_DIR . 'includes/class-wpaa-database.php';
require_once WPAA_PLUGIN_DIR . 'includes/class-wpaa-rest.php';
require_once WPAA_PLUGIN_DIR . 'includes/class-wpaa-admin.php';

final class WP_Agent_Access
{
    public static function init()
    {
        WPAA_I18n::init();
        if (class_exists('WPAA_Admin')) {
            WPAA_Admin::init();
        }
        if (class_exists('WPAA_REST')) {
            WPAA_REST::init();
        }

        register_activation_hook(WPAA_PLUGIN_FILE, array(__CLASS__, 'activate'));
        register_deactivation_hook(WPAA_PLUGIN_FILE, array(__CLASS__, 'deactivate'));
    }

    public static function activate()
    {
        if (get_option(WPAA_OPTION_ENABLED, null) === null) {
            add_option(WPAA_OPTION_ENABLED, '1');
        }

        if (!get_option(WPAA_OPTION_KEY)) {
            $key = WPAA_Auth::generate_key();
            update_option(WPAA_OPTION_KEY, $key, false);
            update_option(WPAA_OPTION_KEY_CREATED, current_time('mysql'), false);
            set_transient('wpaa_show_new_key', $key, 10 * MINUTE_IN_SECONDS);
        }

        flush_rewrite_rules();
    }

    public static function deactivate()
    {
        flush_rewrite_rules();
    }
}

WP_Agent_Access::init();
