<?php
/**
 * Minimal .po → .mo compiler (no gettext binary required).
 *
 * Usage: php tools/po-to-mo.php path/to/file.po path/to/file.mo
 */

if ($argc < 3) {
    fwrite(STDERR, "Usage: php po-to-mo.php input.po output.mo\n");
    exit(1);
}

$poPath = $argv[1];
$moPath = $argv[2];

if (!is_readable($poPath)) {
    fwrite(STDERR, "Cannot read {$poPath}\n");
    exit(1);
}

$entries = parse_po(file_get_contents($poPath));
write_mo($entries, $moPath);
echo 'Wrote ' . $moPath . ' (' . count($entries) . " entries)\n";

function po_unescape($s)
{
    $s = str_replace(array('\\n', '\\t', '\\r', '\\"', '\\\\'), array("\n", "\t", "\r", '"', '\\'), $s);
    return $s;
}

function parse_po($text)
{
    $lines = preg_split("/\r\n|\n|\r/", $text);
    $entries = array();
    $msgid = null;
    $msgstr = null;
    $mode = null;

    $commit = function () use (&$entries, &$msgid, &$msgstr, &$mode) {
        if ($msgid !== null && $msgstr !== null) {
            $entries[] = array($msgid, $msgstr);
        }
        $msgid = null;
        $msgstr = null;
        $mode = null;
    };

    foreach ($lines as $line) {
        if ($line === '' || (isset($line[0]) && $line[0] === '#')) {
            if ($line === '') {
                $commit();
            }
            continue;
        }

        if (preg_match('/^msgid\s+"(.*)"\s*$/s', $line, $m)) {
            if ($mode === 'msgstr') {
                $commit();
            }
            $mode = 'msgid';
            $msgid = po_unescape($m[1]);
            $msgstr = null;
            continue;
        }

        if (preg_match('/^msgstr\s+"(.*)"\s*$/s', $line, $m)) {
            $mode = 'msgstr';
            $msgstr = po_unescape($m[1]);
            continue;
        }

        if (preg_match('/^"(.*)"\s*$/s', $line, $m)) {
            $chunk = po_unescape($m[1]);
            if ($mode === 'msgid') {
                $msgid .= $chunk;
            } elseif ($mode === 'msgstr') {
                $msgstr .= $chunk;
            }
        }
    }

    $commit();
    return $entries;
}

function write_mo(array $entries, $path)
{
    usort($entries, function ($a, $b) {
        return strcmp($a[0], $b[0]);
    });

    $count = count($entries);
    $ids = '';
    $strs = '';
    $id_offsets = array();
    $str_offsets = array();

    foreach ($entries as $entry) {
        $id_offsets[] = array(strlen($entry[0]), strlen($ids));
        $ids .= $entry[0] . "\0";
        $str_offsets[] = array(strlen($entry[1]), strlen($strs));
        $strs .= $entry[1] . "\0";
    }

    $header_size = 28;
    $table_size = 8 * $count;
    $ids_table_offset = $header_size;
    $strs_table_offset = $ids_table_offset + $table_size;
    $ids_data_offset = $strs_table_offset + $table_size;
    $strs_data_offset = $ids_data_offset + strlen($ids);

    $out = '';
    $out .= pack('V', 0x950412de);
    $out .= pack('V', 0);
    $out .= pack('V', $count);
    $out .= pack('V', $ids_table_offset);
    $out .= pack('V', $strs_table_offset);
    $out .= pack('V', 0);
    $out .= pack('V', 0);

    foreach ($id_offsets as $o) {
        $out .= pack('VV', $o[0], $ids_data_offset + $o[1]);
    }
    foreach ($str_offsets as $o) {
        $out .= pack('VV', $o[0], $strs_data_offset + $o[1]);
    }

    $out .= $ids;
    $out .= $strs;

    if (file_put_contents($path, $out) === false) {
        fwrite(STDERR, "Failed writing {$path}\n");
        exit(1);
    }
}
