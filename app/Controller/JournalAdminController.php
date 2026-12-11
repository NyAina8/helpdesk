<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\JournalActionsSensibles;
use App\Utils\Csrf;
use DomainException;
use flight\Engine;
use Twig\Environment;

class JournalAdminController
{
    public function __construct(
        private Engine $app,
        private JournalActionsSensibles $journal,
        private Environment $twig,
        private Csrf $csrf
    ) {}

    public function index(): void
    {
        try {
            $filtres = [];
            foreach (['action', 'utilisateur', 'date', 'page'] as $nom) {
                $valeur = $this->app->request()->query[$nom] ?? '';
                if (!is_string($valeur)) {
                    throw new DomainException('Filtres invalides.', 400);
                }
                $filtres[$nom] = $valeur;
            }
            $utilisateur = $filtres['utilisateur'] === '' ? null : $this->entierPositif($filtres['utilisateur']);
            $page = $filtres['page'] === '' ? 1 : $this->entierPositif($filtres['page']);
            $resultat = $this->journal->liste($filtres['action'], $utilisateur, $filtres['date'], $page);
        } catch (DomainException $erreur) {
            $this->app->halt($erreur->getCode(), $erreur->getMessage());
            return;
        }

        unset($filtres['page']);
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render('admin/journal.twig', $resultat + [
            'filtres' => $filtres, 'actions' => JournalActionsSensibles::ACTIONS, 'csrf_token' => $this->csrf->token(),
        ]));
    }

    private function entierPositif(string $valeur): int
    {
        $entier = filter_var($valeur, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($entier === false) {
            throw new DomainException('Filtres invalides.', 400);
        }
        return $entier;
    }
}
