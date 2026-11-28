<?php
/**
 * API key generation, storage, and request authentication.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WPAA_Auth
{
    public static function generate_key()
    {
        try {
            $bytes = random_bytes(32);
        } catch (Exception $e) {
            $bytes = openssl_random_pseudo_bytes(32);
        }

        return 'wpaa_' . bin2hex($bytes);
    }

    public static function get_key()
    {
        $key = get_option(WPAA_OPTION_KEY, '');
        return is_string($key) ? $key : '';
    }

    public static function is_enabled()
    {
        return get_option(WPAA_OPTION_ENABLED, '1') === '1';
    }

    public static function rotate_key()
    {
        $key = self::generate_key();
        update_option(WPAA_OPTION_KEY, $key, false);
        update_option(WPAA_OPTION_KEY_CREATED, current_time('mysql'), false);
        return $key;
    }

    public static function extract_key_from_request(WP_REST_Request $request)
    {
        $key = $request->get_header('x_agent_key');
        if (!$key) {
            $key = $request->get_header('x_secret_key');
        }
        if (!$key) {
            $auth = $request->get_header('authorization');
            if (is_string($auth) && preg_match('/^\s*Bearer\s+(.+)\s*$/i', $auth, $m)) {
                $key = $m[1];
            }
        }
        if (!$key) {
            $key = $request->get_param('key');
        }

        return is_string($key) ? trim($key) : '';
    }

    public static function permission_check(WP_REST_Request $request)
    {
        if (!self::is_enabled()) {
            return new WP_Error(
                'wpaa_disabled',
                __('API access is disabled.', 'wp-agent-access'),
                array('status' => 403)
            );
        }

        $stored = self::get_key();
        if ($stored === '') {
            return new WP_Error(
                'wpaa_no_key',
                __('No API key configured.', 'wp-agent-access'),
                array('status' => 403)
            );
        }

        $provided = self::extract_key_from_request($request);
        if ($provided === '' || !hash_equals($stored, $provided)) {
            return new WP_Error(
                'wpaa_unauthorized',
                __('Invalid or missing API key.', 'wp-agent-access'),
                array('status' => 401)
            );
        }

        return true;
    }
}
