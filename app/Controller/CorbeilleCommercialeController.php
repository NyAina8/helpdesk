<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\EntiteCommerciale;
use App\Model\Role;
use App\Utils\Config;
use App\Utils\CorbeilleCommerciale;
use App\Utils\Csrf;
use App\Utils\Feedback;
use DomainException;
use flight\Engine;
use flight\Session;
use Twig\Environment;

final class CorbeilleCommercialeController
{
    public function __construct(
        private Engine $app, private Session $session, private Role $roles,
        private CorbeilleCommerciale $corbeille, private Csrf $csrf,
        private Environment $twig, private Config $config, private Feedback $feedback
    ) {}

    private function acteur(): int
    {
        $utilisateur = $this->session->get('utilisateur');
        $acteur = is_array($utilisateur) ? (int) ($utilisateur['id'] ?? 0) : 0;
        if (!$this->roles->estAdmin($acteur)) {
            throw new DomainException('Action réservée aux administrateurs.', 403);
        }
        return $acteur;
    }

    public function index(): void
    {
        try {
            $page = filter_var($this->app->request()->query['page'], FILTER_VALIDATE_INT) ?: 1;
            $page = max(1, min(100000, $page));
            $lignes = $this->corbeille->liste($this->acteur(), $page);
            $this->render('commerce/corbeille.twig', ['lignes' => array_slice($lignes, 0, 20), 'page' => $page, 'suite' => count($lignes) > 20]);
        } catch (DomainException $erreur) {
            $this->app->halt($erreur->getCode(), $erreur->getMessage());
        }
    }

    public function purge(string $module, string $id): void
    {
        try {
            $acteur = $this->acteur();
            $entite = null;
            foreach (EntiteCommerciale::cases() as $candidate) {
                if ($candidate->route() === $module) {
                    $entite = $candidate;
                }
            }
            $identifiant = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($entite === null || $identifiant === false) {
                throw new DomainException('Fiche introuvable.', 404);
            }
            $fiche = $this->corbeille->fiche($acteur, $entite, $identifiant);
            $cle = 'purge_commerciale_' . $module . '_' . $id;
            if ($this->app->request()->method === 'POST') {
                $data = $this->app->request()->data;
                if (!is_string($data['csrf_token']) || !$this->csrf->verifier($data['csrf_token'])) {
                    throw new DomainException('Requête non autorisée.', 403);
                }
                $confirmation = $this->session->get($cle);
                if (!is_array($confirmation) || !is_string($data['confirmation'])
                    || !hash_equals((string) $confirmation['jeton'], $data['confirmation'])
                    || (int) $confirmation['expiration'] < time() || $data['numero'] !== $id) {
                    throw new DomainException('Confirmation invalide ou expirée.', 400);
                }
                $this->session->delete($cle);
                $this->corbeille->purger($acteur, $entite, $identifiant, (int) $confirmation['version']);
                $this->feedback->success('Fiche supprimée définitivement. Une trace est conservée dans le journal commercial.');
                $this->app->redirect($this->config->baseUrl() . 'corbeille/commerce', 303);
                return;
            }
            $jeton = bin2hex(random_bytes(32));
            $this->session->set($cle, ['jeton' => $jeton, 'version' => $fiche['version'], 'expiration' => time() + 900]);
            $this->render('commerce/purge.twig', ['fiche' => $fiche, 'module' => $module, 'id' => $id, 'jeton' => $jeton]);
        } catch (DomainException $erreur) {
            $this->app->halt($erreur->getCode(), $erreur->getMessage());
        }
    }

    /** @param array<string,mixed> $data */
    private function render(string $vue, array $data): void
    {
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render($vue, $data + ['csrf_token' => $this->csrf->token()]));
    }
}
