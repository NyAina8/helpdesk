<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Feedback;

use App\Model\Role;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\TicketTrash;
use flight\Engine;
use flight\Session;
use Twig\Environment;

class TicketTrashController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Role $role,
        private TicketTrash $trash,
        private Environment $twig,
        private Csrf $csrf,
        private Config $config,
        private Feedback $feedback
    ) {}

    private function admin(): ?int
    {
        $user = $this->session->get('utilisateur');
        $id = is_array($user) ? (int) ($user['id'] ?? 0) : 0;
        if (!$this->role->estAdmin($id)) {
            $this->app->halt(403, 'Action réservée aux administrateurs.');
            return null;
        }
        return $id;
    }

    /** @param array<string,mixed> $data */
    private function render(string $template, array $data): void
    {
        // Existing pages still use native PHP views; new pages use the injected Twig renderer.
        $data['csrf_token'] = $this->csrf->token();
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render($template, $data));
    }

    public function index(): void
    {
        if ($this->admin() === null) {
            return;
        }
        $page = $this->page();
        $rows = $this->trash->listing($page);
        $this->render('tickets/trash.twig', [
            'tickets' => array_slice($rows, 0, 20), 'page' => $page, 'has_next' => count($rows) > 20,
        ]);
    }

    public function journal(): void
    {
        if ($this->admin() === null) {
            return;
        }
        $page = $this->page();
        $rows = $this->trash->journal($page);
        $this->render('tickets/deletion_journal.twig', [
            'events' => array_slice($rows, 0, 20), 'page' => $page, 'has_next' => count($rows) > 20,
        ]);
    }

    private function page(): int
    {
        $value = $this->app->request()->query['page'];
        return is_string($value) && ctype_digit($value) ? max(1, min(100000, (int) $value)) : 1;
    }

    public function confirm(string $id, string $action): void
    {
        if ($this->admin() === null) {
            return;
        }
        $ticketId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ticket = $ticketId === false ? null : $this->trash->find($ticketId);
        if ($ticket === null || !in_array($action, ['suppression', 'restauration', 'purge'], true)) {
            $this->app->halt(404, 'Ticket ou action introuvable.');
            return;
        }
        if ($action === 'suppression' ? $ticket['reference'] !== null : $ticket['reference'] === null) {
            $this->app->halt(409, 'Cette action ne correspond plus à l’état du ticket.');
            return;
        }
        $confirmation = bin2hex(random_bytes(32));
        $this->session->set('ticket_action_' . $id . '_' . $action, [
            'token' => $confirmation, 'reference' => $ticket['reference'], 'expires' => time() + 900,
        ]);
        $this->render('tickets/confirm_deletion.twig', [
            'ticket' => $ticket, 'action' => $action, 'confirmation' => $confirmation, 'return_query' => $this->returnQuery(),
        ]);
    }

    public function execute(string $id, string $action): void
    {
        $actor = $this->admin();
        if ($actor === null) {
            return;
        }
        $data = $this->app->request()->data;
        if (!is_string($data['csrf_token']) || !$this->csrf->verifier($data['csrf_token'])) {
            $this->app->halt(403, 'Requête non autorisée.');
            return;
        }
        $ticketId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($ticketId === false || !in_array($action, ['suppression', 'restauration', 'purge'], true)) {
            $this->app->halt(404, 'Ticket ou action introuvable.');
            return;
        }
        $key = 'ticket_action_' . $id . '_' . $action;
        $saved = $this->session->get($key);
        if (!is_array($saved) || !is_string($saved['token'] ?? null)
            || !is_string($data['confirmation']) || !hash_equals($saved['token'], $data['confirmation'])
            || (int) ($saved['expires'] ?? 0) < time()
            || ($action === 'purge' && $data['ticket_number'] !== $id)) {
            $this->app->halt(400, 'Confirmation invalide ou expirée. Revenez à la page de confirmation.');
            return;
        }
        $this->session->delete($key);
        try {
            $reference = $saved['reference'] ?? null;
            $this->trash->apply($ticketId, $actor, $action, is_string($reference) ? $reference : null);
        } catch (\DomainException $error) {
            $this->app->halt($error->getCode(), $error->getMessage());
            return;
        } catch (\PDOException $error) {
            if (((int) ($error->errorInfo[1] ?? 0) & 255) === 19) {
                $this->app->halt(409, 'Suppression impossible : des données liées protègent ce ticket. Aucune donnée n’a été supprimée.');
                return;
            }
            throw $error;
        }
        $messages = [
            'suppression' => 'Ticket mis à la corbeille.',
            'restauration' => 'Ticket restauré avec son historique.',
            'purge' => 'Ticket supprimé définitivement. Une trace est conservée dans le journal.',
        ];
        $this->feedback->success($messages[$action]);
        $target = $action === 'restauration' ? 'tickets/' . $ticketId : 'corbeille';
        $suffix = $action === 'purge' ? $this->returnQuery() : '';
        $this->app->redirect($this->config->baseUrl() . $target . $suffix, 303);
    }
    private function returnQuery(): string
    {
        $context = [];
        foreach (['recherche', 'categorie', 'statut', 'priorite', 'tri', 'ordre', 'page', 'debut', 'fin', 'attention'] as $key) {
            $value = $this->app->request()->query[$key];
            if (is_string($value)) {
                $context[$key] = $value;
            }
        }
        return $context === [] ? '' : '?' . http_build_query($context);
    }
}
