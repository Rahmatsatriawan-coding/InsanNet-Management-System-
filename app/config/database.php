<?php

date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$failDatabaseInit = static function (string $logMessage, string $publicMessage): never {
    error_log($logMessage);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $publicMessage . "\n");
        exit(1);
    }
    http_response_code(500);
    exit('500 - ' . $publicMessage);
};

$envPath = dirname(__DIR__, 2) . '/.env';

if (!file_exists($envPath)) {
    $failDatabaseInit('File .env tidak ditemukan: ' . $envPath, 'Konfigurasi sistem tidak tersedia.');
}

// memeriksa konfigurasi .env
$config = parse_ini_file($envPath, false, INI_SCANNER_RAW);

if ($config === false) {
    $failDatabaseInit('Gagal membaca file .env.', 'Konfigurasi sistem tidak valid.');
}

// mengambil konfigurasi database
$host     = $config['DB_HOST'] ?? 'localhost';
$database = $config['DB_NAME'] ?? 'insannet';
$username = $config['DB_USER'] ?? 'root';
$password = $config['DB_PASS'] ?? '';

// menghubungkan ke MySQL tanpa mengekspos detail error/kredensial
try {
    $koneksi = new mysqli($host, $username, $password, $database);
    $koneksi->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    $failDatabaseInit(
        'Koneksi database gagal: ' . $exception->getMessage(),
        'Layanan sedang mengalami gangguan koneksi database.'
    );
}
