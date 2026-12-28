<?php

require_once __DIR__ . '/../../../app/database-connector.php';
require_once __DIR__ . '/../../../app/validation.php';

/**
 * @param string $time
 * @param string $postData
 * @param string $email
 */
function logDownload($time, $postData, $email)
{
    $db = new DatabaseConnector(true);
    $conn = $db->getConnection();

    $ip = filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ?: null;

    $query = "INSERT INTO `weatheDataDownload` (`DateTime`, `IP`, `Post`, `Time`, `Email`)
              VALUES (NOW(), :ip, :postData, :time, :email)";

    $stmt = $conn->prepare($query);
    $stmt->execute([
        ':ip' => $ip,
        ':postData' => $postData,
        ':time' => (int)round($time),
        ':email' => $email
    ]);
}

function downloadFile($file)
{
    $name = ARCHIVES[$file];
    $root = isset(GHCN_ARCHIVES[$file]) ? private_directory(application_root() . '/resources')
        : private_directory(loadSettings()['paths']['data_dumps']);
    $path = $root . '/' . $name;
    clearstatcache(true, $path);
    if (is_link($path) || !is_file($path) || realpath($path) !== $path || !is_readable($path)) {
        api_error(404, 'Archive unavailable.');
    }
    send_zip($path, $name);
}

function send_zip($path, $name) {
    $file = lstat($path);
    $stream = fopen($path, 'rb');
    $opened = $stream ? fstat($stream) : false;
    if (!$file || !$opened || !$opened['size'] || $opened['ino'] !== $file['ino']
        || $opened['dev'] !== $file['dev'] || ($opened['mode'] & 0170000) !== 0100000) {
        throw new RuntimeException('Cannot open archive');
    }
    // A PHP output buffer can otherwise accumulate the entire historical archive.
    while (ob_get_level() > 0) {
        if (!ob_end_clean()) {
            throw new RuntimeException('Cannot disable download buffering');
        }
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . $opened['size']);
    try {
        $remaining = $opened['size'];
        while ($remaining > 0) {
            $chunk = fread($stream, min(65536, $remaining));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Archive read failed');
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
    } finally {
        fclose($stream);
    }
}

function write_csv_row($stream, $row) {
    foreach ($row as &$cell) {
        // Preserve signed measurements. Treat formula-like text as literal data.
        if (is_string($cell) && !is_numeric($cell) && preg_match('/^\s*[=+@-]|^[\t\r\n]/', $cell)) {
            $cell = "'" . $cell;
        }
    }
    if (fputcsv($stream, $row) === false) {
        throw new RuntimeException('CSV write failed');
    }
}

function downloadHistory($start, $end) {

    $db = new DatabaseConnector();
    $conn = $db->getConnection();
    // Stream rows from MySQL instead of buffering the complete export in memory.
    $conn->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

    $sql = "SELECT * FROM SB_TMin WHERE TimeStamp BETWEEN :start AND :end ORDER BY TimeStamp";
    $stmt = $conn->prepare($sql);

    $timezone = new DateTimeZone('Africa/Johannesburg');
    $start->setTimezone($timezone);
    $end->setTimezone($timezone);

    $startStr = $start->format('Y-m-d H:i:s');
    $endStr = $end->format('Y-m-d H:i:s');

    $stmt->bindParam(':start', $startStr);
    $stmt->bindParam(':end', $endStr);
    $stmt->execute();

    set_time_limit(300);

    // Return no content before creating files when this range has no readings.
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        $stmt->closeCursor();
        http_response_code(204);
        return;
    }

    $base = 'weather_data_sb_' . $start->getTimestamp() . '_' . $end->getTimestamp();
    $csv = temporary_directory() . '/export.csv';
    $archive = temporary_directory() . '/export.zip';
    $stream = fopen($csv, 'xb');
    if (!$stream) {
        throw new RuntimeException('Cannot create CSV');
    }
    try {
        write_csv_row($stream, array_keys($row));
        do {
            write_csv_row($stream, $row);
        } while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false);
        if (!fflush($stream)) {
            throw new RuntimeException('Cannot flush CSV');
        }
    } finally {
        fclose($stream);
        $stmt->closeCursor();
    }

    $zip = new ZipArchive();
    if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true ||
        !$zip->addFile($csv, $base . '.csv') || !$zip->close()) {
        throw new RuntimeException('Cannot create ZIP');
    }
    send_zip($archive, $base . '.zip');
}
