<?php

declare(strict_types=1);

/**
 * HostFlow web installer.
 *
 * Self-contained on purpose: it must run before config/config.php exists, so it
 * cannot rely on the application kernel. It only borrows the small pieces that
 * are safe without configuration (PDO factory, encryption key generator, SQL
 * runner).
 *
 * After a successful install it writes storage/installed.lock; every later
 * request to /install/ is then refused until that file is removed.
 */

define('BASE_PATH', dirname(__DIR__));
define('INSTALL_LOCK', BASE_PATH . '/storage/installed.lock');
define('CONFIG_FILE', BASE_PATH . '/config/config.php');

require BASE_PATH . '/vendor/autoload.php';

use App\Core\Database;
use App\Core\Encryption;
use App\Services\SqlRunner;

date_default_timezone_set('UTC');
error_reporting(E_ALL);
ini_set('display_errors', '0');

session_name('hostflow_install');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
session_start();

if (!isset($_SESSION['install'])) {
    $_SESSION['install'] = [];
}
if (!isset($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}

/** @var array<string,mixed> $state */
$state  = &$_SESSION['install'];
$errors = [];
$notice = null;

$steps = [
    1 => 'System requirements',
    2 => 'Database',
    3 => 'Administrator',
    4 => 'Application',
    5 => 'Email delivery',
    6 => 'Finish',
];

// ---------------------------------------------------------------------------
// Already installed guard
// ---------------------------------------------------------------------------
$alreadyInstalled = is_file(INSTALL_LOCK);

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function h(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

/**
 * @return array<string,array{label:string,ok:bool,detail:string,required:bool}>
 */
function requirementChecks(): array
{
    $checks = [];

    $checks['php'] = [
        'label'    => 'PHP 8.2 or newer',
        'ok'       => PHP_VERSION_ID >= 80200,
        'detail'   => 'Detected ' . PHP_VERSION,
        'required' => true,
    ];

    foreach (['pdo_mysql', 'curl', 'openssl', 'mbstring', 'json'] as $ext) {
        $checks['ext_' . $ext] = [
            'label'    => 'Extension: ' . $ext,
            'ok'       => extension_loaded($ext),
            'detail'   => extension_loaded($ext) ? 'Loaded' : 'Not loaded',
            'required' => true,
        ];
    }
    foreach (['fileinfo', 'zip', 'gd'] as $ext) {
        $checks['ext_' . $ext] = [
            'label'    => 'Extension: ' . $ext . ' (recommended)',
            'ok'       => extension_loaded($ext),
            'detail'   => extension_loaded($ext) ? 'Loaded' : 'Not loaded - uploads/backups work with reduced validation',
            'required' => false,
        ];
    }

    foreach ([
        'config'            => BASE_PATH . '/config',
        'storage/logs'      => BASE_PATH . '/storage/logs',
        'storage/cache'     => BASE_PATH . '/storage/cache',
        'storage/uploads'   => BASE_PATH . '/storage/uploads',
        'storage/backups'   => BASE_PATH . '/storage/backups',
    ] as $label => $path) {
        if (!is_dir($path)) {
            @mkdir($path, 0755, true);
        }
        $writable                     = is_dir($path) && is_writable($path);
        $checks['dir_' . $label]      = [
            'label'    => 'Writable: ' . $label . '/',
            'ok'       => $writable,
            'detail'   => $writable ? 'Writable' : 'Not writable - chmod 755 (or 775) required',
            'required' => true,
        ];
    }

    $checks['vendor'] = [
        'label'    => 'Composer dependencies',
        'ok'       => is_file(BASE_PATH . '/vendor/autoload.php'),
        'detail'   => is_file(BASE_PATH . '/vendor/autoload.php') ? 'Present' : 'vendor/ is missing',
        'required' => true,
    ];

    return $checks;
}

function requirementsPassed(): bool
{
    foreach (requirementChecks() as $check) {
        if ($check['required'] && !$check['ok']) {
            return false;
        }
    }

    return true;
}

function guessAppUrl(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    // /install/index.php -> strip the trailing /install
    $dir = preg_replace('#/install/?$#', '', $dir) ?? '';

    return rtrim($scheme . '://' . $host . $dir, '/');
}

/**
 * @param array<string,mixed> $config
 */
function renderConfigFile(array $config): string
{
    $export = static function (mixed $value): string {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }

        return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string) $value) . "'";
    };

    return <<<PHP
