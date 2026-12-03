<?php

declare(strict_types=1);

namespace App\Applications;

use PDO;

/**
 * All SQL for applications lives here. Every query is scoped to the owner (user_id),
 * so one user can never read or change another user's data.
 */
final class ApplicationRepository
{
    public const FIELDS = ['company', 'position', 'status', 'location', 'job_url', 'applied_on', 'deadline', 'notes'];

    private const SORTS = [
        'newest' => 'created_at DESC, id DESC',
        'oldest' => 'created_at ASC, id ASC',
        'deadline' => 'CASE WHEN deadline IS NULL THEN 1 ELSE 0 END, deadline ASC, id ASC',
        'company' => 'company ASC, id ASC',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{status?: ?string, q?: ?string, sort?: ?string} $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function paginate(int $userId, array $filters, int $page, int $perPage): array
    {
        $where = ['user_id = :user_id'];
        $params = ['user_id' => $userId];

        if (!empty($filters['status'])) {
            $where[] = 'status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['q'])) {
            // "!" is the escape character so a search for "100%" matches literally (works in SQLite and MySQL).
            $where[] = "(LOWER(company) LIKE :q1 ESCAPE '!' OR LOWER(position) LIKE :q2 ESCAPE '!')";
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']);
            $like = '%' . mb_strtolower($escaped) . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        $whereSql = implode(' AND ', $where);

        $count = $this->pdo->prepare("SELECT COUNT(*) FROM applications WHERE $whereSql");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        // ORDER BY comes from a whitelist, never from raw user input.
        $orderBy = self::SORTS[$filters['sort'] ?? 'newest'] ?? self::SORTS['newest'];
        $stmt = $this->pdo->prepare(
            "SELECT * FROM applications WHERE $whereSql ORDER BY $orderBy LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => array_map([self::class, 'cast'], $stmt->fetchAll()), 'total' => $total];
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM applications WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : self::cast($row);
    }

    /** @param array<string, mixed> $data */
    public function create(int $userId, array $data): int
    {
        $data['status'] ??= Status::Wishlist->value;
        $columns = array_values(array_intersect(self::FIELDS, array_keys($data)));

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(sprintf(
                'INSERT INTO applications (user_id, %s) VALUES (:user_id, %s)',
                implode(', ', $columns),
                implode(', ', array_map(static fn (string $c): string => ":$c", $columns)),
            ));
            $params = ['user_id' => $userId];
            foreach ($columns as $column) {
                $params[$column] = $data[$column];
            }
            $stmt->execute($params);
            $id = (int) $this->pdo->lastInsertId();

            $this->recordStatus($id, null, (string) $data['status']);
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Updates only the given fields; logs a history row when the status changes.
     *
     * @param array<string, mixed> $current The row as it is now.
     * @param array<string, mixed> $data
     */
    public function update(array $current, array $data): void
    {
        $columns = array_values(array_intersect(self::FIELDS, array_keys($data)));
        if ($columns === []) {
            return;
        }

        $this->pdo->beginTransaction();
        try {
            $sets = array_map(static fn (string $c): string => "$c = :$c", $columns);
            $sets[] = 'updated_at = CURRENT_TIMESTAMP';
            $stmt = $this->pdo->prepare(
                'UPDATE applications SET ' . implode(', ', $sets) . ' WHERE id = :id AND user_id = :user_id'
            );
            $params = ['id' => $current['id'], 'user_id' => $current['user_id']];
            foreach ($columns as $column) {
                $params[$column] = $data[$column];
            }
            $stmt->execute($params);

            if (isset($data['status']) && $data['status'] !== $current['status']) {
                $this->recordStatus((int) $current['id'], (string) $current['status'], (string) $data['status']);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function delete(int $userId, int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM applications WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /** @return list<array<string, mixed>> */
    public function history(int $applicationId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT from_status, to_status, changed_at FROM status_history
             WHERE application_id = :id ORDER BY changed_at ASC, id ASC'
        );
        $stmt->execute(['id' => $applicationId]);
        return $stmt->fetchAll();
    }

    /**
     * Dashboard numbers: count per status and the next deadlines still to come.
     *
     * @return array{by_status: array<string, int>, total: int, upcoming_deadlines: list<array<string, mixed>>}
     */
    public function stats(int $userId, string $today): array
    {
        $byStatus = array_fill_keys(Status::values(), 0);
        $stmt = $this->pdo->prepare(
            'SELECT status, COUNT(*) AS n FROM applications WHERE user_id = :user_id GROUP BY status'
        );
        $stmt->execute(['user_id' => $userId]);
        foreach ($stmt->fetchAll() as $row) {
            $byStatus[$row['status']] = (int) $row['n'];
        }

        $stmt = $this->pdo->prepare(
            "SELECT id, company, position, status, deadline FROM applications
             WHERE user_id = :user_id AND deadline IS NOT NULL AND deadline >= :today
               AND status NOT IN ('offer', 'rejected')
             ORDER BY deadline ASC, id ASC LIMIT 5"
        );
        $stmt->execute(['user_id' => $userId, 'today' => $today]);

        return [
            'by_status' => $byStatus,
            'total' => array_sum($byStatus),
            'upcoming_deadlines' => array_map(
                static fn (array $r): array => ['id' => (int) $r['id']] + $r,
                $stmt->fetchAll(),
            ),
        ];
    }

    private function recordStatus(int $applicationId, ?string $from, string $to): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO status_history (application_id, from_status, to_status) VALUES (:id, :from, :to)'
        );
        $stmt->execute(['id' => $applicationId, 'from' => $from, 'to' => $to]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function cast(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        return $row;
    }
}
