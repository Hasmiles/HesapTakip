<?php

use App\Http\Middleware\AdminGuard;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestId::class);
        $middleware->append(SecurityHeaders::class);

        // Admin panelinin IP engeli ve bakım modu (internal/* rotaları hariç).
        $middleware->api(prepend: [AdminGuard::class]);

        $middleware->alias(['feature' => EnsureFeatureEnabled::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // SENTRY_DSN boşsa hiçbir şey göndermez.
        Integration::handles($exceptions);

        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen($isApi);

        // API hataları tek biçimde: {"message": "..."} (422'de ayrıca "errors").
        // APP_DEBUG=false iken iz (stack trace) ya da SQL asla dönmez.
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            if (! $isApi($request) || $e instanceof ValidationException) {
                return null; // 422: Laravel'in {message, errors} biçimi korunur
            }

            [$status, $headers] = match (true) {
                $e instanceof AuthenticationException => [401, []],
                $e instanceof AuthorizationException => [403, []],
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(), $e->getHeaders()],
                default => [500, []],
            };

            // Localde (APP_DEBUG=true) beklenmeyen hatanın ayrıntısı görünsün.
            if ($status >= 500 && config('app.debug')) {
                return null;
            }

            $messages = [
                401 => 'Oturum süresi doldu. Lütfen tekrar giriş yapın.',
                403 => 'Bu işlem için yetkiniz yok.',
                404 => 'İstenen kayıt ya da adres bulunamadı.',
                405 => 'Bu işlem desteklenmiyor.',
                419 => 'Oturum süresi doldu. Sayfayı yenileyip tekrar deneyin.',
                429 => 'Çok fazla istek gönderildi. Biraz bekleyip tekrar deneyin.',
                503 => 'Servis geçici olarak kullanılamıyor. Birazdan tekrar deneyin.',
            ];

            $body = ['message' => $messages[$status] ?? ($status >= 500
                ? 'Sunucuda bir hata oluştu. Lütfen tekrar deneyin.'
                : 'İstek işlenemedi.')];

            if ($status >= 500) {
                $body['request_id'] = $request->attributes->get('request_id');
            }

            return response()->json($body, $status, $headers);
        });
    })->create();
