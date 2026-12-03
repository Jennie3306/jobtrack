<?php

declare(strict_types=1);

namespace Tests;

final class ApplicationTest extends TestCase
{
    public function testRoutesRequireAuthentication(): void
    {
        $this->assertStatus(401, $this->call('GET', '/api/applications'));
        $this->assertStatus(401, $this->call('POST', '/api/applications', ['company' => 'A', 'position' => 'B']));
        $this->assertStatus(401, $this->call('GET', '/api/applications/stats'));
    }

    public function testCreateDefaultsToWishlistAndTrimsInput(): void
    {
        $token = $this->register();
        $app = $this->createApplication($token, ['company' => '  Acme  ']);
        $this->assertSame('Acme', $app['company']);
        $this->assertSame('wishlist', $app['status']);
    }

    public function testCreateValidatesFields(): void
    {
        $token = $this->register();
        $response = $this->call('POST', '/api/applications', [
            'company' => '',
            'status' => 'hired',
            'job_url' => 'javascript:alert(1)',
            'deadline' => '2026-02-30',
        ], $token);
        $this->assertStatus(422, $response);
        $errors = $response->data()['errors'];
        foreach (['company', 'position', 'status', 'job_url', 'deadline'] as $field) {
            $this->assertTrue(isset($errors[$field]), "Expected an error for $field.");
        }
    }

    public function testAppliedDateCannotBeAfterDeadline(): void
    {
        $token = $this->register();
        $response = $this->call('POST', '/api/applications', [
            'company' => 'Acme', 'position' => 'Intern', 'applied_on' => '2026-12-10', 'deadline' => '2026-12-01',
        ], $token);
        $this->assertStatus(422, $response);
    }

    public function testShowReturnsOwnApplication(): void
    {
        $token = $this->register();
        $app = $this->createApplication($token);
        $response = $this->call('GET', '/api/applications/' . $app['id'], [], $token);
        $this->assertStatus(200, $response);
        $this->assertSame('Acme', $response->data()['data']['company']);
    }

    public function testUsersCannotSeeOrChangeEachOthersApplications(): void
    {
        $alice = $this->register('alice@example.com');
        $bob = $this->register('bob@example.com');
        $app = $this->createApplication($alice);
        $path = '/api/applications/' . $app['id'];

        $this->assertStatus(404, $this->call('GET', $path, [], $bob));
        $this->assertStatus(404, $this->call('PATCH', $path, ['status' => 'offer'], $bob));
        $this->assertStatus(404, $this->call('DELETE', $path, [], $bob));
        $this->assertSame(0, $this->call('GET', '/api/applications', [], $bob)->data()['meta']['total']);

        $this->assertSame('wishlist', $this->call('GET', $path, [], $alice)->data()['data']['status']);
    }

    public function testPatchChangesOnlyGivenFields(): void
    {
        $token = $this->register();
        $app = $this->createApplication($token, ['location' => 'HCMC', 'notes' => 'Referral']);
        $response = $this->call('PATCH', '/api/applications/' . $app['id'], ['status' => 'applied'], $token);
        $this->assertStatus(200, $response);
        $updated = $response->data()['data'];
        $this->assertSame('applied', $updated['status']);
        $this->assertSame('HCMC', $updated['location']);
        $this->assertSame('Referral', $updated['notes']);
    }

    public function testPatchCanClearOptionalField(): void
    {
        $token = $this->register();
        $app = $this->createApplication($token, ['location' => 'HCMC']);
        $response = $this->call('PATCH', '/api/applications/' . $app['id'], ['location' => ''], $token);
        $this->assertSame(null, $response->data()['data']['location']);
    }

    public function testPatchCannotEmptyRequiredField(): void
    {
        $token = $this->register();
        $app = $this->createApplication($token);
        $this->assertStatus(422, $this->call('PATCH', '/api/applications/' . $app['id'], ['company' => ''], $token));
    }

    public function testStatusChangesAreRecordedInHistory(): void
    {
        $token = $this->register();
        $app = $this->createApplication($token);
        $path = '/api/applications/' . $app['id'];
        $this->call('PATCH', $path, ['status' => 'applied'], $token);
        $this->call('PATCH', $path, ['notes' => 'No status change'], $token);
        $this->call('PATCH', $path, ['status' => 'interview'], $token);

        $history = $this->call('GET', $path . '/history', [], $token)->data()['data'];
        $this->assertSame(3, count($history));
        $this->assertSame([null, 'wishlist'], [$history[0]['from_status'], $history[0]['to_status']]);
        $this->assertSame(['applied', 'interview'], [$history[2]['from_status'], $history[2]['to_status']]);
    }

