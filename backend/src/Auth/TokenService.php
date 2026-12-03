<?php

declare(strict_types=1);

namespace App\Auth;

use PDO;

/**
 * Opaque bearer tokens. The client gets a random 64-char token; the database only
 * stores its SHA-256 hash, so a leaked database does not leak usable tokens.
 */
final class TokenService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $ttlSeconds = 7 * 24 * 3600,
    ) {
    }

    public function issue(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $stmt = $this->pdo->prepare(
            'INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (:user_id, :hash, :expires_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $this->ttlSeconds),
        ]);
        return $token;
    }

    /** Returns the user id for a valid, unexpired token, or null. */
    public function verify(string $token): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT user_id FROM api_tokens WHERE token_hash = :hash AND expires_at > :now'
        );
        $stmt->execute(['hash' => hash('sha256', $token), 'now' => gmdate('Y-m-d H:i:s')]);
        $userId = $stmt->fetchColumn();
        return $userId === false ? null : (int) $userId;
    }

    public function revoke(string $token): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM api_tokens WHERE token_hash = :hash');
        $stmt->execute(['hash' => hash('sha256', $token)]);
    }
}
