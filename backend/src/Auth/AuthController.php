<?php

declare(strict_types=1);

namespace App\Auth;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class AuthController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TokenService $tokens,
    ) {
    }

    public function register(Request $request): Response
    {
        $data = Validator::validate($request->body(), [
            'name' => 'required|string|max:100',
            'email' => 'required|string|email|max:190',
            'password' => 'required|string|min:8|max:72',
        ]);

        if ($this->users->findByEmail($data['email']) !== null) {
            throw HttpException::conflict('This email is already registered.');
        }

        $id = $this->users->create($data['name'], $data['email'], $data['password']);
        $user = $this->users->findById($id);

        return Response::json([
            'user' => UserRepository::toPublic($user ?? []),
            'token' => $this->tokens->issue($id),
        ], 201);
    }

    public function login(Request $request): Response
    {
        $data = Validator::validate($request->body(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        $user = $this->users->findByEmail($data['email']);
        // Same message for unknown email and wrong password, so attackers cannot probe accounts.
        if ($user === null || !password_verify($data['password'], (string) $user['password_hash'])) {
            throw HttpException::unauthorized('Invalid email or password.');
        }

        return Response::json([
            'user' => UserRepository::toPublic($user),
            'token' => $this->tokens->issue((int) $user['id']),
        ]);
    }

    public function me(Request $request): Response
    {
        $user = $this->users->findById((int) $request->attribute('userId'));
        if ($user === null) {
            throw HttpException::unauthorized();
        }
        return Response::json(['user' => UserRepository::toPublic($user)]);
    }

    public function logout(Request $request): Response
    {
        $token = $request->bearerToken();
        if ($token !== null) {
            $this->tokens->revoke($token);
        }
        return Response::noContent();
    }
}
