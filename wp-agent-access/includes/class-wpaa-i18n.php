<?php
/**
 * Internationalization: Persian when the current user/dashboard language is fa*, otherwise English.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WPAA_I18n
{
    const DOMAIN = 'wp-agent-access';

    public static function init()
    {
        add_action('plugins_loaded', array(__CLASS__, 'load_textdomain'), 1);
        add_filter('plugin_locale', array(__CLASS__, 'filter_plugin_locale'), 10, 2);
    }

    /**
     * Force fa_IR for Persian UI languages; English for everything else.
     */
    public static function filter_plugin_locale($locale, $domain)
    {
        if ($domain !== self::DOMAIN) {
            return $locale;
        }

        $ui_locale = self::ui_locale();
        if (self::is_persian_locale($ui_locale)) {
            return 'fa_IR';
        }

        return 'en_US';
    }

    public static function load_textdomain()
    {
        load_plugin_textdomain(
            self::DOMAIN,
            false,
            dirname(WPAA_PLUGIN_BASENAME) . '/languages'
        );
    }

    /**
     * Prefer the logged-in user's language in wp-admin; otherwise fall back to site locale.
     */
    public static function ui_locale()
    {
        if (function_exists('get_user_locale') && is_user_logged_in()) {
            $user_locale = get_user_locale();
            if (is_string($user_locale) && $user_locale !== '') {
                return $user_locale;
            }
        }

        if (function_exists('determine_locale')) {
            $determined = determine_locale();
            if (is_string($determined) && $determined !== '') {
                return $determined;
            }
        }

        if (function_exists('get_locale')) {
            return (string) get_locale();
        }

        return 'en_US';
    }

    public static function is_persian_locale($locale = null)
    {
        if ($locale === null) {
            $locale = self::ui_locale();
        }

        $locale = strtolower(str_replace('-', '_', (string) $locale));
        return strpos($locale, 'fa') === 0;
    }

    public static function is_rtl_ui()
    {
        return self::is_persian_locale();
    }
}
