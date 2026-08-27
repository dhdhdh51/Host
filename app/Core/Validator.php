<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\ValidationException;

/**
 * Rule based validator.
 *
 * Usage:
 *   $data = Validator::make($request->all(), [
 *       'email'    => 'required|email|max:190',
 *       'password' => 'required|min:8',
 *   ])->validated();
 *
 * Supported rules: required, optional, email, url, domain, ip, numeric, integer,
 * decimal, min, max, between, in, matches (field equality), regex, boolean,
 * date, alpha_dash, slug, password (strength), unique:table,column[,ignoreId],
 * exists:table,column, array, phone, currency_amount.
 */
final class Validator
{
    /** @var array<string,mixed> */
    private array $data;

    /** @var array<string,string> */
    private array $rules;

    /** @var array<string,string> */
    private array $labels;

    /** @var array<string,string> */
    private array $errors = [];

    /** @var array<string,mixed> */
    private array $valid = [];

    /**
     * @param array<string,mixed>  $data
     * @param array<string,string> $rules
     * @param array<string,string> $labels
     */
    private function __construct(array $data, array $rules, array $labels)
    {
        $this->data   = $data;
        $this->rules  = $rules;
        $this->labels = $labels;
    }

    /**
     * @param array<string,mixed>  $data
     * @param array<string,string> $rules
     * @param array<string,string> $labels
     */
    public static function make(array $data, array $rules, array $labels = []): self
    {
        return new self($data, $rules, $labels);
    }

    public function passes(): bool
    {
        $this->run();

        return $this->errors === [];
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        $this->run();

        return $this->errors;
    }

    /**
     * @return array<string,mixed>
     * @throws ValidationException
     */
    public function validated(): array
    {
        $this->run();
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }

