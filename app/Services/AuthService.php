<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Repositories\UserRepository;

/**
 * Registration, login, email verification and password reset.
 *
 * Security posture:
 *  * passwords only ever stored via password_hash()
 *  * login answers are deliberately uniform so accounts cannot be enumerated
 *  * per-email and per-IP rate limiting plus a per-account lockout counter
 *  * reset/verification tokens are random, single use, expiring, and stored as
 *    SHA-256 hashes so a database leak does not hand out working links
 */
final class AuthService
{
    private Database $db;

    private UserRepository $users;

    private MailService $mailer;

    public function __construct(?Database $db = null, ?UserRepository $users = null, ?MailService $mailer = null)
    {
        $this->db     = $db ?? Database::instance();
        $this->users  = $users ?? new UserRepository();
        $this->mailer = $mailer ?? new MailService();
    }

    // =======================================================================
    // Registration
    // =======================================================================

    /**
     * @param array<string,mixed> $input validated fields
     * @return array{success:bool,message:string,user_id:int}
     */
    public function register(array $input): array
    {
        $email = strtolower(trim((string) $input['email']));

        if (!(bool) SettingService::get('general.registration_enabled', true)) {
            return ['success' => false, 'message' => 'New registrations are currently closed. Please contact us.', 'user_id' => 0];
        }

        $ipKey = 'register:ip:' . Request::clientIp();
        if (!RateLimiter::attempt($ipKey, 5, 3600)) {
            return [
                'success' => false,
                'message' => 'Too many accounts have been created from this connection. Please try again later.',
                'user_id' => 0,
            ];
        }

        if ($this->users->emailExists($email)) {
            // Do not confirm that the address exists: tell the owner instead.
            Logger::info('Registration attempted with existing email', ['email' => $email]);
            $this->notifyDuplicateRegistration($email);

            return [
                'success' => true,
                'message' => 'Check your inbox to continue setting up your account.',
                'user_id' => 0,
            ];
        }

        $requireVerification = (bool) SettingService::get('security.require_email_verification', true);

        $userId = $this->db->transaction(function () use ($input, $email, $requireVerification): int {
            $userId = $this->db->insert('users', [
                'role_id'    => null,
                'type'       => 'customer',
                'first_name' => substr((string) $input['first_name'], 0, 60),
                'last_name'  => substr((string) $input['last_name'], 0, 60),
                'email'      => $email,
                'phone'      => isset($input['phone']) ? substr((string) $input['phone'], 0, 30) : null,
                'company'    => isset($input['company']) && $input['company'] !== '' ? substr((string) $input['company'], 0, 150) : null,
                'password'   => Auth::hashPassword((string) $input['password']),
                'status'     => $requireVerification ? 'pending' : 'active',
                'email_verified_at' => $requireVerification ? null : gmdate('Y-m-d H:i:s'),
            ]);

            $this->users->upsertProfile($userId, [
                'address1' => isset($input['address1']) ? substr((string) $input['address1'], 0, 190) : null,
                'address2' => isset($input['address2']) ? substr((string) $input['address2'], 0, 190) : null,
                'city'     => isset($input['city']) ? substr((string) $input['city'], 0, 90) : null,
                'state'    => isset($input['state']) ? substr((string) $input['state'], 0, 90) : null,
                'country'  => isset($input['country']) ? strtoupper(substr((string) $input['country'], 0, 2)) : null,
                'postcode' => isset($input['postcode']) ? substr((string) $input['postcode'], 0, 20) : null,
                'currency' => (string) SettingService::get('billing.currency', 'INR'),
            ]);

            return $userId;
        });

        AuditLogger::log(
            'customer.registered',
            'auth',
            'New customer registered: ' . $email,
            'user',
            $userId,
            $userId
        );

        $this->mailer->sendToCustomer('welcome', $userId, [], 4);

        if ($requireVerification) {
            $this->sendVerificationEmail($userId);
        }

        return [
            'success' => true,
            'message' => $requireVerification
                ? 'Your account has been created. Check your inbox for the verification link.'
                : 'Your account is ready. Welcome aboard.',
            'user_id' => $userId,
        ];
    }

