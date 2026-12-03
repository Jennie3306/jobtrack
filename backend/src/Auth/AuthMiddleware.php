<?php

declare(strict_types=1);

namespace App\Auth;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/**
 * Rejects requests without a valid bearer token; otherwise attaches "userId" to the request.
 */
final class AuthMiddleware
{
    public function __construct(private readonly TokenService $tokens)
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $token = $request->bearerToken();
        $userId = $token === null ? null : $this->tokens->verify($token);
        if ($userId === null) {
            throw HttpException::unauthorized();
        }
        return $next($request->withAttribute('userId', $userId));
    }
}
