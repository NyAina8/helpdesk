<?php

declare(strict_types=1);

namespace App\Controller;

use flight\Engine;
use flight\Session;
use flight\database\SimplePdo;

class UtilisateurController
{
    public function __construct(
        private Engine $app,
        private SimplePdo $db,
        private Session $session,
        private \App\Utils\Config $config
    ) {}

    public function index(): void
    {
        $limite = 20;
        $valeur = $this->app->request()->query['page'];
        $page = is_string($valeur) && ctype_digit($valeur) ? max(1, min(100000, (int) $valeur)) : 1;
        $total = (int) $this->db->fetchField('SELECT COUNT(*) FROM utilisateur');
        $nombrePages = max(1, (int) ceil($total / $limite));
        $page = min($page, $nombrePages);
        $sql = "SELECT u.id_utilisateur,
                       u.nom,
                       u.prenom,
                       u.email,
                       r.libelle AS role
                FROM utilisateur u
                JOIN role r ON r.id_role = u.id_role
                ORDER BY u.nom, u.prenom, u.id_utilisateur
                LIMIT :limite OFFSET :offset";

        $statement = $this->db->prepare($sql);
        $statement->bindValue(':limite', $limite, \PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $limite, \PDO::PARAM_INT);
        $statement->execute();
        $utilisateurs = $statement->fetchAll();

        $this->app->render('utilisateurs/index.php', [
            'utilisateurs' => $utilisateurs,
            'page' => $page, 'nombrePages' => $nombrePages, 'total' => $total,
            'urlListe' => $this->config->baseUrl() . 'utilisateurs',
            'user' => $this->session->get('utilisateur'),
            'estAdmin' => true,
            'titre' => 'Utilisateurs',
            'filAriane' => [
                ['nom' => 'Accueil', 'url' => '/'],
                ['nom' => 'Utilisateurs']
            ]
        ]);
    }
}