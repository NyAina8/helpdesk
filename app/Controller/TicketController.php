<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Feedback;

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
        private Role $role,
        private Feedback $feedback,
        private \App\Utils\AssociationsCommerciales $associations
    ) {}

    private function get(string $nom, string $defaut = ''): string
    {
        $valeur = $this->app->request()->query[$nom] ?? $defaut;

        return is_string($valeur) ? $valeur : $defaut;
    }

    /** @param list<array<string,mixed>> $elements */
    private function validerFiltre(
        string $nom,
        array $elements,
        string $cle
    ): int {
        $valeur = $this->get($nom, '0');

        $id = filter_var(
            $valeur,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($id === false) {
            return 0;
        }

        foreach ($elements as $element) {
            if ((int) $element[$cle] === $id) {
                return $id;
            }
        }

        return 0;
    }

    /** @return array<string,mixed> */
    private function parametresListe(): array
    {
        $tri = $this->get('tri', 'date');

        if (!in_array($tri, [
            'id', 'titre', 'categorie', 'statut',
            'priorite', 'date', 'demandeur'
        ], true)) {
            $tri = 'date';
        }

        $period = [];
        if ($this->get('debut') !== '' || $this->get('fin') !== '') {
            $period = \App\Utils\TicketPeriod::parse($this->get('debut'), $this->get('fin'));
        }
        return array_merge($period, [
            'attention' => $this->get('attention') === '1' ? '1' : '',
            'recherche' => trim($this->get('recherche')),

            'categorie' => $this->validerFiltre(
                'categorie',
                $this->ticket->getCategories(),
                'id_categorie'
            ),

            'statut' => $this->validerFiltre(
                'statut',
                $this->ticket->getStatuts(),
                'id_statut'
            ),

            'priorite' => $this->validerFiltre(
                'priorite',
                $this->ticket->getPriorites(),
                'id_priorite'
            ),

            'tri' => $tri,

            'ordre' => $this->get('ordre') === 'asc'
                ? 'asc' : 'desc',

            'page' => max(1, (int) $this->get('page', '1'))
        ]);
    }

    public function index(): void
    {
        $user = $this->session->get('utilisateur');
        $idUtilisateur = (int) $user['id'];

        $estAdmin = $this->role->estAdmin($idUtilisateur);
        $vueGlobale = $estAdmin || $this->role->estGestionnaire($idUtilisateur);

        try {
            $parametres = $this->parametresListe();
        } catch (\InvalidArgumentException $error) {
            $this->app->halt(400, $error->getMessage());
            return;
        }

        $limite = 5;

        $total = $this->ticket->compter(
            $idUtilisateur,
            $vueGlobale,
            $parametres
        );

        $nombrePages = max(1, (int) ceil($total / $limite));

        $page = min($parametres['page'], $nombrePages);

        $parametres['page'] = $page;

        $offset = ($page - 1) * $limite;

        $tickets = $this->ticket->lister(
            $idUtilisateur,
            $vueGlobale,
            $parametres,
            $parametres['tri'],
            $parametres['ordre'],
            $limite,
            $offset
        );

        $this->app->render('tickets/index.php', [
            'user' => $user,
            'estAdmin' => $estAdmin,
            'vueGlobale' => $vueGlobale,
            'titre' => 'Tickets',
            'tickets' => $tickets,
            'categories' => $this->ticket->getCategories(),
            'statuts' => $this->ticket->getStatuts(),
            'priorites' => $this->ticket->getPriorites(),
            'parametres' => $parametres,
            'page' => $page,
            'nombrePages' => $nombrePages,
            'total' => $total,
            'limite' => $limite,
            'filAriane' => [
                ['nom' => 'Accueil', 'url' => '/'],
                ['nom' => 'Tickets']
            ]
        ]);
    }

    public function show(string $id): void
    {
        $user = $this->session->get('utilisateur');

        $idTicket = filter_var(
            $id,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($idTicket === false) {
            $this->app->notFound();
            return;
        }

        $ticket = $this->ticket->findById($idTicket);

        if ($ticket === null) {
            $this->app->notFound();
            return;
        }

        $estAdmin = $this->role->estAdmin((int) $user['id']);
        $peutChangerStatut = $estAdmin || $this->role->estGestionnaire((int) $user['id']);

        $estProprietaire =
            (int) $ticket['id_utilisateur'] === (int) $user['id'];

        if (!$peutChangerStatut && !$estProprietaire) {
            $this->app->halt(403, 'Accès interdit.');
            return;
        }

        $historique = $this->ticket->getHistorique($idTicket);

        try {
            $parametres = $this->parametresListe();
        } catch (\InvalidArgumentException $error) {
            $this->app->halt(400, $error->getMessage());
            return;
        }

        $query = http_build_query($parametres);

        $urlRetour = '/tickets?' . $query;

        $urlDetail = '/tickets/' . $idTicket;

        $this->app->render('tickets/show.php', [
            'ticket' => $ticket,
            'historique' => $historique,
            'liens_commerciaux' => $this->associations->visibles((int) $user['id'], $ticket),
            'user' => $user,
            'estAdmin' => $estAdmin,
            'peutChangerStatut' => $peutChangerStatut,
            'peutModifierTicket' => $estAdmin || ($estProprietaire && $ticket['statut'] === 'Ouvert'),
            'statuts' => $peutChangerStatut
                ? $this->ticket->getStatuts()
                : [],
            'titre' => $ticket['titre'],
            'urlRetour' => $urlRetour,
            'urlDetail' => $urlDetail,
            'query' => $query,
            'filAriane' => [
                ['nom' => 'Accueil', 'url' => '/'],
                ['nom' => 'Tickets', 'url' => $urlRetour],
                ['nom' => $ticket['titre']]
            ]
        ]);
    }

    public function changerStatut(string $id): void
    {
        $user = $this->session->get('utilisateur');

        if (!$user || (!$this->role->estAdmin((int) $user['id']) && !$this->role->estGestionnaire((int) $user['id']))) {
            $this->app->halt(403, 'Accès interdit.');
            return;
        }

        $idTicket = filter_var(
            $id,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($idTicket === false
            || $this->ticket->findById($idTicket) === null) {
            $this->app->notFound();
            return;
        }

        try {
            $parametres = $this->parametresListe();
        } catch (\InvalidArgumentException $error) {
            $this->app->halt(400, $error->getMessage());
            return;
        }

        $valeur = $this->app->request()->data['id_statut'] ?? null;

        $idStatut = is_string($valeur)
            ? filter_var(
                $valeur,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            )
            : false;

        if ($idStatut === false) {
            $this->app->halt(400, 'Statut invalide.');
            return;
        }

        try {

            $resultat = $this->ticket->changerStatut(
                $idTicket,
                $idStatut,
                (int) $user['id']
            );

        } catch (\DomainException $e) {
            $this->app->halt($e->getCode(), $e->getMessage());
            return;
        } catch (\PDOException $e) {

            $code = (int) ($e->errorInfo[1] ?? 0);

            if (in_array($code & 255, [5, 6], true)) {

                $this->app->response()->header(
                    'Retry-After',
                    '2'
                );

                $this->app->halt(
                    503,
                    'La base de données est momentanément occupée. '
                    . 'Veuillez réessayer.'
                );

                return;
            }

            throw $e;
        }

        if (!$resultat) {
            $this->app->halt(
                400,
                'Changement de statut impossible.'
            );
            return;
        }

        $query = http_build_query($parametres);
        $this->feedback->success('Statut du ticket enregistré.');

        $this->app->redirect(
            '/tickets/' . $idTicket . '?' . $query, 303
        );
    }

}