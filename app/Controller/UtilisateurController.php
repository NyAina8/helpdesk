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
        private Session $session
    ) {}

    public function index(): void
    {
        $sql = "SELECT u.id_utilisateur,
                       u.nom,
                       u.prenom,
                       u.email,
                       r.libelle AS role
                FROM utilisateur u
                JOIN role r ON r.id_role = u.id_role
                ORDER BY u.nom, u.prenom";

        $statement = $this->db->prepare($sql);
        $statement->execute();
        $utilisateurs = $statement->fetchAll();

        $this->app->render('utilisateurs/index.php', [
            'utilisateurs' => $utilisateurs,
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