<?php

function advindex_load_env(string $path): void
{
    if (!is_readable($path)) {
        return;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (strpos($line, '=') === false) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        $_ENV[$name] = $value;
        putenv("$name=$value");
    }
}

advindex_load_env(__DIR__ . '/.env');

function advindex_config(): array
{
    return [
        'db_host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
        'db_name' => $_ENV['DB_NAME'] ?? 'AdvIndex',
        'db_user' => $_ENV['DB_USER'] ?? 'root',
        'db_pass' => $_ENV['DB_PASS'] ?? '',
        'openai_occupation_key' => $_ENV['OPENAI_OCCUPATION_API_KEY'] ?? '',
        'openai_about_key' => $_ENV['OPENAI_ABOUT_API_KEY'] ?? '',
    ];
}

function advindex_require_openai_key(string $which = 'occupation'): string
{
    $cfg = advindex_config();
    $key = $which === 'about' ? $cfg['openai_about_key'] : $cfg['openai_occupation_key'];

    if ($key === '') {
        $envName = $which === 'about' ? 'OPENAI_ABOUT_API_KEY' : 'OPENAI_OCCUPATION_API_KEY';
        throw new RuntimeException("Missing $envName. Copy .env.example to .env and set the key.");
    }

    return $key;
}

function advindex_pdo(): PDO
{
    $cfg = advindex_config();

    return new PDO(
        "mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4",
        $cfg['db_user'],
        $cfg['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}
