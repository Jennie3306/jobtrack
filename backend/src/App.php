<?php

declare(strict_types=1);

namespace App;

use App\Applications\ApplicationController;
use App\Applications\ApplicationRepository;
use App\Auth\AuthController;
use App\Auth\AuthMiddleware;
use App\Auth\TokenService;
use App\Auth\UserRepository;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use PDO;

/**
 * Wires the routes and turns every outcome (success, HttpException, crash) into a JSON response.
 */
final class App
{
    private Router $router;

    /**
     * @param string        $allowedOrigin Front-end origin for CORS (e.g. http://localhost:5173).
     * @param \Closure|null $today         Returns today's date (Y-m-d); injectable for tests.
     */
    public function __construct(
        PDO $pdo,
        private readonly string $allowedOrigin = 'http://localhost:5173',
        private readonly bool $debug = false,
        ?\Closure $today = null,
    ) {
        $tokens = new TokenService($pdo);
        $auth = new AuthController(new UserRepository($pdo), $tokens);
        $apps = new ApplicationController(
            new ApplicationRepository($pdo),
            $today ?? static fn (): string => date('Y-m-d'),
        );
        $requireAuth = [new AuthMiddleware($tokens)];

        $r = new Router();
        $r->add('GET', '/api/health', static fn (): Response => Response::json(['status' => 'ok']));

        $r->add('POST', '/api/auth/register', [$auth, 'register']);
        $r->add('POST', '/api/auth/login', [$auth, 'login']);
        $r->add('GET', '/api/auth/me', [$auth, 'me'], $requireAuth);
        $r->add('POST', '/api/auth/logout', [$auth, 'logout'], $requireAuth);

        $r->add('GET', '/api/applications/stats', [$apps, 'stats'], $requireAuth);
        $r->add('GET', '/api/applications', [$apps, 'index'], $requireAuth);
        $r->add('POST', '/api/applications', [$apps, 'store'], $requireAuth);
        $r->add('GET', '/api/applications/{id}', [$apps, 'show'], $requireAuth);
        $r->add('PATCH', '/api/applications/{id}', [$apps, 'update'], $requireAuth);
        $r->add('DELETE', '/api/applications/{id}', [$apps, 'destroy'], $requireAuth);
        $r->add('GET', '/api/applications/{id}/history', [$apps, 'history'], $requireAuth);

        $this->router = $r;
    }

    public function handle(Request $request): Response
    {
        if ($request->method() === 'OPTIONS') {
            return $this->withCors(new Response(204));
        }

        try {
            $response = $this->router->dispatch($request);
        } catch (HttpException $e) {
            return $this->error($e);
        } catch (\Throwable $e) {
            error_log((string) $e);
            $response = Response::json(
                ['message' => $this->debug ? $e->getMessage() : 'Internal server error.'],
                500,
            );
        }

        return $this->withCors($response);
    }

    /** Turns an HttpException into a JSON error response (with CORS headers, so browsers can read it). */
    public function error(HttpException $e): Response
    {
        $body = ['message' => $e->getMessage()];
        if ($e->errors() !== []) {
            $body['errors'] = $e->errors();
        }
        return $this->withCors(Response::json($body, $e->status()));
    }

    private function withCors(Response $response): Response
    {
        return $response
            ->withHeader('Access-Control-Allow-Origin', $this->allowedOrigin)
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PATCH, DELETE, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
            ->withHeader('Vary', 'Origin');
    }
}