<?php

/**
 * HostFlow configuration - generated by the installer on {$config['generated_at']}.
 *
 * Keep this file out of version control: it contains database credentials and
 * the encryption key that protects CyberPanel and payment gateway secrets.
 */

return [
    'app' => [
        'url'         => {$export($config['app_url'])},
        'debug'       => false,
        'key'         => {$export($config['app_key'])},
        'trust_proxy' => false,
        'force_https' => {$export($config['force_https'])},
    ],

    'db' => [
        'host'    => {$export($config['db_host'])},
        'port'    => {$export((int) $config['db_port'])},
        'name'    => {$export($config['db_name'])},
        'user'    => {$export($config['db_user'])},
        'pass'    => {$export($config['db_pass'])},
        'charset' => 'utf8mb4',
    ],

    'session' => [
        'name'     => 'hostflow_session',
        'lifetime' => 7200,
    ],

    'cron' => [
        'http_key' => {$export($config['cron_key'])},
    ],
];

PHP;
}

// ---------------------------------------------------------------------------
// Request handling
// ---------------------------------------------------------------------------

$step = (int) ($_GET['step'] ?? 1);
if ($step < 1 || $step > 6) {
    $step = 1;
}

if ($alreadyInstalled) {
    $step = 0; // renders the "already installed" screen
}

