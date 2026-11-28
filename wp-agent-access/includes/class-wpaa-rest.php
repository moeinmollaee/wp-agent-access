<?php
/**
 * REST API routes for remote agent access.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WPAA_REST
{
    const NS = 'wp-agent-access/v1';

    public static function init()
    {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
        add_filter('rest_pre_serve_request', array(__CLASS__, 'security_headers'), 10, 4);
    }

    public static function security_headers($served, $result, $request, $server)
    {
        $route = $request instanceof WP_REST_Request ? $request->get_route() : '';
        if (is_string($route) && strpos($route, '/' . self::NS) === 0) {
            header('X-Robots-Tag: noindex, nofollow');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
        }
        return $served;
    }

    public static function register_routes()
    {
        $auth = array('WPAA_Auth', 'permission_check');

        register_rest_route(self::NS, '/ping', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'ping'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/wp', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'wp_report'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/list', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'list_dir'),
            'permission_callback' => $auth,
            'args' => array(
                'path' => array('default' => '', 'type' => 'string'),
            ),
        ));

        register_rest_route(self::NS, '/info', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'info'),
            'permission_callback' => $auth,
            'args' => array(
                'path' => array('required' => true, 'type' => 'string'),
            ),
        ));

        register_rest_route(self::NS, '/read', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'read_file'),
            'permission_callback' => $auth,
            'args' => array(
                'path' => array('required' => true, 'type' => 'string'),
                'offset' => array('default' => null),
                'length' => array('default' => null),
            ),
        ));

        register_rest_route(self::NS, '/write', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'write_file'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/delete', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'delete_path'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/mkdir', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'mkdir_path'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/chmod', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'chmod_path'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/upload', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'upload_file'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/copy', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'copy_path'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/move', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'move_path'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/db', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'db_info'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/db/tables', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'db_tables'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/db/describe', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'db_describe'),
            'permission_callback' => $auth,
            'args' => array(
                'table' => array('required' => true, 'type' => 'string'),
            ),
        ));

        register_rest_route(self::NS, '/db/query', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'db_query'),
            'permission_callback' => $auth,
        ));

        register_rest_route(self::NS, '/option', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_option'),
            'permission_callback' => $auth,
            'args' => array(
                'name' => array('required' => true, 'type' => 'string'),
            ),
        ));

        register_rest_route(self::NS, '/option', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'update_option'),
            'permission_callback' => $auth,
        ));
    }

    private static function ok($data, $status = 200)
    {
        return new WP_REST_Response($data, $status);
    }

    private static function fail($message, $status = 400, $extra = array())
    {
        return self::ok(array_merge(array('ok' => false, 'error' => $message), $extra), $status);
    }

    public static function ping()
    {
        return self::ok(array(
            'ok' => true,
            'plugin' => 'wp-agent-access',
            'version' => WPAA_VERSION,
            'time' => date('c'),
            'php' => PHP_VERSION,
            'wp' => get_bloginfo('version'),
            'locale' => get_locale(),
            'host' => isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '',
            'home_url' => home_url('/'),
            'rest_base' => rest_url(self::NS),
            'abspath' => WPAA_Files::wp_root(),
        ));
    }

    public static function wp_report()
    {
        $root = WPAA_Files::wp_root();
        $content = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : ($root . DIRECTORY_SEPARATOR . 'wp-content');
        $uploads = wp_upload_dir(null, false);
        $uploads_path = !empty($uploads['basedir']) ? $uploads['basedir'] : ($content . DIRECTORY_SEPARATOR . 'uploads');

        $theme = wp_get_theme();

        return self::ok(array(
            'ok' => true,
            'data' => array(
                'paths' => array(
                    'root' => $root,
                    'wp_content' => $content,
                    'uploads' => $uploads_path,
                    'plugins' => defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : ($content . DIRECTORY_SEPARATOR . 'plugins'),
                    'mu_plugins' => defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : ($content . DIRECTORY_SEPARATOR . 'mu-plugins'),
                    'themes' => get_theme_root(),
                ),
                'checks' => array(
                    'wp_config' => WPAA_Files::inspect($root . DIRECTORY_SEPARATOR . 'wp-config.php'),
                    'htaccess' => WPAA_Files::inspect($root . DIRECTORY_SEPARATOR . '.htaccess'),
                    'wp_content' => WPAA_Files::inspect($content),
                    'uploads' => WPAA_Files::inspect($uploads_path),
                    'plugins' => WPAA_Files::inspect(defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : ($content . DIRECTORY_SEPARATOR . 'plugins')),
                    'themes' => WPAA_Files::inspect(get_theme_root()),
                ),
                'environment' => array(
                    'php' => PHP_VERSION,
                    'sapi' => PHP_SAPI,
                    'wp' => get_bloginfo('version'),
                    'locale' => get_locale(),
                    'multisite' => is_multisite(),
                    'host' => isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '',
                    'document_root' => isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '',
                    'home' => home_url('/'),
                    'siteurl' => site_url('/'),
                    'memory_limit' => ini_get('memory_limit'),
                    'max_execution_time' => ini_get('max_execution_time'),
                ),
                'theme' => array(
                    'name' => $theme->get('Name'),
                    'stylesheet' => $theme->get_stylesheet(),
                    'template' => $theme->get_template(),
                    'version' => $theme->get('Version'),
                ),
                'active_plugins' => (array) get_option('active_plugins', array()),
                'db' => WPAA_Database::info(),
            ),
        ));
    }

    public static function list_dir(WP_REST_Request $request)
    {
        $full = WPAA_Files::resolve_path($request->get_param('path'));
        if ($full === null) {
            return self::fail('Invalid path');
        }
        if (!is_dir($full) || !is_readable($full)) {
            return self::fail('Directory not readable', 400, array('path' => $full));
        }

        $limit = 500;
        $items = array();
        $entries = scandir($full);
        if ($entries === false) {
            return self::fail('Cannot scan directory', 400, array('path' => $full));
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $item_path = $full . DIRECTORY_SEPARATOR . $entry;
            $items[] = array(
                'name' => $entry,
                'relative' => WPAA_Files::relative_path($item_path),
                'type' => is_link($item_path) ? 'symlink' : (is_dir($item_path) ? 'dir' : 'file'),
                'size' => is_file($item_path) ? filesize($item_path) : null,
                'readable' => is_readable($item_path),
                'writable' => is_writable($item_path),
                'modified' => file_exists($item_path) ? date('c', (int) filemtime($item_path)) : null,
                'url' => is_file($item_path) ? WPAA_Files::path_to_url($item_path) : null,
                'link_target' => is_link($item_path) ? readlink($item_path) : null,
            );
            if (count($items) >= $limit) {
                $items[] = array('name' => '... truncated', 'type' => 'info');
                break;
            }
        }

        return self::ok(array(
            'ok' => true,
            'path' => $full,
            'relative' => WPAA_Files::relative_path($full),
            'count' => count($items),
            'items' => $items,
        ));
    }

    public static function info(WP_REST_Request $request)
    {
        $full = WPAA_Files::resolve_path($request->get_param('path'));
        if ($full === null) {
            return self::fail('Invalid path');
        }
        return self::ok(array('ok' => true, 'data' => WPAA_Files::inspect($full)));
    }

    public static function read_file(WP_REST_Request $request)
    {
        $full = WPAA_Files::resolve_path($request->get_param('path'));
        if ($full === null) {
            return self::fail('Invalid path');
        }
        if (!is_file($full) || !is_readable($full)) {
            return self::fail('File not readable');
        }

        $size = filesize($full);
        $offset_param = $request->get_param('offset');
        $length_param = $request->get_param('length');

        if ($offset_param !== null && $offset_param !== '') {
            $offset = max(0, (int) $offset_param);
        } else {
            $offset = max(0, $size - WPAA_MAX_READ_BYTES);
        }

        $length = ($length_param !== null && $length_param !== '')
            ? max(1, min((int) $length_param, WPAA_MAX_READ_BYTES))
            : WPAA_MAX_READ_BYTES;

        $content = file_get_contents($full, false, null, $offset, $length);
        if ($content === false) {
            return self::fail('Read failed');
        }

        return self::ok(array(
            'ok' => true,
            'path' => $full,
            'relative' => WPAA_Files::relative_path($full),
            'size' => $size,
            'offset' => $offset,
            'length' => strlen($content),
            'truncated' => ($offset > 0) || (($offset + strlen($content)) < $size),
            'content' => $content,
        ));
    }

    public static function write_file(WP_REST_Request $request)
    {
        $rel = $request->get_param('path');
        $content = $request->get_param('content');
        $encoded = $request->get_param('content_b64');
        $append = (bool) $request->get_param('append');

        if ($encoded !== null && $encoded !== '') {
            $decoded = base64_decode((string) $encoded, true);
            if ($decoded === false) {
                return self::fail('Invalid base64 content');
            }
            $content = $decoded;
        }
        if (!is_string($content)) {
            $content = '';
        }
        // Reject accidental empty overwrites unless explicitly allowed.
        if ($content === '' && !(bool) $request->get_param('allow_empty')) {
            return self::fail('Empty content rejected; pass allow_empty=1 to force');
        }
        if (strlen($content) > WPAA_MAX_WRITE_BYTES) {
            return self::fail('Content exceeds max write size');
        }

        $full = WPAA_Files::resolve_path($rel);
        if ($full === null || $rel === '' || $rel === null) {
            return self::fail('Invalid path');
        }

        $dir = dirname($full);
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return self::fail('Cannot create parent directory');
        }

        $flags = $append ? FILE_APPEND | LOCK_EX : LOCK_EX;
        $bytes = @file_put_contents($full, $content, $flags);
        if ($bytes === false) {
            return self::fail('Write failed; check permissions');
        }
        @chmod($full, 0644);

        return self::ok(array(
            'ok' => true,
            'path' => $full,
            'relative' => WPAA_Files::relative_path($full),
            'bytes' => $bytes,
        ));
    }

    public static function delete_path(WP_REST_Request $request)
    {
        $full = WPAA_Files::resolve_path($request->get_param('path'));
        if ($full === null) {
            return self::fail('Invalid path');
        }
        if (!file_exists($full)) {
            return self::fail('Not found');
        }
        if (WPAA_Files::is_protected_path($full)) {
            return self::fail('Protected path');
        }

        if (is_dir($full) && !is_link($full)) {
            $recursive = (bool) $request->get_param('recursive');
            if ($recursive) {
                $ok = self::rrmdir($full);
                return $ok
                    ? self::ok(array('ok' => true, 'deleted' => $full, 'relative' => WPAA_Files::relative_path($full), 'type' => 'dir'))
                    : self::fail('Recursive delete failed');
            }

            $files = array_diff(scandir($full) ?: array(), array('.', '..'));
            if (count($files) > 0) {
                return self::fail('Directory not empty', 400, array(
                    'count' => count($files),
                    'items' => array_values($files),
                ));
            }
            $ok = @rmdir($full);
            return $ok
                ? self::ok(array('ok' => true, 'deleted' => $full, 'relative' => WPAA_Files::relative_path($full), 'type' => 'dir'))
                : self::fail('rmdir failed');
        }

        $ok = @unlink($full);
        return $ok
            ? self::ok(array('ok' => true, 'deleted' => $full, 'relative' => WPAA_Files::relative_path($full), 'type' => 'file'))
            : self::fail('unlink failed');
    }

    private static function rrmdir($dir)
    {
        if (!is_dir($dir)) {
            return false;
        }
        $items = scandir($dir);
        if ($items === false) {
            return false;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                if (!self::rrmdir($path)) {
                    return false;
                }
            } else {
                if (!@unlink($path)) {
                    return false;
                }
            }
        }
        return @rmdir($dir);
    }

    public static function mkdir_path(WP_REST_Request $request)
    {
        $full = WPAA_Files::resolve_path($request->get_param('path'));
        if ($full === null) {
            return self::fail('Invalid path');
        }
        if (is_dir($full)) {
            return self::ok(array(
                'ok' => true,
                'message' => 'Already exists',
                'path' => $full,
                'relative' => WPAA_Files::relative_path($full),
            ));
        }
        if (!wp_mkdir_p($full)) {
            return self::fail('mkdir failed');
        }
        return self::ok(array(
            'ok' => true,
            'path' => $full,
            'relative' => WPAA_Files::relative_path($full),
        ));
    }

    public static function chmod_path(WP_REST_Request $request)
    {
        $full = WPAA_Files::resolve_path($request->get_param('path'));
        if ($full === null) {
            return self::fail('Invalid path');
        }
        if (!file_exists($full)) {
            return self::fail('Not found');
        }
        $mode_raw = $request->get_param('mode');
        $mode = $mode_raw !== null ? octdec(ltrim((string) $mode_raw, '0') ?: '644') : 0644;
        if (!@chmod($full, $mode)) {
            return self::fail('chmod failed');
        }
        return self::ok(array(
            'ok' => true,
            'path' => $full,
            'relative' => WPAA_Files::relative_path($full),
            'mode' => substr(sprintf('%o', $mode), -4),
        ));
    }

    public static function upload_file(WP_REST_Request $request)
    {
        $rel = $request->get_param('path');
        if ($rel === null || $rel === '') {
            $rel = 'wp-content/uploads';
        }
        $dir = WPAA_Files::resolve_path($rel);
        if ($dir === null) {
            return self::fail('Invalid path');
        }
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return self::fail('Cannot create upload directory');
        }

        $files = $request->get_file_params();
        if (empty($files['file']['tmp_name'])) {
            $b64 = $request->get_param('content_b64');
            $name = $request->get_param('filename');
            if ($b64 && $name) {
                $decoded = base64_decode((string) $b64, true);
                if ($decoded === false) {
                    return self::fail('Invalid base64 content');
                }
                if (strlen($decoded) > WPAA_MAX_UPLOAD_BYTES) {
                    return self::fail('Uploaded file exceeds max size');
                }
                $safe = WPAA_Files::safe_upload_name($name);
                $dest = $dir . DIRECTORY_SEPARATOR . $safe;
                if (@file_put_contents($dest, $decoded) === false) {
                    return self::fail('Write failed');
                }
                @chmod($dest, 0644);
                return self::ok(array(
                    'ok' => true,
                    'path' => $dest,
                    'relative' => WPAA_Files::relative_path($dest),
                    'url' => WPAA_Files::path_to_url($dest),
                    'size' => filesize($dest),
                ));
            }
            return self::fail('No file uploaded (field name: file) or content_b64+filename');
        }

        $size = isset($files['file']['size']) ? (int) $files['file']['size'] : 0;
        if ($size > WPAA_MAX_UPLOAD_BYTES) {
            return self::fail('Uploaded file exceeds max size');
        }

        $name = WPAA_Files::safe_upload_name(isset($files['file']['name']) ? $files['file']['name'] : 'upload.bin');
        $dest = $dir . DIRECTORY_SEPARATOR . $name;
        if (file_exists($dest)) {
            $parts = pathinfo($name);
            $base = isset($parts['filename']) ? $parts['filename'] : 'upload';
            $ext = isset($parts['extension']) ? '.' . $parts['extension'] : '';
            $dest = $dir . DIRECTORY_SEPARATOR . $base . '-' . date('Ymd-His') . $ext;
            $name = basename($dest);
        }

        if (!move_uploaded_file($files['file']['tmp_name'], $dest)) {
            return self::fail('move_uploaded_file failed', 500);
        }
        @chmod($dest, 0644);

        return self::ok(array(
            'ok' => true,
            'path' => $dest,
            'relative' => WPAA_Files::relative_path($dest),
            'url' => WPAA_Files::path_to_url($dest),
            'size' => filesize($dest),
        ));
    }

    public static function copy_path(WP_REST_Request $request)
    {
        $from = WPAA_Files::resolve_path($request->get_param('from'));
        $to = WPAA_Files::resolve_path($request->get_param('to'));
        if ($from === null || $to === null) {
            return self::fail('Invalid path');
        }
        if (!is_file($from) || !is_readable($from)) {
            return self::fail('Source not readable');
        }
        $dir = dirname($to);
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return self::fail('Cannot create destination directory');
        }
        if (!@copy($from, $to)) {
            return self::fail('Copy failed');
        }
        return self::ok(array(
            'ok' => true,
            'from' => $from,
            'to' => $to,
            'relative' => WPAA_Files::relative_path($to),
        ));
    }

    public static function move_path(WP_REST_Request $request)
    {
        $from = WPAA_Files::resolve_path($request->get_param('from'));
        $to = WPAA_Files::resolve_path($request->get_param('to'));
        if ($from === null || $to === null) {
            return self::fail('Invalid path');
        }
        if (!file_exists($from)) {
            return self::fail('Source not found');
        }
        if (WPAA_Files::is_protected_path($from)) {
            return self::fail('Protected path');
        }
        $dir = dirname($to);
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return self::fail('Cannot create destination directory');
        }
        if (!@rename($from, $to)) {
            return self::fail('Move failed');
        }
        return self::ok(array(
            'ok' => true,
            'from' => $from,
            'to' => $to,
            'relative' => WPAA_Files::relative_path($to),
        ));
    }

    public static function db_info()
    {
        return self::ok(array('ok' => true, 'data' => WPAA_Database::info()));
    }

    public static function db_tables()
    {
        $tables = WPAA_Database::tables();
        if (is_wp_error($tables)) {
            return $tables;
        }
        return self::ok(array('ok' => true, 'count' => count($tables), 'tables' => $tables));
    }

    public static function db_describe(WP_REST_Request $request)
    {
        $columns = WPAA_Database::describe($request->get_param('table'));
        if (is_wp_error($columns)) {
            return $columns;
        }
        return self::ok(array(
            'ok' => true,
            'table' => $request->get_param('table'),
            'columns' => $columns,
        ));
    }

    public static function db_query(WP_REST_Request $request)
    {
        $sql = $request->get_param('sql');
        $allow_write = (bool) $request->get_param('allow_write');
        $limit = $request->get_param('limit');

        $result = WPAA_Database::query($sql, $allow_write, $limit);
        if (is_wp_error($result)) {
            return $result;
        }

        return self::ok(array_merge(array('ok' => true), $result));
    }

    public static function get_option(WP_REST_Request $request)
    {
        $result = WPAA_Database::get_option($request->get_param('name'));
        if (is_wp_error($result)) {
            return $result;
        }
        return self::ok(array_merge(array('ok' => true), $result));
    }

    public static function update_option(WP_REST_Request $request)
    {
        $name = $request->get_param('name');
        $value = $request->get_param('value');
        $json = $request->get_param('value_json');

        if ($json !== null && $json !== '') {
            $decoded = json_decode((string) $json, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return self::fail('Invalid value_json: ' . json_last_error_msg());
            }
            $value = $decoded;
        }

        $result = WPAA_Database::update_option_value($name, $value, $request->get_param('autoload'));
        if (is_wp_error($result)) {
            return $result;
        }

        return self::ok(array_merge(array('ok' => true), $result));
    }
}
