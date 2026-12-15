<?php

declare(strict_types=1);

use App\Controller\CommandeControllerV1;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\DeprecationMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\SessionMiddleware;
use flight\net\Router;

/** @var Router $router */
$router->group('/api/v1', static function (Router $router): void {
    $router->get('/commandes', [CommandeControllerV1::class, 'lister']);
    $router->get('/commandes/@id:[0-9]+', [CommandeControllerV1::class, 'lire']);
    $router->post('/commandes', [CommandeControllerV1::class, 'creer']);
    $router->put('/commandes/@id:[0-9]+', [CommandeControllerV1::class, 'modifier']);
    $router->delete('/commandes/@id:[0-9]+', [CommandeControllerV1::class, 'supprimer']);
}, [DeprecationMiddleware::class, SecurityHeadersMiddleware::class, SessionMiddleware::class, AuthMiddleware::class, CsrfMiddleware::class]);

$router->group('/api/v2', static function (Router $router): void {
    $router->get('/commandes', [\App\Controller\CommandeControllerV2::class, 'lister']);
    $router->get('/commandes/@id:[0-9]+', [\App\Controller\CommandeControllerV2::class, 'lire']);
    $router->post('/commandes', [\App\Controller\CommandeControllerV2::class, 'creer']);
    $router->put('/commandes/@id:[0-9]+', [\App\Controller\CommandeControllerV2::class, 'modifier']);
    $router->delete('/commandes/@id:[0-9]+', [\App\Controller\CommandeControllerV2::class, 'supprimer']);
}, [SecurityHeadersMiddleware::class, SessionMiddleware::class, AuthMiddleware::class, CsrfMiddleware::class]);