        return $this->valid;
    }

    private bool $ran = false;

    private function run(): void
    {
        if ($this->ran) {
            return;
        }
        $this->ran = true;

        foreach ($this->rules as $field => $ruleString) {
            $rules    = explode('|', $ruleString);
            $value    = $this->data[$field] ?? null;
            $isString = is_string($value);
            if ($isString) {
                $value = trim($value);
            }

            $required = in_array('required', $rules, true);
            $empty    = $value === null || $value === '' || (is_array($value) && $value === []);

            if ($empty) {
                if ($required) {
                    $this->fail($field, 'is required.');
                } else {
                    // Preserve nulls/empties for optional fields so callers can store them.
                    $this->valid[$field] = $value === null ? null : $value;
                }
                continue;
            }

            $fieldFailed = false;
            foreach ($rules as $rule) {
                if ($rule === 'required' || $rule === 'optional' || $rule === '') {
                    continue;
                }
                [$name, $args] = $this->parseRule($rule);
                if (!$this->applyRule($field, $name, $args, $value)) {
                    $fieldFailed = true;
                    break;
                }
            }

            if (!$fieldFailed) {
                $this->valid[$field] = $value;
            }
        }
    }

    /** @return array{0:string,1:list<string>} */
    private function parseRule(string $rule): array
    {
        if (!str_contains($rule, ':')) {
            return [$rule, []];
        }
        [$name, $argString] = explode(':', $rule, 2);

        return [$name, explode(',', $argString)];
    }

    /**
     * @param list<string> $args
     */
    private function applyRule(string $field, string $rule, array $args, mixed $value): bool
    {
        switch ($rule) {
            case 'email':
                if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    return $this->fail($field, 'must be a valid email address.');
                }

                return true;

            case 'url':
                if (!is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
                    return $this->fail($field, 'must be a valid URL.');
                }

                return true;

            case 'domain':
                if (!is_string($value) || !self::isDomain($value)) {
                    return $this->fail($field, 'must be a valid domain name (example.com).');
                }

                return true;

            case 'hostname':
                if (!is_string($value) || (!self::isDomain($value) && filter_var($value, FILTER_VALIDATE_IP) === false)) {
                    return $this->fail($field, 'must be a valid hostname or IP address.');
                }

                return true;

            case 'ip':
                if (!is_string($value) || filter_var($value, FILTER_VALIDATE_IP) === false) {
                    return $this->fail($field, 'must be a valid IP address.');
                }

                return true;

            case 'numeric':
                if (!is_numeric($value)) {
                    return $this->fail($field, 'must be a number.');
                }

                return true;

            case 'integer':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    return $this->fail($field, 'must be a whole number.');
                }

                return true;

            case 'decimal':
                if (!is_numeric($value) || (float) $value < 0) {
                    return $this->fail($field, 'must be a valid amount.');
                }

                return true;

            case 'min':
                $min = (float) ($args[0] ?? 0);
                if (is_numeric($value) && !is_string($value)) {
                    if ((float) $value < $min) {
                        return $this->fail($field, 'must be at least ' . $args[0] . '.');
                    }
                } elseif (mb_strlen((string) $value) < (int) $min) {
                    return $this->fail($field, 'must be at least ' . (int) $min . ' characters.');
                }

                return true;

            case 'max':
                $max = (float) ($args[0] ?? 0);
                if (is_numeric($value) && !is_string($value)) {
                    if ((float) $value > $max) {
                        return $this->fail($field, 'must not be greater than ' . $args[0] . '.');
                    }
                } elseif (mb_strlen((string) $value) > (int) $max) {
                    return $this->fail($field, 'must not exceed ' . (int) $max . ' characters.');
                }

                return true;

            case 'between':
                $len = is_numeric($value) ? (float) $value : mb_strlen((string) $value);
                if ($len < (float) ($args[0] ?? 0) || $len > (float) ($args[1] ?? 0)) {
                    return $this->fail($field, 'must be between ' . ($args[0] ?? '') . ' and ' . ($args[1] ?? '') . '.');
                }

                return true;

            case 'in':
                if (!in_array((string) $value, $args, true)) {
                    return $this->fail($field, 'contains an unsupported value.');
                }

                return true;

            case 'matches':
                $other = $this->data[$args[0] ?? ''] ?? null;
                if (!is_string($value) || !is_string($other) || !hash_equals($other, $value)) {
                    return $this->fail($field, 'does not match.');
                }

                return true;

            case 'regex':
                $pattern = $args[0] ?? '';
                if ($pattern === '' || preg_match($pattern, (string) $value) !== 1) {
                    return $this->fail($field, 'has an invalid format.');
                }

                return true;

            case 'boolean':
                if (!in_array($value, [0, 1, '0', '1', true, false, 'on', 'off', 'true', 'false'], true)) {
                    return $this->fail($field, 'must be true or false.');
                }

                return true;

            case 'date':
                if (!is_string($value) || strtotime($value) === false) {
                    return $this->fail($field, 'must be a valid date.');
                }

                return true;

            case 'alpha_dash':
                if (preg_match('/^[A-Za-z0-9_-]+$/', (string) $value) !== 1) {
                    return $this->fail($field, 'may only contain letters, numbers, dashes and underscores.');
                }

                return true;

            case 'slug':
                if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $value) !== 1) {
                    return $this->fail($field, 'must be a lowercase slug (example-value).');
                }

                return true;

            case 'username':
                if (preg_match('/^[a-z][a-z0-9_]{2,31}$/', (string) $value) !== 1) {
                    return $this->fail($field, 'must be 3-32 characters, start with a letter, and use only lowercase letters, numbers and underscores.');
                }

                return true;

            case 'phone':
                if (preg_match('/^[0-9+()\s-]{6,20}$/', (string) $value) !== 1) {
                    return $this->fail($field, 'must be a valid phone number.');
                }

                return true;

            case 'password':
                if (!self::isStrongPassword((string) $value)) {
                    return $this->fail(
                        $field,
                        'must be at least 10 characters and include an uppercase letter, a lowercase letter, a number and a symbol.'
                    );
                }

                return true;

            case 'array':
                if (!is_array($value)) {
                    return $this->fail($field, 'must be a list.');
                }

                return true;

            case 'unique':
                $table  = $args[0] ?? '';
                $column = $args[1] ?? $field;
                $ignore = isset($args[2]) ? (int) $args[2] : 0;
                if ($table === '' || !preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_]+$/', $column)) {
                    return $this->fail($field, 'could not be validated.');
                }
                $sql    = sprintf('SELECT COUNT(*) FROM `%s` WHERE `%s` = ?', $table, $column);
                $params = [$value];
                if ($ignore > 0) {
                    $sql     .= ' AND id <> ?';
                    $params[] = $ignore;
                }
                if ((int) Database::instance()->scalar($sql, $params) > 0) {
                    return $this->fail($field, 'is already in use.');
                }

                return true;

            case 'exists':
                $table  = $args[0] ?? '';
                $column = $args[1] ?? 'id';
                if ($table === '' || !preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_]+$/', $column)) {
                    return $this->fail($field, 'could not be validated.');
                }
                $sql = sprintf('SELECT COUNT(*) FROM `%s` WHERE `%s` = ?', $table, $column);
                if ((int) Database::instance()->scalar($sql, [$value]) === 0) {
                    return $this->fail($field, 'refers to a record that does not exist.');
                }

                return true;

            default:
                return true;
        }
    }

    private function fail(string $field, string $message): bool
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $this->label($field) . ' ' . $message;
        }

        return false;
    }

    private function label(string $field): string
    {
        return $this->labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    public static function isDomain(string $domain): bool
    {
        $domain = strtolower(trim($domain));
        if ($domain === '' || strlen($domain) > 253 || str_contains($domain, ' ')) {
            return false;
        }
        // No scheme, no path, no userinfo: bare registrable domain or subdomain.
        if (preg_match('#^(https?://|/)#', $domain) === 1) {
            return false;
        }

        return preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/', $domain) === 1;
    }

    public static function isStrongPassword(string $password): bool
    {
        return strlen($password) >= 10
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/[a-z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1
            && preg_match('/[^A-Za-z0-9]/', $password) === 1;
    }
}
