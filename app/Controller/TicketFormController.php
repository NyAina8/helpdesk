<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Role;
use App\Model\Ticket;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\Feedback;
use App\Utils\TicketEditor;
use flight\Engine;
use flight\Session;
use Twig\Environment;

class TicketFormController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Ticket $tickets,
        private Role $roles,
        private TicketEditor $editor,
        private Csrf $csrf,
        private Feedback $feedback,
        private Environment $twig,
        private Config $config,
        private \App\Utils\AssociationsCommerciales $associations
    ) {}

    private function input(string $key): string
    {
        $value = $this->app->request()->data[$key];
        return is_string($value) ? $value : '';
    }

    public function form(?string $id = null): void
    {
        $user = $this->session->get('utilisateur');
        $actor = (int) ($user['id'] ?? 0);
        if ($actor < 1) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return;
        }
        $admin = $this->roles->estAdmin($actor);
        $ticket = $id === null ? null : $this->tickets->findById((int) $id);
        if ($id !== null && $ticket === null) {
            $this->app->halt(404, 'Ticket introuvable.');
            return;
        }
        if ($ticket !== null && !$admin && ((int) $ticket['id_utilisateur'] !== $actor || $ticket['statut'] !== 'Ouvert')) {
            $this->app->halt(403, 'Vous pouvez modifier uniquement vos tickets ouverts.');
            return;
        }
        $context = [];
        foreach (['recherche', 'categorie', 'statut', 'priorite', 'tri', 'ordre', 'page', 'debut', 'fin', 'attention'] as $key) {
            $value = $this->app->request()->query[$key];
            if (is_string($value)) {
                $context[$key] = $value;
            }
        }
        $query = http_build_query($context);
        $post = $this->app->request()->method === 'POST';
        $values = $post ? [
            'id_client' => $this->input('id_client'), 'id_commande' => $this->input('id_commande'),
            'titre' => $this->input('titre'), 'description' => $this->input('description'),
            'id_categorie' => $this->input('id_categorie'), 'id_priorite' => $this->input('id_priorite'),
        ] : ($ticket ?? ['titre' => '', 'description' => '', 'id_categorie' => '', 'id_priorite' => 2]);
        $token = $post ? $this->input('submission_token') : bin2hex(random_bytes(32));
        $version = $post ? $this->input('version') : ($ticket === null ? '' : TicketEditor::version(
            (string) $ticket['titre'], (string) $ticket['description'], (int) $ticket['id_categorie'], (int) $ticket['id_priorite'], isset($ticket['id_client']) ? (int) $ticket['id_client'] : null, isset($ticket['id_commande']) ? (int) $ticket['id_commande'] : null
        ));
        $tokens = $this->session->get('ticket_forms');
        $tokens = is_array($tokens) ? array_filter($tokens, static fn ($expires): bool => is_int($expires) && $expires > time()) : [];
        $error = '';
        if (!$post) {
            $tokens[$token] = time() + 3600;
            $this->session->set('ticket_forms', array_slice($tokens, -20, null, true));
        } else {
            if (!$this->csrf->verifier($this->input('csrf_token'))) {
                $this->app->halt(403, 'Requête non autorisée.');
                return;
            }
            if (!isset($tokens[$token])) {
                $this->app->halt(409, 'Formulaire expiré. Rechargez la page.');
                return;
            }
            try {
                $liens = [];
                foreach (['id_client', 'id_commande'] as $champ) {
                    $brut = $this->input($champ);
                    $entier = filter_var($brut, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($brut !== '' && $entier === false) {
                        throw new \DomainException('Association commerciale invalide.', 422);
                    }
                    $liens[$champ] = $brut === '' ? null : (int) $entier;
                }
                $saved = $this->editor->save($actor, $id === null ? null : (int) $id,
                    $values['titre'], $values['description'], (int) filter_var($values['id_categorie'], FILTER_VALIDATE_INT), (int) filter_var($values['id_priorite'], FILTER_VALIDATE_INT), $token, $version, ['id_client' => $liens['id_client'], 'id_commande' => $liens['id_commande']]);
                $this->feedback->success($id === null ? 'Ticket créé.' : 'Ticket enregistré.');
                if ($this->app->request()->ajax ?? false) {
                    $this->app->response()->header('Cache-Control', 'no-store');
                    $this->app->json(['redirect' => $this->config->baseUrl() . 'tickets/' . $saved . ($query === '' ? '' : '?' . $query)]);
                } else {
                    $this->app->redirect($this->config->baseUrl() . 'tickets/' . $saved . ($query === '' ? '' : '?' . $query), 303);
                }
                return;
            } catch (\DomainException $exception) {
                $error = $exception->getMessage();
                $this->app->response()->status($exception->getCode());
            }
        }
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render('tickets/form.twig', [
            'clients' => $this->associations->clients(isset($ticket['id_client']) ? (int) $ticket['id_client'] : null),
            'commandes' => $this->associations->commandes($actor, isset($ticket['id_commande']) ? (int) $ticket['id_commande'] : null),
            'values' => $values, 'error' => $error, 'editing' => $id !== null,
            'categories' => $this->tickets->getCategories(), 'priorities' => $this->tickets->getPriorites(),
            'csrf_token' => $this->csrf->token(), 'submission_token' => $token, 'version' => $version,
            'cancel_url' => $this->config->baseUrl() . 'tickets' . ($id === null ? '' : '/' . $id) . ($query === '' ? '' : '?' . $query),
            'user' => $user, 'estAdmin' => $admin,
        ]));
    }
}
