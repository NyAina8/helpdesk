<?php

declare(strict_types=1);

namespace App\Controller;

use flight\Engine;
use Twig\Environment;

class FeedbackController
{
    public function __construct(private Engine $app, private Environment $twig) {}

    public function unexpected(\Throwable $error): void
    {
        $reference = bin2hex(random_bytes(6));
        error_log('HelpDesk error ' . $reference . ': ' . get_class($error) . ' at ' . $error->getFile() . ':' . $error->getLine());
        $this->show(500, 'Une erreur a empêché d’afficher la réponse. Si vous veniez d’enregistrer une action, vérifiez son résultat avant de recommencer.', $reference);
    }

    public function show(int $status, string $message, string $reference = ''): void
    {
        try {
            $html = $this->twig->render('errors/feedback.twig', ['status' => $status, 'message' => $message, 'reference' => $reference]);
        } catch (\Throwable $renderError) {
            $html = '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Erreur</title><body><h1>Erreur</h1><p role="alert">Impossible d’afficher la réponse. Vérifiez le résultat de votre action avant de recommencer.</p></body></html>';
        }
        $response = $this->app->response();
        $response->clearBody();
        $response->status($status);
        $response->header('Content-Type', 'text/html; charset=utf-8');
        $response->header('Cache-Control', 'no-store');
        $response->write($html);
    }
}
