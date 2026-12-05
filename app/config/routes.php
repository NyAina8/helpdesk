<?php

use App\Controller\HomeController;
use App\Controller\AuthController;
use App\Controller\UtilisateurController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\SessionMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\AdminMiddleware;
use flight\net\Router;
use App\Controller\TicketController;

$router->group('', function (Router $router) {

    // Routes publiques
    $router->get('/login', [AuthController::class, 'showLogin']);
    $router->post('/login', [AuthController::class, 'login']);

    $router->get('/register', [AuthController::class, 'showRegister']);
    $router->post('/register', [AuthController::class, 'register']);

    $router->get('/verify-email', [AuthController::class, 'showVerification']);
    $router->post('/verify-email', [AuthController::class, 'verifyEmail']);
    $router->post('/resend-verification', [AuthController::class, 'resendVerification']);

    $router->get('/forgot-password', [AuthController::class, 'showForgotPassword']);
    $router->post('/forgot-password', [AuthController::class, 'forgotPassword']);
    $router->get('/reset-password', [AuthController::class, 'showResetPassword']);
    $router->post('/reset-password', [AuthController::class, 'resetPassword']);

    // Routes réservées aux utilisateurs connectés
    $router->group('', function (Router $router) {

        $router->get('/', [HomeController::class, 'index']);
        $router->get('/tickets/@id:[0-9]+', [
            TicketController::class, 'show'
        ]);
        $router->post('/logout', [AuthController::class, 'logout']);

        // Routes réservées aux administrateurs
        $router->group('', function (Router $router) {

            $router->get('/utilisateurs', [
                UtilisateurController::class, 'index'
            ]);

        }, [AdminMiddleware::class]);

    }, [AuthMiddleware::class]);

}, [
    SecurityHeadersMiddleware::class,
    SessionMiddleware::class,
    CsrfMiddleware::class
]);