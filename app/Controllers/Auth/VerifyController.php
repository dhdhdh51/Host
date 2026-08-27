<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\AuthService;

final class VerifyController extends Controller
{
    public function verify(): Response
    {
        $token  = (string) $this->request->query('token', '');
        $result = (new AuthService())->verifyEmail($token);

        $target = Auth::check() ? '/client' : '/login';

        if (!$result['success']) {
            return $this->error($result['message'], $target);
        }

        return $this->success($result['message'], $target);
    }
}
