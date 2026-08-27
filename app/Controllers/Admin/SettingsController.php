<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\AuditLogger;
use App\Services\MailService;
use App\Services\SettingService;
use Modules\CyberPanel\Endpoints;
use Modules\Payments\GatewayManager;

/**
 * Settings screens.
 *
 * Values are written through SettingService, which encrypts anything flagged
 * is_encrypted and skips masked placeholders, so a secret is never overwritten
 * with "********" by an operator who did not retype it.
 */
final class SettingsController extends Controller
{
    /** @var array<string,array{label:string,description:string}> */
    private const GROUPS = [
        'general'       => ['label' => 'General', 'description' => 'Registration, pagination and client area basics.'],
        'branding'      => ['label' => 'Branding', 'description' => 'Names, logo, meta tags and invoice identity.'],
        'billing'       => ['label' => 'Billing', 'description' => 'Currency, invoice numbering and due dates.'],
        'tax'           => ['label' => 'Tax', 'description' => 'Whether tax is calculated and the default jurisdiction.'],
        'automation'    => ['label' => 'Automation', 'description' => 'Renewal, reminder, suspension and termination timings.'],
        'provisioning'  => ['label' => 'Provisioning', 'description' => 'Queue behaviour, retries and post-setup extras.'],
        'cyberpanel'    => ['label' => 'CyberPanel', 'description' => 'API timeouts, defaults and endpoint overrides.'],
        'payment'       => ['label' => 'Payment gateways', 'description' => 'Gateway credentials and the default method.'],
        'smtp'          => ['label' => 'SMTP', 'description' => 'Outgoing mail transport.'],
        'email'         => ['label' => 'Email', 'description' => 'Queueing and administrator notifications.'],
        'security'      => ['label' => 'Security', 'description' => 'Verification, lockouts and upload restrictions.'],
        'support'       => ['label' => 'Support', 'description' => 'Ticket attachments and auto-closing.'],
        'notifications' => ['label' => 'Notifications', 'description' => 'Which dashboard notifications are raised.'],
        'maintenance'   => ['label' => 'Maintenance', 'description' => 'Maintenance mode and its bypass key.'],
        'pages'         => ['label' => 'Legal pages', 'description' => 'Terms, privacy, refund policy and about content.'],
    ];

    public function index(): Response
    {
        return Response::redirect('/admin/settings/general');
    }

    public function group(): Response
    {
        $group = (string) $this->request->routeParam('group', 'general');
        if (!isset(self::GROUPS[$group])) {
            $this->notFound('That settings group does not exist.');
        }

        $gateways = new GatewayManager();

        return $this->view('admin/settings/group', [
            'layout'        => 'admin',
            'metaTitle'     => self::GROUPS[$group]['label'] . ' settings',
            'groups'        => self::GROUPS,
            'group'         => $group,
            'groupLabel'    => self::GROUPS[$group]['label'],
            'groupHelp'     => self::GROUPS[$group]['description'],
            'settings'      => SettingService::describeGroup($group),
            'gateways'      => $gateways->all(),
            'available'     => array_keys($gateways->available()),
            'cpActions'     => Endpoints::actionNames(),
            'cpDefaults'    => Endpoints::defaults(),
            'webhookBase'   => url('/webhook'),
            'isSuperAdmin'  => Auth::isSuperAdmin(),
        ]);
    }

    public function save(): Response
    {
        $group = (string) $this->request->routeParam('group', '');
        if (!isset(self::GROUPS[$group])) {
            $this->notFound('That settings group does not exist.');
        }

        // Gateway credentials and legal page HTML are super-admin territory.
        if (in_array($group, ['payment', 'pages', 'maintenance'], true) && !Auth::isSuperAdmin()) {
            return $this->error('Only a super administrator can change these settings.', '/admin/settings/' . $group);
        }

        $known    = SettingService::describeGroup($group);
        $updates  = [];
        $booleans = [];

        foreach ($known as $row) {
            $key  = (string) $row['setting_key'];
            $type = (string) $row['value_type'];
            $name = $this->fieldName($key);

            if ($type === 'boolean') {
                // Unchecked checkboxes are absent from the POST body.
                $booleans[$key] = $this->request->bool($name);
                continue;
            }

            if (!array_key_exists($name, $this->request->all())) {
                continue;
            }

            $value = $this->request->string($name);

            $error = $this->validateValue($key, $type, $value);
            if ($error !== null) {
                return $this->error($error, '/admin/settings/' . $group);
            }

            $updates[$key] = $value;
        }

        SettingService::setMany(array_merge($updates, $booleans));
        SettingService::flush();

        AuditLogger::log(
            'settings.updated',
            'configuration',
            sprintf('%s settings updated (%d value(s))', self::GROUPS[$group]['label'], count($updates) + count($booleans)),
            'settings',
            null
        );

        return $this->success(self::GROUPS[$group]['label'] . ' settings saved.', '/admin/settings/' . $group);
    }

    public function sendTestEmail(): Response
    {
        $data = $this->validate(['test_email' => 'required|email|max:190'], ['test_email' => 'Test recipient']);

        $result = (new MailService())->sendTest((string) $data['test_email']);

        AuditLogger::log(
            'settings.email_test',
            'configuration',
            'SMTP test to ' . (string) $data['test_email'] . ': ' . ($result['success'] ? 'delivered' : 'failed'),
            'settings',
            null
        );

        return $result['success']
            ? $this->success($result['message'], '/admin/settings/smtp')
            : $this->error($result['message'], '/admin/settings/smtp');
    }

    /**
     * Setting keys contain dots, which PHP turns into underscores in field names.
     */
    private function fieldName(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    /**
     * Per-key validation for values that would break the application if wrong.
     */
    private function validateValue(string $key, string $type, string $value): ?string
    {
        if ($type === 'integer' && $value !== '' && filter_var($value, FILTER_VALIDATE_INT) === false) {
            return 'The value for ' . $key . ' must be a whole number.';
        }
        if ($type === 'decimal' && $value !== '' && !is_numeric($value)) {
            return 'The value for ' . $key . ' must be a number.';
        }
        if ($type === 'json' && $value !== '' && json_decode($value, true) === null) {
            return 'The value for ' . $key . ' must be valid JSON.';
        }

        return match ($key) {
            'billing.currency' => preg_match('/^[A-Za-z]{3}$/', $value) === 1
                ? null
                : 'Currency must be a three letter ISO code such as INR or USD.',
            'smtp.from_email', 'branding.support_email', 'email.admin_notify_to' => ($value === ''
                || filter_var($value, FILTER_VALIDATE_EMAIL) !== false)
                    ? null
                    : 'Enter a valid email address for ' . $key . '.',
            'automation.reminder_days' => preg_match('/^\s*\d+(\s*,\s*\d+)*\s*$/', $value) === 1 || $value === ''
                ? null
                : 'Reminder days must be a comma separated list of numbers, for example 7,3,1.',
            'payment.default_gateway' => in_array($value, GatewayManager::keys(), true)
                ? null
                : 'Choose a registered payment gateway.',
            'cyberpanel.rest_path', 'cyberpanel.cloud_path' => $value !== '' && str_starts_with($value, '/')
                ? null
                : 'API paths must start with a forward slash.',
            default => null,
        };
    }
}
