<?php

declare(strict_types=1);

use App\App;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = new App(
    Database::fromEnv(),
    getenv('CORS_ORIGIN') ?: 'http://localhost:5173',
    getenv('APP_DEBUG') === '1',
);

try {
    $request = Request::fromGlobals();
} catch (HttpException $e) {
    $app->error($e)->send();
    exit;
}

$app->handle($request)->send();
