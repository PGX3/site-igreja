<?php

use App\Http\Middleware\AutomacaoToken;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\McpToken;
use App\Http\Middleware\Pregador;
use App\Http\Middleware\PulpitoToken;
use App\Http\Middleware\RecepcaoToken;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            SecurityHeaders::class,
        ]);
        $middleware->api(append: [
            SecurityHeaders::class,
        ]);
        $middleware->alias([
            'role' => CheckRole::class,
            'force.json' => ForceJsonResponse::class,
            'mcp.token' => McpToken::class,
            'automacao.token' => AutomacaoToken::class,
            'recepcao.token' => RecepcaoToken::class,
            'pulpito.token' => PulpitoToken::class,
            'pregador' => Pregador::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Não autenticado.'], 401);
            }
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Acesso negado.'], 403);
            }
        });

        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Acesso negado.'], 403);
            }
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Recurso não encontrado.'], 404);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Recurso não encontrado.'], 404);
            }
        });

        // Site público: 404 com a cara do site (e não a página branca padrão do Laravel),
        // com links para a home e as pregações. A API continua respondendo JSON.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() !== 404 || $request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            return Inertia::render('NaoEncontrado', [
                'meta' => [
                    'title' => 'Página não encontrada · Igreja em Charqueadas',
                    'robots' => 'noindex',
                ],
            ])->toResponse($request)->setStatusCode(404);
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Muitas tentativas. Tente novamente em instantes.',
                    'retry_after' => (int) $e->getHeaders()['Retry-After'] ?? null,
                ], 429);
            }
        });
    })->create();
