<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\HttpException;
use App\Services\SettingService;

/**
 * Base controller: view rendering with shared layout data, redirect helpers,
 * authorisation guards and validation plumbing.
 */
abstract class Controller
{
    protected Request $request;

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    /**
     * @param array<string,mixed> $data
     */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        return Response::html(View::render($template, $this->withGlobals($data)), $status);
    }

    /**
     * @param  array<string,mixed> $data
     * @return array<string,mixed>
     */
    protected function withGlobals(array $data): array
    {
        $globals = [
            'authUser'    => Auth::user(),
            'authName'    => Auth::fullName(),
            'flash'       => Session::pullFlash(),
            'brandName'   => SettingService::get('branding.site_name', 'HostFlow'),
            'brandLogo'   => SettingService::get('branding.logo', ''),
            'currentPath' => $this->request->path(),
            'metaTitle'   => $data['metaTitle'] ?? null,
        ];

        $merged = array_merge($globals, $data);

        // Validation state is consumed once.
        Session::clearValidation();

        return $merged;
    }

    /**
     * @param array<string,mixed>|list<mixed> $data
     */
    protected function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function redirect(string $to): Response
    {
        return Response::redirect($to);
    }

    protected function back(string $fallback = '/'): Response
    {
        return Response::back($fallback);
    }

    protected function success(string $message, string $to): Response
    {
        Session::flash('success', $message);

        return Response::redirect($to);
    }

    protected function error(string $message, ?string $to = null): Response
    {
        Session::flash('error', $message);

        return $to === null ? Response::back() : Response::redirect($to);
    }

    /**
     * @param array<string,string> $rules
     * @param array<string,string> $labels
     * @return array<string,mixed>
     */
    protected function validate(array $rules, array $labels = []): array
    {
        return Validator::make($this->request->all(), $rules, $labels)->validated();
    }

    protected function authorize(string $permission): void
    {
        if (!Auth::can($permission)) {
            Logger::warning('Authorization denied', [
                'permission' => $permission,
                'user_id'    => Auth::id(),
                'path'       => $this->request->path(),
            ]);
            throw new HttpException(403);
        }
    }

    protected function requireCustomer(): int
    {
        $user = Auth::user();
        if ($user === null || (string) $user['type'] !== 'customer') {
            throw new HttpException(403);
        }

        return (int) $user['id'];
    }

    /**
     * Guards ownership: a customer may only ever reach their own records.
     */
    protected function assertOwnership(int $ownerId): void
    {
        if ($ownerId !== Auth::id()) {
            Logger::warning('Ownership violation blocked', [
                'user_id'  => Auth::id(),
                'owner_id' => $ownerId,
                'path'     => $this->request->path(),
            ]);
            throw new HttpException(404);
        }
    }

    protected function notFound(string $message = ''): never
    {
        throw new HttpException(404, $message);
    }

    protected function db(): Database
    {
        return Database::instance();
    }

    /**
     * Current page/per-page/search/status filters shared by every list screen.
     *
     * @return array{page:int,perPage:int,search:string,status:string}
     */
    protected function listParams(int $defaultPerPage = Paginator::DEFAULT_PER_PAGE): array
    {
        return [
            'page'    => Paginator::normalisePage($this->request->query('page', 1)),
            'perPage' => Paginator::normalisePerPage($this->request->query('per_page', $defaultPerPage), $defaultPerPage),
            'search'  => substr(trim((string) $this->request->query('q', '')), 0, 100),
            'status'  => substr(trim((string) $this->request->query('status', '')), 0, 40),
        ];
    }
}
