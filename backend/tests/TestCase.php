<?php

declare(strict_types=1);

namespace Tests;

use App\App;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Base class: a fresh in-memory SQLite database and app for every test,
 * plus helpers to send requests and make assertions.
 */
abstract class TestCase
{
    protected App $app;
    protected \PDO $pdo;

    public function setUp(): void
    {
        $this->pdo = Database::connect('sqlite::memory:');
        Database::migrate($this->pdo);
        $this->app = new App($this->pdo, today: static fn (): string => '2026-12-01');
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $query
     */
    protected function call(string $method, string $path, array $body = [], ?string $token = null, array $query = []): Response
    {
        $headers = $token === null ? [] : ['authorization' => 'Bearer ' . $token];
        return $this->app->handle(new Request($method, $path, $query, $body, $headers));
    }

    /** Registers a user and returns their token. */
    protected function register(string $email = 'uyen@example.com', string $name = 'Uyen'): string
    {
        $response = $this->call('POST', '/api/auth/register', [
            'name' => $name,
            'email' => $email,
            'password' => 'secret123',
        ]);
        $this->assertStatus(201, $response);
        return $response->data()['token'];
    }

    /** @param array<string, mixed> $overrides */
    protected function createApplication(string $token, array $overrides = []): array
    {
        $response = $this->call('POST', '/api/applications', $overrides + [
            'company' => 'Acme',
            'position' => 'Backend Intern',
        ], $token);
        $this->assertStatus(201, $response);
        return $response->data()['data'];
    }

    protected function assertStatus(int $expected, Response $response): void
    {
        if ($response->status() !== $expected) {
            throw new \RuntimeException(sprintf(
                'Expected status %d, got %d: %s',
                $expected,
                $response->status(),
                json_encode($response->data()),
            ));
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(trim($message . ' Expected ' . var_export($expected, true)
                . ', got ' . var_export($actual, true)));
        }
    }

    protected function assertTrue(bool $condition, string $message = 'Assertion failed.'): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }
}
