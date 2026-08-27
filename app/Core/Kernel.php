<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\ValidationException;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\CustomerMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\MaintenanceMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SuperAdminMiddleware;
use App\Services\SettingService;
use Throwable;

/**
 * Application kernel: boots configuration, resolves the route, runs middleware,
 * invokes the controller and converts every failure into a safe response.
 */
final class Kernel
{
    private Router $router;

    public function __construct(Router $router)
    {
        $this->router = $router;
    }

    public function handle(Request $request): Response
    {
        try {
            // No configuration yet -> send the operator to the installer.
            if (!Config::loaded()) {
                if (is_dir(BASE_PATH . '/install') && !is_file(BASE_PATH . '/storage/installed.lock')) {
                    return Response::redirect('/install/');
                }

                throw new HttpException(503, 'The application is not configured yet.');
            }

            Session::start();
            $this->shareViewGlobals();

            $global = [new MaintenanceMiddleware(), new CsrfMiddleware()];
            foreach ($global as $middleware) {
                $response = $middleware->handle($request);
                if ($response instanceof Response) {
                    return $this->withSecurityHeaders($response);
                }
            }

            $route = $this->router->match($request->method(), $request->path());
            $request->setRouteParams($route['params']);

            foreach ($route['middleware'] as $alias) {
                $middleware = $this->resolveMiddleware($alias);
                if ($middleware === null) {
                    continue;
                }
                $response = $middleware->handle($request);
                if ($response instanceof Response) {
                    return $this->withSecurityHeaders($response);
                }
            }

            return $this->withSecurityHeaders($this->invoke($route['handler'], $request));
        } catch (ValidationException $e) {
            Session::flashErrors($e->errors(), $request->all());
            if ($request->isAjax()) {
                return $this->withSecurityHeaders(Response::json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'errors'  => $e->errors(),
                ], 422));
            }
            Session::flash('error', $e->getMessage());

            return $this->withSecurityHeaders(Response::back('/'));
        } catch (HttpException $e) {
            return $this->withSecurityHeaders($this->renderError($request, $e->statusCode(), $e->getMessage()));
        } catch (Throwable $e) {
            Logger::critical('Unhandled exception', [
                'error' => $e->getMessage(),
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
                'path'  => $request->path(),
                'trace' => (bool) Config::get('app.debug', false) ? $e->getTraceAsString() : null,
            ]);

            return $this->withSecurityHeaders($this->renderError(
                $request,
                500,
                'Something went wrong on our side. Our team has been notified.'
            ));
        }
    }

    /**
     * @param mixed $handler [ControllerClass::class, 'method'] or callable
     */
    private function invoke(mixed $handler, Request $request): Response
    {
        if (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            if (!class_exists($class)) {
                throw new HttpException(500, 'Controller not found.');
            }
            /** @var Controller $controller */
            $controller = new $class($request);
            if (!method_exists($controller, $method)) {
                throw new HttpException(500, 'Controller action not found.');
            }
            $result = $controller->{$method}($request);
        } elseif (is_callable($handler)) {
            $result = $handler($request);
        } else {
            throw new HttpException(500, 'Invalid route handler.');
        }

        if ($result instanceof Response) {
            return $result;
        }
        if (is_string($result)) {
            return Response::html($result);
        }
        if (is_array($result)) {
            return Response::json($result);
        }

        return Response::noContent();
    }

    private function resolveMiddleware(string $alias): ?Middleware
    {
        if (str_starts_with($alias, 'permission:')) {
            return new PermissionMiddleware(substr($alias, strlen('permission:')));
        }

        return match ($alias) {
            'auth'       => new AuthMiddleware(),
            'guest'      => new GuestMiddleware(),
            'customer'   => new CustomerMiddleware(),
            'admin'      => new AdminMiddleware(),
            'superadmin' => new SuperAdminMiddleware(),
            default      => null,
        };
    }

    private function renderError(Request $request, int $status, string $message): Response
    {
        if ($request->isAjax()) {
            return Response::json(['success' => false, 'message' => $message], $status);
        }

        $template = View::exists('errors/' . $status) ? 'errors/' . $status : 'errors/generic';

        try {
            return Response::html(View::render($template, [
                'layout'    => 'blank',
                'status'    => $status,
                'message'   => $message,
                'metaTitle' => 'Error ' . $status,
                'brandName' => SettingService::get('branding.site_name', 'HostFlow'),
            ]), $status);
        } catch (Throwable) {
            // Last resort: never leak a stack trace to the browser.
            return Response::html(
                '<!doctype html><meta charset="utf-8"><title>Error ' . $status . '</title>'
                . '<div style="font-family:system-ui;padding:3rem;text-align:center">'
                . '<h1>' . $status . '</h1><p>' . e($message) . '</p></div>',
                $status
            );
        }
    }

    private function withSecurityHeaders(Response $response): Response
    {
        $response->withHeader('X-Content-Type-Options', 'nosniff');
        $response->withHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->withHeader('X-XSS-Protection', '0');
        $response->withHeader('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');

        if ((bool) Config::get('app.force_https', false)) {
            $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function shareViewGlobals(): void
    {
        View::share('appName', SettingService::get('branding.site_name', 'HostFlow'));
        View::share('appUrl', (string) Config::get('app.url', ''));
    }

    /**
     * Registers PHP error/exception handlers that log instead of printing.
     */
    public static function registerErrorHandlers(): void
    {
        $debug = (bool) Config::get('app.debug', false);
        error_reporting(E_ALL);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');

        set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }
            Logger::warning('PHP notice', ['message' => $message, 'file' => $file, 'line' => $line]);

            return true;
        });

        register_shutdown_function(static function (): void {
            $error = error_get_last();
            if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                Logger::critical('Fatal error', [
                    'message' => $error['message'],
                    'file'    => $error['file'],
                    'line'    => $error['line'],
                ]);
                if (!headers_sent()) {
                    http_response_code(500);
                }
            }
        });
    }
}
