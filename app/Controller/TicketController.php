<?php

declare(strict_types=1);

namespace App\Controller;

use flight\Engine;
use flight\Session;
use App\Model\Ticket;
use App\Model\Role;

class TicketController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Ticket $ticket,
        private Role $role
    ) {}

    public function show(string $id): void
    {
        $user = $this->session->get('utilisateur');

        $ticket = $this->ticket->findById((int) $id);

        if ($ticket === null) {
            $this->app->notFound();
            return;
        }

        $estAdmin = $this->role->estAdmin((int) $user['id']);

        $estProprietaire =
            (int) $ticket['id_utilisateur'] === (int) $user['id'];

        if (!$estAdmin && !$estProprietaire) {
            $this->app->halt(403, 'Accès interdit.');
            return;
        }

        $this->app->render('tickets/show.php', [
            'ticket' => $ticket,
            'user' => $user,
            'estAdmin' => $estAdmin,
            'titre' => $ticket['titre'],
            'filAriane' => [
                ['nom' => 'Accueil', 'url' => '/'],
                ['nom' => 'Tickets', 'url' => '/tickets'],
                ['nom' => $ticket['titre']]
            ]
        ]);
    }
}