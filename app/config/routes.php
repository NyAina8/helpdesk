<?php

use App\Controller\HomeController;
use App\Controller\AuthController;
use App\Middleware\SecurityHeadersMiddleware;
use flight\net\Router;
use App\Middleware\CsrfMiddleware;
use App\Middleware\SessionMiddleware;

$router->group('', function (Router $router) {

    $router->get('/', [HomeController::class, 'index']);

    // Connexion et déconnexion
    $router->get('/login', [AuthController::class, 'showLogin']);
    $router->post('/login', [AuthController::class, 'login']);
    $router->post('/logout', [AuthController::class, 'logout']);

    // Inscription
    $router->get('/register', [AuthController::class, 'showRegister']);
    $router->post('/register', [AuthController::class, 'register']);

    // Vérification email
    $router->get('/verify-email', [AuthController::class, 'showVerification']);
    $router->post('/verify-email', [AuthController::class, 'verifyEmail']);
    $router->post('/resend-verification', [AuthController::class, 'resendVerification']);

    // Mot de passe oublié
    $router->get('/forgot-password', [AuthController::class, 'showForgotPassword']);
    $router->post('/forgot-password', [AuthController::class, 'forgotPassword']);
    $router->get('/reset-password', [AuthController::class, 'showResetPassword']);
    $router->post('/reset-password', [AuthController::class, 'resetPassword']);

}, [
    SecurityHeadersMiddleware::class,
    CsrfMiddleware::class,
    CsrfMiddleware::class
]);