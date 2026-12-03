<?php

declare(strict_types=1);

namespace Tests;

use App\Core\HttpException;
use App\Core\Validator;

final class CoreTest extends TestCase
{
    public function testHealthCheck(): void
    {
        $response = $this->call('GET', '/api/health');
        $this->assertStatus(200, $response);
        $this->assertSame(['status' => 'ok'], $response->data());
    }

    public function testUnknownRouteGives404AndWrongMethodGives405(): void
    {
        $this->assertStatus(404, $this->call('GET', '/api/nothing'));
        $this->assertStatus(405, $this->call('PUT', '/api/health'));
    }

    public function testTrailingSlashIsAccepted(): void
    {
        $this->assertStatus(200, $this->call('GET', '/api/health/'));
    }

    public function testCorsHeadersAndPreflight(): void
    {
        $preflight = $this->call('OPTIONS', '/api/applications');
        $this->assertStatus(204, $preflight);
        $this->assertSame('http://localhost:5173', $preflight->headers()['Access-Control-Allow-Origin']);
        $this->assertTrue(isset($this->call('GET', '/api/health')->headers()['Access-Control-Allow-Origin']));
    }

    public function testValidatorReturnsOnlyKnownFields(): void
    {
        $clean = Validator::validate(['name' => ' A ', 'is_admin' => true], ['name' => 'required|string']);
        $this->assertSame(['name' => 'A'], $clean);
    }

    public function testValidatorRejectsInvalidDateAndUrl(): void
    {
        try {
            Validator::validate(['d' => '2026-13-01', 'u' => 'ftp://x.com'], ['d' => 'date', 'u' => 'url']);
            throw new \RuntimeException('Expected validation to fail.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status());
            $this->assertSame(['d', 'u'], array_keys($e->errors()));
        }
    }

    public function testValidatorMaxCountsUnicodeCharacters(): void
    {
        // "Nguyễn" is 6 characters but more than 6 bytes in UTF-8.
        $clean = Validator::validate(['name' => 'Nguyễn'], ['name' => 'string|max:6']);
        $this->assertSame('Nguyễn', $clean['name']);
    }
}
