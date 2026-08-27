<?php

/**
 * HostFlow configuration example.
 *
 * Copy this file to config/config.php and fill in real values, or simply run the
 * web installer at /install/ which writes the file for you.
 *
 * NEVER commit config/config.php - it holds database credentials and the
 * encryption key used to protect CyberPanel and payment gateway secrets.
 */

return [
    'app' => [
        // Public base URL with no trailing slash, e.g. https://billing.example.com
        'url' => 'https://billing.example.com',

        // Keep false in production: true prints PHP errors to the browser.
        'debug' => false,

        // Base64 encoded 32-byte key. Generate with:
        //   php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
        // Changing this makes every stored credential unreadable.
        'key' => '',

        // Set true only when behind a proxy/CDN you control (Cloudflare, ALB).
        // It makes the app trust X-Forwarded-For / CF-Connecting-IP.
        'trust_proxy' => false,

        // Emit HSTS headers. Only enable once HTTPS works everywhere.
        'force_https' => false,
    ],

    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'hostflow',
        'user'    => 'hostflow',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'session' => [
        'name'     => 'hostflow_session',
        'lifetime' => 7200,
    ],

    'cron' => [
        // Shared secret required to trigger cron endpoints over HTTP as a
        // fallback when shell cron is unavailable:
        //   https://your-domain/cron/run?job=billing&key=<token>
        // Leave empty to disable HTTP cron triggering entirely (recommended).
        'http_key' => '',
    ],
];