    // =======================================================================
    // Login
    // =======================================================================

    /**
     * @return array{success:bool,message:string,user:array<string,mixed>|null}
     */
    public function attemptLogin(string $email, string $password): array
    {
        $email      = strtolower(trim($email));
        $ip         = Request::clientIp();
        $maxAttempts = max(3, (int) SettingService::get('security.max_login_attempts', 5));
        $lockMinutes = max(1, (int) SettingService::get('security.lockout_minutes', 15));

        // A uniform failure message for every rejection path.
        $generic = 'Those credentials do not match our records.';

        $emailKey = 'login:email:' . $email;
        $ipKey    = 'login:ip:' . $ip;

        if (RateLimiter::tooManyAttempts($emailKey, $maxAttempts, $lockMinutes * 60)
            || RateLimiter::tooManyAttempts($ipKey, $maxAttempts * 4, $lockMinutes * 60)) {
            $wait = max(RateLimiter::availableIn($emailKey), RateLimiter::availableIn($ipKey));
            $this->recordAttempt($email, $ip, false);

            return [
                'success' => false,
                'message' => sprintf(
                    'Too many sign-in attempts. Please wait %d minute(s) and try again.',
                    max(1, (int) ceil($wait / 60))
                ),
                'user'    => null,
            ];
        }

        RateLimiter::attempt($emailKey, $maxAttempts, $lockMinutes * 60);
        RateLimiter::attempt($ipKey, $maxAttempts * 4, $lockMinutes * 60);

        $user = $this->users->findByEmail($email);
        if ($user === null) {
            // Constant-ish work whether or not the account exists.
            password_verify($password, '$2y$12$usesomesillystringfooooooooooooooooooooooooooooooooooooooo');
            $this->recordAttempt($email, $ip, false);

            return ['success' => false, 'message' => $generic, 'user' => null];
        }

        if ($this->users->isLocked($user)) {
            $this->recordAttempt($email, $ip, false);

            return [
                'success' => false,
                'message' => 'This account is temporarily locked after repeated failed sign-ins. Try again shortly or reset your password.',
                'user'    => null,
            ];
        }

        if (!Auth::verifyPassword($password, (string) $user['password'])) {
            $this->users->incrementFailedLogins((int) $user['id'], $maxAttempts, $lockMinutes);
            $this->recordAttempt($email, $ip, false);
            Logger::info('Failed login', ['email' => $email, 'ip' => $ip]);

            return ['success' => false, 'message' => $generic, 'user' => null];
        }

        if (in_array((string) $user['status'], ['suspended', 'closed', 'inactive'], true)) {
            $this->recordAttempt($email, $ip, false);

            return [
                'success' => false,
                'message' => 'This account is not active. Please contact support for help.',
                'user'    => null,
            ];
        }

        // Success.
        Auth::rehashIfNeeded((int) $user['id'], $password, (string) $user['password']);
        $this->users->recordLogin((int) $user['id'], $ip);
        RateLimiter::clear($emailKey);
        $this->recordAttempt($email, $ip, true);

        Auth::login((int) $user['id']);

        AuditLogger::log('auth.login', 'auth', 'Signed in from ' . $ip, 'user', (int) $user['id'], (int) $user['id']);

        return ['success' => true, 'message' => 'Welcome back.', 'user' => $user];
    }

    public function logout(): void
    {
        $userId = Auth::id();
        if ($userId !== null && $userId > 0) {
            AuditLogger::log('auth.logout', 'auth', 'Signed out', 'user', $userId, $userId);
        }
        Auth::logout();
    }

    // =======================================================================
    // Email verification
    // =======================================================================

