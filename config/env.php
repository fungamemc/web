<?php
function loadEnv(string $path): void {
    if (!file_exists($path)) {
        die("Error critico: No encuentro el archivo .env en esta ruta: " . $path);
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        
        if (str_starts_with($line, '#') || empty($line)) {
            continue;
        }

        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if (preg_match('/^"(.+)"$/', $value, $matches)) {
                $value = $matches[1];
            }

            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }
    }
}

loadEnv(__DIR__ . '/../.env');