<?php
/**
 * @var \flight\Engine $app
 * @var \flight\net\Router $router
 * @var \flight\Session $session
 */

use App\Controller\HomeController;
use App\Controller\ProfileController;
use App\Controller\AuthController;
use App\Controller\UtilisateurController;
use App\Controller\TicketController;
use App\Controller\TicketTrashController;


use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\SessionMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\AdminMiddleware;

use flight\net\Router;
use flight\Session;
use App\Model\Role;


$app->map('notFound', function () use ($app, $session) {

    if (\App\Utils\Reponse::estApi($app->request()->url)) {
        (new \App\Utils\Reponse($app))->erreur(404);
        return;
    }

    $user = $session->get('utilisateur');

    $estAdmin = $user
        ? $app->__call('make', [Role::class])->estAdmin((int) $user['id'])
        : false;

    $app->__call('make', [SecurityHeadersMiddleware::class])->before([]);

    $app->response()->clearBody();
    $app->response()->status(404);

    $app->render('errors/404.php', [
        'user' => $user,
        'estAdmin' => $estAdmin,
        'titre' => 'Page introuvable',
        'filAriane' => [
            ['nom' => 'Erreur 404']
        ]
    ]);

    $app->response()->send();
    exit;
});

$app->map('methodNotFound', function (\flight\net\Route $route) use ($app) {
    $methods = [];
    foreach ($app->router()->getRoutes() as $candidate) {
        if ($candidate->matchUrl($app->request()->url)) {
            $methods = array_merge($methods, $candidate->methods);
        }
    }
    $app->response()->header('Allow', implode(', ', array_unique($methods)));
    $app->halt(405, 'Méthode non autorisée.');
});

$app->before('start', function () use ($app) {

    $app->__call('make', [SecurityHeadersMiddleware::class])->before([]);

});

$router->group('', function (Router $router) {

    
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

    
    $router->group('', function (Router $router) {

        $router->get('/', [HomeController::class, 'index']);
        $router->get('/notifications', [\App\Controller\NotificationController::class, 'index']);
        $router->post('/notifications/@id:[0-9]+/lire', [\App\Controller\NotificationController::class, 'read']);
        $router->get('/profil', [ProfileController::class, 'index']);
        $router->post('/profil', [ProfileController::class, 'save']);
        $router->get('/profil/confirmer-email', [ProfileController::class, 'confirmationEmail']);
        $router->post('/profil/confirmer-email', [ProfileController::class, 'confirmationEmail']);

        $router->post('/logout', [AuthController::class, 'logout']);

        $commandes = \App\Controller\CommandeController::class;
        $router->get('/commandes', [$commandes, 'index']);
        $router->get('/commandes/nouveau', [$commandes, 'formulaire']);
        $router->post('/commandes/nouveau', [$commandes, 'formulaire']);
        $router->get('/commandes/@id:[0-9]+', [$commandes, 'detail']);
        $router->get('/commandes/@id:[0-9]+/modifier', [$commandes, 'formulaire']);
        $router->post('/commandes/@id:[0-9]+/modifier', [$commandes, 'formulaire']);
        $router->post('/commandes/@id:[0-9]+/lignes', [$commandes, 'ligne']);
        $router->get('/commandes/@id:[0-9]+/@action:confirmer|annuler|terminer|archiver|restaurer', [$commandes, 'transition']);
        $router->post('/commandes/@id:[0-9]+/@action:confirmer|annuler|terminer|archiver|restaurer', [$commandes, 'transition']);

        $commerce = \App\Controller\CommerceController::class;
        $router->get('/journal-commercial', [$commerce, 'journal']);
        $module = '/@module:clients|categories-commerciales|produits';
        $fiche = $module . '/@id:[0-9]+';
        $router->get($module, [$commerce, 'index']);
        $router->get($module . '/nouveau', [$commerce, 'nouveau']);
        $router->post($module . '/nouveau', [$commerce, 'nouveau']);
        $router->get($fiche, [$commerce, 'detail']);
        $router->get($fiche . '/modifier', [$commerce, 'modifier']);
        $router->post($fiche . '/modifier', [$commerce, 'modifier']);
        $router->get($fiche . '/@action:archiver|restaurer', [$commerce, 'archive']);
        $router->post($fiche . '/@action:archiver|restaurer', [$commerce, 'archive']);

        $router->get('/tickets/nouveau', [\App\Controller\TicketFormController::class, 'form']);
        $router->post('/tickets/nouveau', [\App\Controller\TicketFormController::class, 'form']);
        $router->get('/tickets/@id:[0-9]+/modifier', [\App\Controller\TicketFormController::class, 'form']);
        $router->post('/tickets/@id:[0-9]+/modifier', [\App\Controller\TicketFormController::class, 'form']);

        $router->post('/tickets/@id:[0-9]+/statut', [
            TicketController::class, 'changerStatut'
        ]);

        $router->get('/tickets', [TicketController::class, 'index']);
        $router->get('/tickets/@id:[0-9]+', [
            TicketController::class, 'show'
        ]);

        
        $router->group('', function (Router $router) {

            $router->get('/corbeille', [TicketTrashController::class, 'index']);
            $router->get('/corbeille/commerce', [\App\Controller\CorbeilleCommercialeController::class, 'index']);
            $router->get('/corbeille/@module:clients|categories-commerciales|produits/@id:[0-9]+/purge', [\App\Controller\CorbeilleCommercialeController::class, 'purge']);
            $router->post('/corbeille/@module:clients|categories-commerciales|produits/@id:[0-9]+/purge', [\App\Controller\CorbeilleCommercialeController::class, 'purge']);
            $router->get('/journal-suppressions', [TicketTrashController::class, 'journal']);
            $router->get('/admin/journal', [\App\Controller\JournalAdminController::class, 'index']);
            $router->get('/tickets/@id:[0-9]+/@action:suppression|restauration|purge', [TicketTrashController::class, 'confirm']);
            $router->post('/tickets/@id:[0-9]+/@action:suppression|restauration|purge', [TicketTrashController::class, 'execute']);

            $router->get('/utilisateurs/@id:[0-9]+/role', [\App\Controller\GestionRolesController::class, 'role']);
            $router->post('/utilisateurs/@id:[0-9]+/role', [\App\Controller\GestionRolesController::class, 'role']);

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