if (!$alreadyInstalled && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['install_csrf'], (string) ($_POST['_token'] ?? ''))) {
        $errors[] = 'Your installer session expired. Please try again.';
    } else {
        $submitted = (int) ($_POST['step'] ?? 1);

        // -- Step 1: requirements --------------------------------------------
        if ($submitted === 1) {
            if (requirementsPassed()) {
                header('Location: ?step=2');
                exit;
            }
            $errors[] = 'Please resolve the failed requirements before continuing.';
        }

        // -- Step 2: database ------------------------------------------------
        if ($submitted === 2) {
            $dbHost = post('db_host', 'localhost');
            $dbPort = (int) (post('db_port', '3306') ?: '3306');
            $dbName = post('db_name');
            $dbUser = post('db_user');
            $dbPass = (string) ($_POST['db_pass'] ?? '');
            $create = isset($_POST['create_database']);

            if ($dbHost === '' || $dbName === '' || $dbUser === '') {
                $errors[] = 'Database host, name and username are required.';
            } elseif (preg_match('/^[A-Za-z0-9_]+$/', $dbName) !== 1) {
                $errors[] = 'The database name may only contain letters, numbers and underscores.';
            } else {
                try {
                    // Connect without a database first so we can create it.
                    $pdo = Database::makeConnection($dbHost, $dbPort, '', $dbUser, $dbPass);

                    $exists = (bool) $pdo->query(
                        'SELECT 1 FROM information_schema.schemata WHERE schema_name = ' . $pdo->quote($dbName)
                    )->fetchColumn();

                    if (!$exists) {
                        if (!$create) {
                            throw new RuntimeException(
                                'The database "' . $dbName . '" does not exist. Create it in your hosting control panel, '
                                . 'or tick "create the database" if this user has CREATE privileges.'
                            );
                        }
                        $pdo->exec(sprintf(
                            'CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                            str_replace('`', '', $dbName)
                        ));
                    }

                    $pdo = Database::makeConnection($dbHost, $dbPort, $dbName, $dbUser, $dbPass);

                    // Refuse to overwrite an existing installation's data.
                    $hasUsers = (bool) $pdo->query(
                        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'"
                    )->fetchColumn();
                    $userCount = 0;
                    if ($hasUsers) {
                        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
                    }
                    if ($userCount > 0 && !isset($_POST['confirm_existing'])) {
                        throw new RuntimeException(
                            'This database already contains ' . $userCount . ' user account(s). '
                            . 'Tick the confirmation box to reuse it (existing data is preserved) or choose an empty database.'
                        );
                    }

                    SqlRunner::runFile($pdo, BASE_PATH . '/database/schema.sql');
                    SqlRunner::runFile($pdo, BASE_PATH . '/database/seed.sql');
                    SqlRunner::runFile($pdo, BASE_PATH . '/database/email_templates.sql');

                    $state['db_host'] = $dbHost;
                    $state['db_port'] = $dbPort;
                    $state['db_name'] = $dbName;
                    $state['db_user'] = $dbUser;
                    $state['db_pass'] = $dbPass;
                    $state['schema_loaded'] = true;

                    header('Location: ?step=3');
                    exit;
                } catch (\Throwable $e) {
                    $errors[] = $e->getMessage();
                }
            }
        }

        // -- Step 3: administrator -------------------------------------------
        if ($submitted === 3) {
            $first = post('first_name');
            $last  = post('last_name');
            $email = post('email');
            $pass  = (string) ($_POST['password'] ?? '');
            $pass2 = (string) ($_POST['password_confirmation'] ?? '');

            if ($first === '' || $last === '') {
                $errors[] = 'First and last name are required.';
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'Enter a valid administrator email address.';
            }
            if (!\App\Core\Validator::isStrongPassword($pass)) {
                $errors[] = 'The password must be at least 10 characters and include upper case, lower case, a number and a symbol.';
            } elseif (!hash_equals($pass, $pass2)) {
                $errors[] = 'The password confirmation does not match.';
            }

            if ($errors === []) {
                $state['first_name'] = $first;
                $state['last_name']  = $last;
                $state['email']      = $email;
                $state['password']   = $pass;

                header('Location: ?step=4');
                exit;
            }
        }

        // -- Step 4: application ---------------------------------------------
        if ($submitted === 4) {
            $appUrl   = rtrim(post('app_url'), '/');
            $siteName = post('site_name', 'HostFlow');
            $currency = strtoupper(post('currency', 'INR'));

            if (filter_var($appUrl, FILTER_VALIDATE_URL) === false) {
                $errors[] = 'Enter the full application URL, including https://';
            }
            if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                $errors[] = 'Currency must be a 3 letter ISO code such as INR or USD.';
            }
            if ($siteName === '') {
                $errors[] = 'A site name is required.';
            }

            if ($errors === []) {
                $state['app_url']     = $appUrl;
                $state['site_name']   = $siteName;
                $state['currency']    = $currency;
                $state['force_https'] = str_starts_with($appUrl, 'https://');
                $state['company']     = post('company', $siteName);
                $state['support_email'] = post('support_email', $state['email'] ?? '');

                header('Location: ?step=5');
                exit;
            }
        }

        // -- Step 5: SMTP ------------------------------------------------------
        if ($submitted === 5) {
            $state['smtp_mailer']     = post('smtp_mailer', 'smtp') === 'mail' ? 'mail' : 'smtp';
            $state['smtp_host']       = post('smtp_host');
            $state['smtp_port']       = (int) (post('smtp_port', '587') ?: '587');
            $state['smtp_username']   = post('smtp_username');
            $state['smtp_password']   = (string) ($_POST['smtp_password'] ?? '');
            $state['smtp_encryption'] = in_array(post('smtp_encryption', 'tls'), ['tls', 'ssl', 'none'], true)
                ? post('smtp_encryption', 'tls')
                : 'tls';
            $state['from_email']      = post('from_email');
            $state['from_name']       = post('from_name', (string) ($state['site_name'] ?? 'HostFlow'));

            if ($state['smtp_mailer'] === 'smtp' && $state['smtp_host'] !== '' && $state['from_email'] === '') {
                $errors[] = 'Provide the "from" email address used for outgoing mail.';
            }
            if ($state['from_email'] !== '' && filter_var($state['from_email'], FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'The "from" email address is not valid.';
            }

            if ($errors === []) {
                header('Location: ?step=6');
                exit;
            }
        }

        // -- Step 6: finish ----------------------------------------------------
        if ($submitted === 6) {
            try {
                foreach (['db_host', 'db_name', 'db_user', 'email', 'password', 'app_url'] as $required) {
                    if (($state[$required] ?? '') === '') {
                        throw new RuntimeException('Installation state is incomplete. Please restart the installer.');
                    }
                }

                $appKey  = Encryption::generateKey();
                $cronKey = bin2hex(random_bytes(24));

                $config = [
                    'generated_at' => gmdate('Y-m-d H:i:s') . ' UTC',
                    'app_url'      => (string) $state['app_url'],
                    'app_key'      => $appKey,
                    'force_https'  => (bool) ($state['force_https'] ?? false),
                    'db_host'      => (string) $state['db_host'],
                    'db_port'      => (int) $state['db_port'],
                    'db_name'      => (string) $state['db_name'],
                    'db_user'      => (string) $state['db_user'],
                    'db_pass'      => (string) $state['db_pass'],
                    'cron_key'     => $cronKey,
                ];

                if (!is_dir(BASE_PATH . '/config')) {
                    @mkdir(BASE_PATH . '/config', 0755, true);
                }
                if (@file_put_contents(CONFIG_FILE, renderConfigFile($config)) === false) {
                    throw new RuntimeException('Could not write config/config.php. Make the config/ directory writable and retry.');
                }
                @chmod(CONFIG_FILE, 0640);

                // Boot the real application now that configuration exists.
                \App\Core\Config::load(CONFIG_FILE);
                $pdo = Database::makeConnection(
                    $config['db_host'],
                    $config['db_port'],
                    $config['db_name'],
                    $config['db_user'],
                    $config['db_pass']
                );
                Database::setInstance($pdo);

                // Super administrator -------------------------------------
                $roleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'super-admin' LIMIT 1")->fetchColumn();
                if ($roleId === 0) {
                    throw new RuntimeException('The super-admin role is missing. Re-run step 2 to load the schema.');
                }

                $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $stmt->execute([$state['email']]);
                $existingId = (int) ($stmt->fetchColumn() ?: 0);

                $hash = password_hash((string) $state['password'], PASSWORD_DEFAULT);
                if ($existingId > 0) {
                    $update = $pdo->prepare(
                        'UPDATE users SET role_id = ?, type = "admin", first_name = ?, last_name = ?, password = ?,
                         status = "active", email_verified_at = UTC_TIMESTAMP() WHERE id = ?'
                    );
                    $update->execute([$roleId, $state['first_name'], $state['last_name'], $hash, $existingId]);
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO users (role_id, type, first_name, last_name, email, password, status, email_verified_at)
                         VALUES (?, "admin", ?, ?, ?, ?, "active", UTC_TIMESTAMP())'
                    );
                    $insert->execute([$roleId, $state['first_name'], $state['last_name'], $state['email'], $hash]);
                }

                // Settings -------------------------------------------------
                \App\Services\SettingService::flush();
                \App\Services\SettingService::setMany([
                    'branding.site_name'     => (string) $state['site_name'],
                    'branding.company_name'  => (string) ($state['company'] ?? $state['site_name']),
                    'branding.support_email' => (string) ($state['support_email'] ?? $state['email']),
                    'billing.currency'       => (string) $state['currency'],
                    'smtp.mailer'            => (string) ($state['smtp_mailer'] ?? 'smtp'),
                    'smtp.host'              => (string) ($state['smtp_host'] ?? ''),
                    'smtp.port'              => (int) ($state['smtp_port'] ?? 587),
                    'smtp.username'          => (string) ($state['smtp_username'] ?? ''),
                    'smtp.encryption'        => (string) ($state['smtp_encryption'] ?? 'tls'),
                    'smtp.from_email'        => (string) ($state['from_email'] ?? ''),
                    'smtp.from_name'         => (string) ($state['from_name'] ?? $state['site_name']),
                    'maintenance.bypass_key' => bin2hex(random_bytes(12)),
                ]);
                if (($state['smtp_password'] ?? '') !== '') {
                    \App\Services\SettingService::set('smtp.password', (string) $state['smtp_password'], 'string', true);
                }

                \App\Services\AuditLogger::system(
                    'install',
                    'system',
                    'Application installed and super administrator created (' . $state['email'] . ')'
                );

                if (!is_dir(BASE_PATH . '/storage')) {
                    @mkdir(BASE_PATH . '/storage', 0755, true);
                }
                @file_put_contents(INSTALL_LOCK, gmdate('c') . " installed\n");
                @chmod(INSTALL_LOCK, 0640);

                $_SESSION['install_result'] = [
                    'email'    => (string) $state['email'],
                    'app_url'  => (string) $state['app_url'],
                    'cron_key' => $cronKey,
                ];
                $state = [];

                header('Location: ?step=6&done=1');
                exit;
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
    }
}

$done   = isset($_GET['done']) && isset($_SESSION['install_result']);
$result = $_SESSION['install_result'] ?? [];
$token  = (string) $_SESSION['install_csrf'];

require __DIR__ . '/view.php';