    public function testDeleteRemovesApplicationAndHistory(): void
    {
        $token = $this->register();
        $app = $this->createApplication($token);
        $path = '/api/applications/' . $app['id'];
        $this->assertStatus(204, $this->call('DELETE', $path, [], $token));
        $this->assertStatus(404, $this->call('GET', $path, [], $token));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM status_history')->fetchColumn());
    }

    public function testListFiltersByStatusAndSearch(): void
    {
        $token = $this->register();
        $this->createApplication($token, ['company' => 'Acme', 'position' => 'PHP Backend Intern', 'status' => 'applied']);
        $this->createApplication($token, ['company' => 'Blue', 'position' => 'Vue Frontend Intern', 'status' => 'applied']);
        $this->createApplication($token, ['company' => 'Nova', 'position' => 'PHP Fullstack', 'status' => 'offer']);

        $applied = $this->call('GET', '/api/applications', [], $token, ['status' => 'applied'])->data();
        $this->assertSame(2, $applied['meta']['total']);

        $php = $this->call('GET', '/api/applications', [], $token, ['q' => 'php'])->data();
        $this->assertSame(2, $php['meta']['total']);

        $both = $this->call('GET', '/api/applications', [], $token, ['q' => 'PHP', 'status' => 'offer'])->data();
        $this->assertSame(['Nova'], array_column($both['data'], 'company'));
    }

    public function testSearchTreatsWildcardsLiterally(): void
    {
        $token = $this->register();
        $this->createApplication($token, ['company' => '100% Remote Co']);
        $this->createApplication($token, ['company' => 'Plain Co']);
        $result = $this->call('GET', '/api/applications', [], $token, ['q' => '%'])->data();
        $this->assertSame(['100% Remote Co'], array_column($result['data'], 'company'));
    }

    public function testListPaginates(): void
    {
        $token = $this->register();
        for ($i = 1; $i <= 12; $i++) {
            $this->createApplication($token, ['company' => "Company $i"]);
        }
        $page2 = $this->call('GET', '/api/applications', [], $token, ['page' => '2', 'per_page' => '5'])->data();
        $this->assertSame(5, count($page2['data']));
        $this->assertSame(['page' => 2, 'per_page' => 5, 'total' => 12, 'last_page' => 3], $page2['meta']);

        $capped = $this->call('GET', '/api/applications', [], $token, ['per_page' => '1000'])->data();
        $this->assertSame(50, $capped['meta']['per_page']);
    }

    public function testSortByDeadlinePutsMissingDeadlinesLast(): void
    {
        $token = $this->register();
        $this->createApplication($token, ['company' => 'NoDeadline']);
        $this->createApplication($token, ['company' => 'Later', 'deadline' => '2027-01-10']);
        $this->createApplication($token, ['company' => 'Sooner', 'deadline' => '2026-12-15']);
        $result = $this->call('GET', '/api/applications', [], $token, ['sort' => 'deadline'])->data();
        $this->assertSame(['Sooner', 'Later', 'NoDeadline'], array_column($result['data'], 'company'));
    }

    public function testInvalidSortIsRejected(): void
    {
        $token = $this->register();
        $response = $this->call('GET', '/api/applications', [], $token, ['sort' => 'id; DROP TABLE users']);
        $this->assertStatus(422, $response);
    }

    public function testStatsCountsByStatusAndListsUpcomingDeadlines(): void
    {
        $token = $this->register();
        $this->createApplication($token, ['company' => 'Past', 'status' => 'applied', 'deadline' => '2026-11-01']);
        $this->createApplication($token, ['company' => 'Soon', 'status' => 'applied', 'deadline' => '2026-12-05']);
        $this->createApplication($token, ['company' => 'Done', 'status' => 'offer', 'deadline' => '2026-12-03']);
        $this->createApplication($token, ['company' => 'Idea']);

        $stats = $this->call('GET', '/api/applications/stats', [], $token)->data()['data'];
        $this->assertSame(4, $stats['total']);
        $this->assertSame(2, $stats['by_status']['applied']);
        $this->assertSame(1, $stats['by_status']['offer']);
        $this->assertSame(0, $stats['by_status']['interview']);
        $this->assertSame(['Soon'], array_column($stats['upcoming_deadlines'], 'company'));
    }
}
