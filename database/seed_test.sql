
INSERT INTO utilisateur (
    nom,
    prenom,
    email,
    mot_de_passe,
    email_verifie,
    id_role
) VALUES (
    'Rakoto',
    'Jean',
    'jean@example.com',
    '$2y$10$928YBBHF.E0ztm9NtcqB0uJdADW7uRbVYdiAIysqgoKN0lTRTqzxa',
    1,
    (SELECT id_role FROM role WHERE libelle = 'EMPLOYE')
);

UPDATE utilisateur
SET id_role = (
    SELECT id_role FROM role WHERE libelle = 'ADMIN'
)
WHERE email = 'admin@example.com';

INSERT INTO ticket (
    titre, description,
    id_utilisateur, id_categorie,
    id_statut, id_priorite
) VALUES (
    'Problème de connexion',
    'Impossible de se connecter au Wi-Fi.',
    (SELECT id_utilisateur FROM utilisateur
     WHERE email = 'jean@example.com'),
    (SELECT id_categorie FROM categorie
     WHERE libelle = 'Réseau'),
    (SELECT id_statut FROM statut
     WHERE libelle = 'Ouvert'),
    (SELECT id_priorite FROM priorite
     WHERE libelle = 'Haute')
);

INSERT INTO ticket (
    titre, description,
    id_utilisateur, id_categorie,
    id_statut, id_priorite
) VALUES (
    'Imprimante en panne',
    'Impossible de lancer une impression.',
    (SELECT id_utilisateur FROM utilisateur
     WHERE email = 'admin@example.com'),
    (SELECT id_categorie FROM categorie
     WHERE libelle = 'Matériel'),
    (SELECT id_statut FROM statut
     WHERE libelle = 'Ouvert'),
    (SELECT id_priorite FROM priorite
     WHERE libelle = 'Moyenne')
);