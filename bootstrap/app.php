<?php

use App\Http\Middleware\SetRelayLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [SetRelayLocale::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('api/*', 'logout')) {
                return response()->json([
                    'message' => __('relay.session_access_changed'),
                    'csrf' => $request->session()->token(),
                ], 401)->header('Cache-Control', 'private, no-store');
            }
        });

        $exceptions->render(function (HttpException $exception, Request $request) {
            if ($exception->getStatusCode() !== 419 || ! $request->is('api/*', 'login', 'logout')) {
                return;
            }

            $private = $request->is('api/*', 'logout') && ! $request->is('api/invitations/*');
            $requiresSignIn = $private && $request->user() === null;
            $locale = $request->getPreferredLanguage(['en', 'fr']);

            return response()->json([
                'message' => __($requiresSignIn ? 'relay.session_access_changed' : 'relay.refresh_form', [], $locale),
                'csrf' => $request->session()->token(),
            ], $requiresSignIn ? 401 : 419)->header('Cache-Control', 'private, no-store');
        });
    })->create();
