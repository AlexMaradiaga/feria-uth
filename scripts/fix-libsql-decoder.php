<?php

// Driver 1.7.1 guesses which text columns contain blobs. That corrupts
// Laravel ciphertext and converts JSON text before the application reads it.
$path = dirname(__DIR__).'/vendor/tursodatabase/turso-driver-laravel/src/helpers.php';
$code = file_get_contents($path);
if ($code === false) {
    exit(1);
}

$replacement = <<<'PHP'
function decodeDoubleBase64Rows(array $rows): array
{
    // Only decode blobs explicitly marked by the driver's parameter encoder.
    foreach ($rows as &$row) {
        foreach ($row as &$value) {
            if (is_string($value) && str_starts_with($value, 'libsqlblob:')) {
                $value = base64_decode(base64_decode(substr($value, strlen('libsqlblob:'))));
            }
        }
        unset($value);
    }
    unset($row);
    return $rows;
}

PHP;

$code = str_replace("\r\n", "\n", $code);
if (str_contains($code, $replacement)) {
    exit(0);
}

$start = strpos($code, 'function decodeDoubleBase64Rows(array $rows): array');
$end = strpos($code, 'function decodeBlobs(array $row): array');
if ($start === false || $end === false || $end <= $start
    || ! str_contains(substr($code, $start, $end - $start), '$isValidDateOrTimestamp')) {
    fwrite(STDERR, "Revisa el parche de lectura de libSQL tras actualizar el controlador.\n");
    exit(1);
}

if (file_put_contents($path, substr($code, 0, $start).$replacement."\n".substr($code, $end)) === false) {
    exit(1);
}
