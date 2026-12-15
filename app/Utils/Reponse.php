<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Engine;

final class Reponse
{
    public function __construct(private Engine $app) {}

    public static function estApi(string $url): bool
    {
        $chemin = explode('?', $url, 2)[0];
        return $chemin === '/api' || str_starts_with($chemin, '/api/');
    }

    public function succes(mixed $donnees, int $statut = 200): void
    {
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->json($donnees, $statut);
    }

    public function erreur(int $statut, ?string $message = null): void
    {
        $message ??= match ($statut) {
            400 => 'Requête invalide.',
            401 => 'Authentification requise.',
            403 => 'Accès interdit.',
            404 => 'Route introuvable.',
            405 => 'Méthode non autorisée.',
            422 => 'Données invalides.',
            default => $statut >= 500 ? 'Erreur interne.' : 'Requête refusée.',
        };
        $this->app->response()->clearBody();
        $this->succes(['erreur' => $message], $statut);
    }

    public function sansContenu(): void
    {
        $response = $this->app->response();
        $response->clearBody();
        $response->status(204);
        $response->header('Cache-Control', 'no-store');
    }
}
