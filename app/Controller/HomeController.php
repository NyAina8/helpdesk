<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Role;
use App\Model\Ticket;
use App\Utils\Csrf;
use App\Utils\Profile;
use App\Utils\TicketPeriod;
use flight\Engine;
use flight\Session;
use Twig\Environment;

class HomeController
{
    public function __construct(
        private Engine $app,
        private Session $session,
        private Role $role,
        private Ticket $ticket,
        private Environment $twig,
        private Csrf $csrf,
        private Profile $profiles,
        private \App\Utils\DashboardCommercial $commerce
    ) {}

    public function index(): void
    {
        $user = $this->session->get('utilisateur');
        if (!$user) {
            $this->app->redirect('/login');
            return;
        }
        try {
            $query = $this->app->request()->query;
            $period = TicketPeriod::parse($query['debut'], $query['fin']);
        } catch (\InvalidArgumentException $error) {
            $this->app->halt(400, $error->getMessage());
            return;
        }
        $admin = $this->role->estAdmin((int) $user['id']);
        $vueGlobale = $admin || $this->role->estGestionnaire((int) $user['id']);
        $rows = $this->ticket->dashboard((int) $user['id'], $vueGlobale, $period);
        $total = $resolved = $attention = 0;
        $statuses = $priorities = [];
        foreach ($rows as $row) {
            $count = (int) $row['total'];
            $total += $count;
            $done = $row['statut'] === 'Résolu';
            $resolved += $done ? $count : 0;
            $attention += !$done && (int) $row['niveau'] >= 3 ? $count : 0;
            $status = (int) $row['id_statut'];
            $priority = (int) $row['id_priorite'];
            $statuses[$status] = [
                'label' => $row['statut'],
                'total' => ($statuses[$status]['total'] ?? 0) + $count,
                'query' => http_build_query(array_merge($period, ['statut' => $status])),
            ];
            $priorities[$priority] = [
                'label' => $row['priorite'],
                'total' => ($priorities[$priority]['total'] ?? 0) + $count,
                'query' => http_build_query(array_merge($period, ['priorite' => $priority])),
            ];
        }
        ksort($priorities);
        $this->app->response()->header('Cache-Control', 'no-store');
        $this->app->response()->write($this->twig->render('dashboard.twig', [
            'commerce' => $this->commerce->indicateurs((int) $user['id'], $period),
            'user' => $user, 'estAdmin' => $admin, 'vue_globale' => $vueGlobale, 'period' => $period,
            'total' => $total, 'resolved' => $resolved, 'active' => $total - $resolved,
            'notifications' => (bool) $this->profiles->get((int) $user['id'])['notifications'],
            'attention' => $attention, 'statuses' => $statuses, 'priorities' => $priorities,
            'listQuery' => http_build_query($period),
            'alertQuery' => http_build_query(array_merge($period, ['attention' => '1'])),
            'updated' => date('Y-m-d H:i:s T'), 'csrf_token' => $this->csrf->token(),
        ]));
    }
}
