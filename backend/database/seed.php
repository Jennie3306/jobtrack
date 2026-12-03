<?php

declare(strict_types=1);

// Creates a demo account (demo@jobtrack.test / password123) with a few sample applications.

use App\Applications\ApplicationRepository;
use App\Auth\UserRepository;
use App\Core\Database;

require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = Database::fromEnv();
Database::migrate($pdo);

$users = new UserRepository($pdo);
if ($users->findByEmail('demo@jobtrack.test') !== null) {
    echo "Demo user already exists.\n";
    exit;
}
$userId = $users->create('Demo User', 'demo@jobtrack.test', 'password123');

$apps = new ApplicationRepository($pdo);
$samples = [
    ['company' => 'Acme Software', 'position' => 'Backend Intern (PHP)', 'status' => 'applied', 'location' => 'Ho Chi Minh City', 'applied_on' => '2026-11-20', 'deadline' => '2026-12-20'],
    ['company' => 'Blue Ocean Tech', 'position' => 'Frontend Intern (Vue.js)', 'status' => 'interview', 'location' => 'Remote', 'applied_on' => '2026-11-10'],
    ['company' => 'Nova Labs', 'position' => 'Fullstack Intern', 'status' => 'wishlist', 'deadline' => '2027-01-05'],
    ['company' => 'Sunrise Apps', 'position' => 'Mobile App Intern', 'status' => 'rejected', 'applied_on' => '2026-10-28'],
];
foreach ($samples as $sample) {
    $apps->create($userId, $sample);
}
echo "Seeded demo user and " . count($samples) . " applications.\n";
