<?php
/**
 * Filesystem helpers scoped to the WordPress root.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WPAA_Files
{
    public static function wp_root()
    {
        $root = realpath(ABSPATH);
        return $root !== false ? $root : rtrim(ABSPATH, '/\\');
    }

    public static function normalize_path($path)
    {
        return rtrim(str_replace('\\', '/', (string) $path), '/');
    }

    public static function starts_with($haystack, $needle)
    {
        return $needle === '' || strpos($haystack, $needle) === 0;
    }

    public static function relative_path($path)
    {
        $root = self::normalize_path(self::wp_root());
        $path_norm = self::normalize_path($path);

        if ($path_norm === $root) {
            return '';
        }
        if (self::starts_with($path_norm, $root . '/')) {
            return substr($path_norm, strlen($root) + 1);
        }

        return $path;
    }

    public static function path_to_url($path)
    {
        $rel = self::relative_path($path);
        if ($rel === '' || $rel === $path) {
            return null;
        }

        return home_url('/' . str_replace('%2F', '/', rawurlencode($rel)));
    }

    /**
     * Resolve a relative path under ABSPATH. Blocks traversal and stream wrappers.
     */
    public static function resolve_path($relative)
    {
        $relative = str_replace('\\', '/', trim((string) $relative));
        $relative = ltrim($relative, '/');

        if (strpos($relative, "\0") !== false || preg_match('#(^|/)\.\.(/|$)#', $relative)) {
            return null;
        }
        if (preg_match('#^[a-z][a-z0-9+\-.]*:#i', $relative)) {
            return null;
        }

        $root = realpath(self::wp_root());
        if ($root === false) {
            return null;
        }

        if ($relative === '') {
            return $root;
        }

        $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $real = realpath($full);
        $root_norm = self::normalize_path($root);

        if ($real !== false) {
            $real_norm = self::normalize_path($real);
            return (self::starts_with($real_norm, $root_norm . '/') || $real_norm === $root_norm) ? $real : null;
        }

        $parent = realpath(dirname($full));
        if ($parent === false) {
            return null;
        }

        $parent_norm = self::normalize_path($parent);
        if (!self::starts_with($parent_norm, $root_norm . '/') && $parent_norm !== $root_norm) {
            return null;
        }

        return $full;
    }

    public static function inspect($path)
    {
        $exists = file_exists($path);
        $info = array(
            'path' => $path,
            'relative' => self::relative_path($path),
            'exists' => $exists,
            'type' => !$exists ? 'missing' : (is_link($path) ? 'symlink' : (is_dir($path) ? 'dir' : 'file')),
            'readable' => $exists && is_readable($path),
            'writable' => $exists && is_writable($path),
            'perms' => $exists ? substr(sprintf('%o', fileperms($path)), -4) : null,
            'url' => ($exists && is_file($path)) ? self::path_to_url($path) : null,
        );

        if ($exists && is_link($path)) {
            $info['link_target'] = readlink($path);
            $info['link_resolved'] = realpath($path) ?: null;
        }
        if ($exists && is_file($path)) {
            $info['size'] = filesize($path);
            $info['modified'] = date('c', (int) filemtime($path));
        }

        return $info;
    }

    public static function is_protected_path($path)
    {
        $real = realpath($path);
        if ($real === false) {
            return false;
        }

        $root = self::wp_root();
        $protected = array_filter(array(
            realpath($root . DIRECTORY_SEPARATOR . 'wp-config.php'),
            realpath($root . DIRECTORY_SEPARATOR . 'index.php'),
            realpath($root . DIRECTORY_SEPARATOR . 'wp-load.php'),
            realpath($root . DIRECTORY_SEPARATOR . 'wp-settings.php'),
            realpath(WPAA_PLUGIN_FILE),
        ));

        return in_array($real, $protected, true);
    }

    public static function safe_upload_name($name)
    {
        $name = basename((string) $name);
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name);
        $name = trim($name, '.-');
        return $name !== '' ? $name : 'upload.bin';
    }
}
