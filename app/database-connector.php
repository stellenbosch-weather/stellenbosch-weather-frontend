<?php
require_once __DIR__ . '/settings-loader.php';

class DatabaseConnector
{
    private $connection;

    function __construct($logging = false)
    {
        $settings = loadSettings();
        // Existing installations can migrate each web role separately.
        $role = $logging ? 'download_log' : 'web_read';
        $db = $settings[$role] ?? $settings['database'] ?? [];
        foreach (['host', 'port', 'database', 'username', 'password'] as $key) {
            if (!isset($db[$key]) || $db[$key] === '') {
                throw new RuntimeException('Incomplete database configuration');
            }
        }
        $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['database']};charset=utf8mb4";
        $this->connection = new PDO($dsn, $db['username'], $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 2,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => true,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            PDO::MYSQL_ATTR_LOCAL_INFILE => false
        ]);
    }

    function getConnection()
    {
        return $this->connection;
    }

    function closeConnection()
    {
        $this->connection = null;
    }
}