    public function sendVerificationEmail(int $userId): bool
    {
        $user = $this->users->find($userId);
        if ($user === null || !empty($user['email_verified_at'])) {
            return false;
        }

        $hours = max(1, (int) SettingService::get('security.verify_token_hours', 48));
        $token = bin2hex(random_bytes(32));

        // Invalidate any earlier link.
        $this->db->delete('email_verifications', 'user_id = ? AND verified_at IS NULL', [$userId]);
        $this->db->insert('email_verifications', [
            'user_id'    => $userId,
            'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + ($hours * 3600)),
        ]);

        return $this->mailer->sendToCustomer('email_verification', $userId, [
            'action_url' => url('/verify-email?token=' . $token),
            'expires_in' => $hours . ' hours',
        ], 2);
    }

    /**
     * @return array{success:bool,message:string,user_id:int}
     */
    public function verifyEmail(string $token): array
    {
        $token = trim($token);
        if ($token === '' || strlen($token) !== 64) {
            return ['success' => false, 'message' => 'That verification link is not valid.', 'user_id' => 0];
        }

        $row = $this->db->selectOne(
            'SELECT * FROM email_verifications WHERE token_hash = ? LIMIT 1',
            [hash('sha256', $token)]
        );

        if ($row === null) {
            return ['success' => false, 'message' => 'That verification link is not valid or has already been used.', 'user_id' => 0];
        }
        if (!empty($row['verified_at'])) {
            return ['success' => true, 'message' => 'Your email address was already verified. You can sign in.', 'user_id' => (int) $row['user_id']];
        }
        if (strtotime((string) $row['expires_at']) < time()) {
            return ['success' => false, 'message' => 'That verification link has expired. Request a new one after signing in.', 'user_id' => 0];
        }

        $userId = (int) $row['user_id'];

        $this->db->transaction(function () use ($row, $userId): void {
            $this->db->update(
                'email_verifications',
                ['verified_at' => gmdate('Y-m-d H:i:s')],
                'id = :vid',
                ['vid' => (int) $row['id']]
            );
            $this->users->markEmailVerified($userId);
        });

        Auth::refresh();
        AuditLogger::log('auth.email_verified', 'auth', 'Email address verified', 'user', $userId, $userId);

        return ['success' => true, 'message' => 'Thanks - your email address is verified.', 'user_id' => $userId];
    }

    // =======================================================================
    // Password reset
    // =======================================================================

