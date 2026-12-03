<?php

declare(strict_types=1);

namespace Tests;

final class AuthTest extends TestCase
{
    public function testRegisterReturnsUserAndTokenWithoutPasswordHash(): void
    {
        $response = $this->call('POST', '/api/auth/register', [
            'name' => 'Uyen', 'email' => 'Uyen@Example.com', 'password' => 'secret123',
        ]);
        $this->assertStatus(201, $response);
        $data = $response->data();
        $this->assertSame('uyen@example.com', $data['user']['email'], 'Email should be stored lower-case.');
        $this->assertSame(64, strlen($data['token']));
        $this->assertTrue(!isset($data['user']['password_hash']), 'Password hash must never be returned.');
    }

    public function testPasswordIsStoredHashed(): void
    {
        $this->register();
        $hash = $this->pdo->query('SELECT password_hash FROM users')->fetchColumn();
        $this->assertTrue($hash !== 'secret123' && password_verify('secret123', $hash));
    }

    public function testTokenIsStoredOnlyAsHash(): void
    {
        $token = $this->register();
        $stored = $this->pdo->query('SELECT token_hash FROM api_tokens')->fetchColumn();
        $this->assertSame(hash('sha256', $token), $stored);
    }

    public function testRegisterRejectsDuplicateEmail(): void
    {
        $this->register('a@example.com');
        $response = $this->call('POST', '/api/auth/register', [
            'name' => 'Other', 'email' => 'A@example.com', 'password' => 'secret123',
        ]);
        $this->assertStatus(409, $response);
    }

    public function testRegisterValidatesFields(): void
    {
        $response = $this->call('POST', '/api/auth/register', ['email' => 'not-an-email', 'password' => 'short']);
        $this->assertStatus(422, $response);
        $errors = $response->data()['errors'];
        $this->assertTrue(isset($errors['name'], $errors['email'], $errors['password']));
    }

    public function testLoginWithCorrectPassword(): void
    {
        $this->register();
        $response = $this->call('POST', '/api/auth/login', ['email' => 'uyen@example.com', 'password' => 'secret123']);
        $this->assertStatus(200, $response);
        $this->assertSame(64, strlen($response->data()['token']));
    }

    public function testLoginGivesSameErrorForWrongPasswordAndUnknownEmail(): void
    {
        $this->register();
        $wrong = $this->call('POST', '/api/auth/login', ['email' => 'uyen@example.com', 'password' => 'nope12345']);
        $unknown = $this->call('POST', '/api/auth/login', ['email' => 'ghost@example.com', 'password' => 'nope12345']);
        $this->assertStatus(401, $wrong);
        $this->assertStatus(401, $unknown);
        $this->assertSame($wrong->data(), $unknown->data());
    }

    public function testMeRequiresValidToken(): void
    {
        $this->assertStatus(401, $this->call('GET', '/api/auth/me'));
        $this->assertStatus(401, $this->call('GET', '/api/auth/me', [], 'invalid-token'));

        $token = $this->register();
        $response = $this->call('GET', '/api/auth/me', [], $token);
        $this->assertStatus(200, $response);
        $this->assertSame('Uyen', $response->data()['user']['name']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token = $this->register();
        $this->pdo->exec("UPDATE api_tokens SET expires_at = '2000-01-01 00:00:00'");
        $this->assertStatus(401, $this->call('GET', '/api/auth/me', [], $token));
    }

    public function testLogoutRevokesToken(): void
    {
        $token = $this->register();
        $this->assertStatus(204, $this->call('POST', '/api/auth/logout', [], $token));
        $this->assertStatus(401, $this->call('GET', '/api/auth/me', [], $token));
    }
}
