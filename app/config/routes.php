<?php

use App\Controller\HomeController;
use App\Middleware\SecurityHeadersMiddleware;
use flight\net\Router;

$router->group('', function (Router $router) {

    $router->get('/', [HomeController::class, 'index']);

}, [SecurityHeadersMiddleware::class]);