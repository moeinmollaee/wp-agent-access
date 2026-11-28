<?php
/**
 * Database access helpers via $wpdb.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WPAA_Database
{
    public static function info()
    {
        global $wpdb;

        return array(
            'prefix' => $wpdb->prefix,
            'base_prefix' => $wpdb->base_prefix,
            'charset' => $wpdb->charset,
            'collate' => $wpdb->collate,
            'db_version' => get_option('db_version'),
            'last_error' => $wpdb->last_error,
            'blog_id' => function_exists('get_current_blog_id') ? get_current_blog_id() : 1,
        );
    }

    public static function tables()
    {
        global $wpdb;

        $rows = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A);
        if (!is_array($rows)) {
            return new WP_Error('wpaa_db_error', $wpdb->last_error ?: 'SHOW TABLE STATUS failed', array('status' => 500));
        }

        $tables = array();
        foreach ($rows as $row) {
            $name = isset($row['Name']) ? $row['Name'] : '';
            $tables[] = array(
                'name' => $name,
                'engine' => isset($row['Engine']) ? $row['Engine'] : null,
                'rows' => isset($row['Rows']) ? (int) $row['Rows'] : null,
                'data_length' => isset($row['Data_length']) ? (int) $row['Data_length'] : null,
                'index_length' => isset($row['Index_length']) ? (int) $row['Index_length'] : null,
                'collation' => isset($row['Collation']) ? $row['Collation'] : null,
                'comment' => isset($row['Comment']) ? $row['Comment'] : null,
                'is_wp' => ($name !== '' && strpos($name, $wpdb->prefix) === 0),
            );
        }

        return $tables;
    }

    public static function describe($table)
    {
        global $wpdb;

        $table = self::sanitize_identifier($table);
        if ($table === null) {
            return new WP_Error('wpaa_invalid_table', 'Invalid table name', array('status' => 400));
        }

        $columns = $wpdb->get_results('DESCRIBE `' . str_replace('`', '``', $table) . '`', ARRAY_A);
        if (!is_array($columns)) {
            return new WP_Error('wpaa_db_error', $wpdb->last_error ?: 'DESCRIBE failed', array('status' => 500));
        }

        return $columns;
    }

    public static function query($sql, $allow_write = false, $limit = null)
    {
        global $wpdb;

        $sql = trim((string) $sql);
        if ($sql === '') {
            return new WP_Error('wpaa_empty_sql', 'SQL is empty', array('status' => 400));
        }

        if (self::contains_multiple_statements($sql)) {
            return new WP_Error('wpaa_multi_sql', 'Multiple statements are not allowed', array('status' => 400));
        }

        $type = self::detect_query_type($sql);
        if ($type === 'unknown') {
            return new WP_Error('wpaa_unsupported_sql', 'Unsupported SQL statement', array('status' => 400));
        }

        if ($type !== 'select' && !$allow_write) {
            return new WP_Error(
                'wpaa_write_blocked',
                'Write queries require allow_write=1',
                array('status' => 403, 'type' => $type)
            );
        }

        if ($type === 'select') {
            if ($limit === null) {
                $limit = WPAA_MAX_DB_ROWS;
            }
            $limit = max(1, min((int) $limit, WPAA_MAX_DB_ROWS));

            if (!preg_match('/\bLIMIT\s+\d+/i', $sql)) {
                $sql .= ' LIMIT ' . $limit;
            }

            $rows = $wpdb->get_results($sql, ARRAY_A);
            if ($rows === null && $wpdb->last_error) {
                return new WP_Error('wpaa_db_error', $wpdb->last_error, array('status' => 500));
            }

            return array(
                'type' => 'select',
                'row_count' => is_array($rows) ? count($rows) : 0,
                'rows' => is_array($rows) ? $rows : array(),
                'last_error' => $wpdb->last_error,
            );
        }

        $result = $wpdb->query($sql);
        if ($result === false) {
            return new WP_Error('wpaa_db_error', $wpdb->last_error ?: 'Query failed', array('status' => 500));
        }

        return array(
            'type' => $type,
            'affected_rows' => (int) $result,
            'insert_id' => (int) $wpdb->insert_id,
            'last_error' => $wpdb->last_error,
        );
    }

    public static function get_option($name)
    {
        if (!is_string($name) || $name === '') {
            return new WP_Error('wpaa_invalid_option', 'Option name required', array('status' => 400));
        }

        $exists = self::option_exists($name);
        return array(
            'name' => $name,
            'exists' => $exists,
            'value' => $exists ? get_option($name) : null,
        );
    }

    public static function update_option_value($name, $value, $autoload = null)
    {
        if (!is_string($name) || $name === '') {
            return new WP_Error('wpaa_invalid_option', 'Option name required', array('status' => 400));
        }

        if ($autoload === null) {
            $ok = update_option($name, $value, false);
        } else {
            $ok = update_option($name, $value, (bool) $autoload);
        }

        return array(
            'name' => $name,
            'updated' => (bool) $ok,
            'value' => get_option($name),
        );
    }

    private static function option_exists($name)
    {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            $name
        ));
        return $found !== null;
    }

    private static function sanitize_identifier($name)
    {
        $name = trim((string) $name);
        if ($name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            return null;
        }
        return $name;
    }

    private static function contains_multiple_statements($sql)
    {
        $stripped = preg_replace("/'([^'\\\\]|\\\\.)*'/", "''", $sql);
        $stripped = preg_replace('/"([^"\\\\]|\\\\.)*"/', '""', $stripped);
        return strpos($stripped, ';') !== false;
    }

    private static function detect_query_type($sql)
    {
        if (!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE|SET)\b/i', $sql, $m)) {
            return 'unknown';
        }

        $keyword = strtoupper($m[1]);
        if (in_array($keyword, array('SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN'), true)) {
            return 'select';
        }
        if (in_array($keyword, array('INSERT', 'REPLACE'), true)) {
            return 'insert';
        }
        if ($keyword === 'UPDATE') {
            return 'update';
        }
        if ($keyword === 'DELETE') {
            return 'delete';
        }

        return 'write';
    }
}
