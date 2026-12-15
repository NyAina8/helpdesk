<?php

declare(strict_types=1);

use App\Controller\CommandeControllerV1;
use App\Middleware\AuthMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\SessionMiddleware;
use flight\net\Router;

/** @var Router $router */
$router->group('/api/v1', static function (Router $router): void {
    $router->get('/commandes', [CommandeControllerV1::class, 'lister']);
    $router->get('/commandes/@id:[0-9]+', [CommandeControllerV1::class, 'lire']);
}, [SecurityHeadersMiddleware::class, SessionMiddleware::class, AuthMiddleware::class]);
