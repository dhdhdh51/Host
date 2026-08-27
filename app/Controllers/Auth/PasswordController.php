<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Controller;
use App\Core\Response;
use App\Services\AuthService;

final class PasswordController extends Controller
{
    public function showRequest(): Response
    {
        return $this->view('auth/forgot-password', [
            'layout'    => 'auth',
            'metaTitle' => 'Reset your password',
        ]);
    }

    public function sendLink(): Response
    {
        $data = $this->validate(['email' => 'required|email|max:190']);

        $result = (new AuthService())->requestPasswordReset((string) $data['email']);

        return $this->success($result['message'], '/login');
    }

    public function showReset(): Response
    {
        $token = (string) $this->request->query('token', '');
        $check = (new AuthService())->checkResetToken($token);

        return $this->view('auth/reset-password', [
            'layout'    => 'auth',
            'metaTitle' => 'Choose a new password',
            'token'     => $token,
            'valid'     => $check['valid'],
            'reason'    => $check['message'],
        ]);
    }

    public function reset(): Response
    {
        $data = $this->validate([
            'token'                 => 'required|max:64',
            'password'              => 'required|password',
            'password_confirmation' => 'required|matches:password',
        ], ['password_confirmation' => 'Password confirmation']);

        $result = (new AuthService())->resetPassword((string) $data['token'], (string) $data['password']);

        if (!$result['success']) {
            return $this->error($result['message'], '/forgot-password');
        }

        return $this->success($result['message'], '/login');
    }
}
