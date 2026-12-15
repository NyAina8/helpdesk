<?php

/**
 * Services + Dice DI wiring.
 *
 * Bootstrap (web) provides:
 *   @var \flight\Engine $app
 *   @var \App\Utils\Config      $config
 *   @var string                 $projectRoot
 *   @var string                 $ds
 *   @var string                 $nonce
 *
 * Runway 1.x also requires this file after loading config.php, with $config as
 * the raw array and no $app. Skip full wiring in that CLI context.
 */

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use Dice\Dice;
use flight\database\SimplePdo;
use flight\debug\tracy\TracyExtensionLoader;
use flight\Engine;
use flight\Session;
use Tracy\Debugger;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

// Runway loads config.php then services.php for config:get/set. No Engine yet.
if (!isset($app) || !($app instanceof Engine) || !($config instanceof Config)) {
    return;
}

// ---------------------------------------------------------------------------
// Tracy
// ---------------------------------------------------------------------------
$logDir = $projectRoot . $ds . 'app' . $ds . 'log';
if (!is_dir($logDir)) {
    mkdir($logDir, 0775, true);
}

if ($config->isDebug()) {
    Debugger::enable(Debugger::Development);
} else {
    Debugger::enable(Debugger::Production);
}
Debugger::$logDirectory = $logDir;
Debugger::$strictMode = true;

if (Debugger::$showBar === true && PHP_SAPI !== 'cli' && class_exists(TracyExtensionLoader::class)) {
    new TracyExtensionLoader($app);
}


$db = null;
if (DatabaseFactory::isEnabled($config)) {
    $db = DatabaseFactory::create($config);
    
    $app->map('db', function () use ($db) {
        return $db;
    });
}


$viewsPath = $projectRoot . $ds . 'app' . $ds . 'views';
$cachePath = $config->get('views.cache_path');
$twigCache = is_string($cachePath) && $cachePath !== '' ? $cachePath : $projectRoot . $ds . 'app' . $ds . 'cache' . $ds . 'twig';
if (!is_dir($twigCache)) {
    mkdir($twigCache, 0775, true);
}

$loader = new FilesystemLoader($viewsPath);
$twig = new Environment($loader, [
    'cache' => $config->isDebug() ? false : $twigCache,
    'debug' => $config->isDebug(),
    'auto_reload' => $config->isDebug(),
]);

$twig->addGlobal('csp_nonce', $nonce);
$twig->addGlobal('app_env', $config->env());

$twig->addGlobal('base_url', $config->baseUrl());


$sessionOptions = [
    'prefix' => (string) $config->get('session.prefix', 'flight_sess_'),
    'auto_commit' => true,
];
$savePath = $config->get('session.save_path');
if ($savePath !== null && $savePath !== '') {
    $sessionOptions['save_path'] = (string) $savePath;
}
// Defer session start on CLI
if (PHP_SAPI === 'cli') {
    $sessionOptions['start_session'] = false;
}
$session = new Session($sessionOptions);

$translator = new \App\Utils\Translator($db instanceof SimplePdo ? new \App\Utils\Profile($db) : null, $session);
$language = $app->request()->query['lang'];
if (in_array($language, ['fr', 'en'], true)) {
    $session->set('guest_language', $language);
}
$translator->setLanguage((string) $session->get('guest_language'));
$twig->addExtension($translator);
$twig->addGlobal('translator', $translator);
$app->view()->set('translate', [$translator, 'text']);
$app->view()->set('translator', $translator);

$feedback = new \App\Utils\Feedback($session);
$twig->addGlobal('feedback', $feedback);
$notifications = $db instanceof SimplePdo ? new \App\Utils\Notifications($db) : null;
$user = $session->get('utilisateur');
$unread = $notifications !== null && is_array($user) ? $notifications->unread((int) $user['id']) : 0;
$twig->addGlobal('unread_notifications', $unread);
$roleCourant = $db instanceof SimplePdo && is_array($user) ? (new \App\Model\Role($db))->nom((int) $user['id']) : null;
$twig->addGlobal('current_admin', $roleCourant === 'ADMIN');
$twig->addGlobal('current_manager', in_array($roleCourant, ['ADMIN', 'GESTIONNAIRE'], true));
$app->view()->set('role_courant', $roleCourant);
$app->view()->set('unread_notifications', $unread);

$app->before('render', function () use ($app, $twig) {
    $app->response()->header('Cache-Control', 'no-store');
    $app->view()->set('feedback_html', $twig->render('partials/feedback.twig'));
});
$app->view()->set('csp_nonce', $nonce);
$app->view()->set('base_url', $config->baseUrl());
$app->view()->set('feedback_script_url', $config->baseUrl() . 'js/feedback.js');
$app->view()->set('search_script_url', $config->baseUrl() . 'js/search.js');
$errorPages = new \App\Controller\FeedbackController($app, $twig);
$reponse = new \App\Utils\Reponse($app);
$app->map('error', function (\Throwable $error) use ($errorPages, $app, $reponse): void {
    if (\App\Utils\Reponse::estApi($app->request()->url)) {
        error_log('HelpDesk API error: ' . get_class($error) . ' at ' . $error->getFile() . ':' . $error->getLine());
        $reponse->erreur(500);
    } else {
        $errorPages->unexpected($error);
    }
    $app->response()->send();
});
$app->map('halt', function (int $code = 200, string $message = '', bool $actuallyExit = true) use ($errorPages, $app, $reponse): void {
    if ($code >= 400 && \App\Utils\Reponse::estApi($app->request()->url)) {
        $reponse->erreur($code);
    } elseif ($code >= 400) {
        $errorPages->show($code, $message);
    } else {
        $app->response()->clearBody();
        $app->response()->status($code);
        $app->response()->write($message);
    }
    $app->response()->send();
    if ($actuallyExit) {
        exit;
    }
});


$container = new Dice();


$substitutions = [
    Engine::class => $app,
    Config::class => $config,
    Environment::class => $twig,
    Session::class => $session,
    \App\Utils\Feedback::class => $feedback,
    \App\Utils\Translator::class => $translator,
];

if ($db instanceof SimplePdo) {
    $substitutions[SimplePdo::class] = $db;
}

$container = $container->addRule('*', [
    'substitutions' => $substitutions,
]);


$container = $container->addRule(Config::class, ['shared' => true]);
$container = $container->addRule(Environment::class, ['shared' => true]);
$container = $container->addRule(Session::class, ['shared' => true]);
$container = $container->addRule(\App\Utils\Feedback::class, ['shared' => true]);
$container = $container->addRule(\App\Utils\Profile::class, ['shared' => true]);
if ($db instanceof SimplePdo) {
    $container = $container->addRule(SimplePdo::class, ['shared' => true]);
}

foreach ([\App\Utils\CorbeilleCommerciale::class, \App\Utils\Commandes::class, \App\Utils\TransactionSqlite::class, \App\Utils\AssociationsCommerciales::class, \App\Utils\DashboardCommercial::class] as $service) {
    $container = $container->addRule($service, ['shared' => true]);
}

$app->registerContainerHandler(function ($class, $params) use ($container) {
    return $container->create($class, $params);
});


$app->map('make', function ($class, $params = []) use ($container) {
    return $container->create($class, $params);
});

/** @var \App\Utils\Csrf $csrf */
$csrf = $container->create(\App\Utils\Csrf::class);
$app->view()->set('csrf_token', $csrf->token());
