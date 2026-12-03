<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Minimal router: matches "METHOD /path/{param}" patterns, runs middleware, then the handler.
 * Unknown paths give 404; known paths with the wrong method give 405.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable, middleware: list<callable>}> */
    private array $routes = [];

    /**
     * @param callable(Request): Response                       $handler
     * @param list<callable(Request, callable): Response>       $middleware
     */
    public function add(string $method, string $pattern, callable $handler, array $middleware = []): void
    {
        $regex = '#^' . preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[0-9]+)', rtrim($pattern, '/')) . '$#';
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => $regex,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path(), $matches) !== 1) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $request->method()) {
                continue;
            }

            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $request = $request->withAttribute($key, (int) $value);
                }
            }

            $next = $route['handler'];
            foreach (array_reverse($route['middleware']) as $middleware) {
                $next = static fn (Request $r): Response => $middleware($r, $next);
            }
            return $next($request);
        }

        if ($pathMatched) {
            throw new HttpException(405, 'Method not allowed.');
        }
        throw HttpException::notFound('Route not found.');
    }
}
