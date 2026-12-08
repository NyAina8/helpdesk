<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Role;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\Feedback;
use App\Utils\GestionRoles;
use DomainException;
use flight\Engine;
use flight\Session;
use Twig\Environment;

final class GestionRolesController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Role $roles,
        private GestionRoles $gestion,
        private Config $config,
        private Csrf $csrf,
        private Feedback $feedback,
        private Environment $twig
    ) {}

    public function role(string $id): void
    {
        $auteur = (int) ($this->session->get('utilisateur')['id'] ?? 0);
        if (!$this->roles->estAdmin($auteur)) {
            $this->app->halt(403, 'Accès interdit.');
            return;
        }
        $identifiant = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($identifiant === false) {
            $this->app->notFound();
            return;
        }
        $page = $this->app->request()->query['page'];
        $suffixe = is_string($page) && ctype_digit($page) ? '?page=' . max(1, min(100000, (int) $page)) : '';
        try {
            $compte = $this->gestion->compte($identifiant);
            if ($this->app->request()->method === 'POST') {
                $data = $this->app->request()->data;
                if (!is_string($data['csrf_token']) || !$this->csrf->verifier($data['csrf_token'])) {
                    $this->app->halt(403, 'Requête non autorisée.');
                    return;
                }
                if ($data['confirmer'] !== '1' || !is_string($data['ancien']) || !is_string($data['role'])) {
                    throw new DomainException('Confirmez le changement de rôle.', 422);
                }
                if ($this->gestion->modifier($auteur, $identifiant, $data['ancien'], $data['role'])) {
                    if ($auteur === $identifiant) {
                        $this->session->regenerate(true);
                    }
                    $this->feedback->success('Rôle mis à jour.');
                }
                $this->app->redirect($this->config->baseUrl() . 'utilisateurs' . $suffixe, 303);
                return;
            }
            $this->app->response()->header('Cache-Control', 'no-store');
            $this->app->response()->write($this->twig->render('utilisateurs/role.twig', [
                'compte' => $compte,
                'id' => $identifiant,
                'retour_query' => $suffixe,
                'roles' => Role::ROLES,
                'csrf_token' => $this->csrf->token(),
            ]));
        } catch (DomainException $erreur) {
            $this->app->halt($erreur->getCode(), $erreur->getMessage());
        }
    }
}