    /**
     * Always reports success so the form cannot be used to discover which
     * addresses have accounts.
     *
     * @return array{success:bool,message:string}
     */
    public function requestPasswordReset(string $email): array
    {
        $email  = strtolower(trim($email));
        $ip     = Request::clientIp();
        $notice = 'If that address has an account, a reset link is on its way.';

        if (!RateLimiter::attempt('reset:ip:' . $ip, 6, 3600) || !RateLimiter::attempt('reset:email:' . $email, 4, 3600)) {
            return ['success' => true, 'message' => $notice];
        }

        $user = $this->users->findByEmail($email);
        if ($user === null) {
            Logger::info('Password reset requested for unknown address', ['email' => $email, 'ip' => $ip]);

            return ['success' => true, 'message' => $notice];
        }

        $minutes = max(5, (int) SettingService::get('security.reset_token_minutes', 60));
        $token   = bin2hex(random_bytes(32));

        $this->db->query(
            'UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL',
            [(int) $user['id']]
        );
        $this->db->insert('password_resets', [
            'user_id'    => (int) $user['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + ($minutes * 60)),
            'ip_address' => $ip,
        ]);

        $this->mailer->sendToCustomer('password_reset', (int) $user['id'], [
            'action_url' => url('/reset-password?token=' . $token),
            'expires_in' => $minutes . ' minutes',
            'ip_address' => $ip,
        ], 1);

        AuditLogger::log(
            'auth.reset_requested',
            'auth',
            'Password reset requested from ' . $ip,
            'user',
            (int) $user['id'],
            (int) $user['id']
        );

        return ['success' => true, 'message' => $notice];
    }

    /**
     * @return array{valid:bool,message:string,user_id:int}
     */
    public function checkResetToken(string $token): array
    {
        $token = trim($token);
        if ($token === '' || strlen($token) !== 64) {
            return ['valid' => false, 'message' => 'That reset link is not valid.', 'user_id' => 0];
        }

        $row = $this->db->selectOne(
            'SELECT * FROM password_resets WHERE token_hash = ? LIMIT 1',
            [hash('sha256', $token)]
        );

        if ($row === null || !empty($row['used_at'])) {
            return ['valid' => false, 'message' => 'That reset link has already been used. Request a new one.', 'user_id' => 0];
        }
        if (strtotime((string) $row['expires_at']) < time()) {
            return ['valid' => false, 'message' => 'That reset link has expired. Request a new one.', 'user_id' => 0];
        }

        return ['valid' => true, 'message' => '', 'user_id' => (int) $row['user_id']];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function resetPassword(string $token, string $newPassword): array
    {
        $check = $this->checkResetToken($token);
        if (!$check['valid']) {
            return ['success' => false, 'message' => $check['message']];
        }

        $userId = $check['user_id'];
        $hash   = hash('sha256', trim($token));

        $this->db->transaction(function () use ($userId, $newPassword, $hash): void {
            $this->users->updatePassword($userId, Auth::hashPassword($newPassword));
            $this->db->update(
                'password_resets',
                ['used_at' => gmdate('Y-m-d H:i:s')],
                'token_hash = :th',
                ['th' => $hash]
            );
            // Any other outstanding link for this account is void.
            $this->db->query(
                'UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL',
                [$userId]
            );
        });

        AuditLogger::log('auth.password_reset', 'auth', 'Password reset completed', 'user', $userId, $userId);

        return ['success' => true, 'message' => 'Your password has been updated. You can sign in now.'];
    }

    /**
     * Password change from inside the account (requires the current password).
     *
     * @return array{success:bool,message:string}
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): array
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            return ['success' => false, 'message' => 'Account not found.'];
        }
        if (!Auth::verifyPassword($currentPassword, (string) $user['password'])) {
            return ['success' => false, 'message' => 'Your current password is not correct.'];
        }
        if ($currentPassword === $newPassword) {
            return ['success' => false, 'message' => 'Choose a password you have not used here before.'];
        }

        $this->users->updatePassword($userId, Auth::hashPassword($newPassword));

        // Force a fresh session id after a credential change.
        \App\Core\Session::regenerate();

        AuditLogger::log('auth.password_changed', 'auth', 'Password changed', 'user', $userId, $userId);

        return ['success' => true, 'message' => 'Your password has been updated.'];
    }

    // =======================================================================

    private function recordAttempt(string $email, string $ip, bool $successful): void
    {
        try {
            $this->db->insert('login_attempts', [
                'email'      => substr($email, 0, 190),
                'ip_address' => $ip,
                'successful' => $successful ? 1 : 0,
                'user_agent' => Request::userAgent(),
            ]);
        } catch (\Throwable $e) {
            Logger::warning('Login attempt log failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Lets the real account owner know someone tried to register with their
     * address, without revealing anything to the person who submitted the form.
     */
    private function notifyDuplicateRegistration(string $email): void
    {
        $user = $this->users->findByEmail($email);
        if ($user === null) {
            return;
        }

        $this->mailer->sendTemplate('welcome', $email, trim(((string) $user['first_name']) . ' ' . ((string) $user['last_name'])), [
            'customer_name' => trim(((string) $user['first_name']) . ' ' . ((string) $user['last_name'])),
            'first_name'    => (string) $user['first_name'],
        ], (int) $user['id'], 6);
    }
}
