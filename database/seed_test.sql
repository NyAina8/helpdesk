PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

-- Compte employé
INSERT INTO utilisateur (
    nom, prenom, email, mot_de_passe,
    email_verifie, id_role
)
VALUES (
    'Rakoto',
    'Jean',
    'jean@example.com',
    '$2y$12$IPsaqEdihFVEGrLVPzo0muUk4Pypn3SXFqlBg0fmF7l60ld9EkpmS',
    1,
    (SELECT id_role FROM role WHERE libelle = 'EMPLOYE')
)
ON CONFLICT(email) DO NOTHING;

-- Compte administrateur
INSERT INTO utilisateur (
    nom, prenom, email, mot_de_passe,
    email_verifie, id_role
)
VALUES (
    'Admin',
    'Admin',
    'admin@example.com',
    '$2y$12$IPsaqEdihFVEGrLVPzo0muUk4Pypn3SXFqlBg0fmF7l60ld9EkpmS',
    1,
    (SELECT id_role FROM role WHERE libelle = 'ADMIN')
)
ON CONFLICT(email) DO NOTHING;

CREATE TEMP TRIGGER seed_historique_creation
AFTER INSERT ON main.ticket
BEGIN

    INSERT INTO historique_ticket (
        action,
        description,
        date_action,
        id_ticket
    )
    VALUES (
        'Création',
        'Création du ticket.',
        NEW.date_creation,
        NEW.id_ticket
    );

END;

-- Premier ticket de Jean
INSERT INTO ticket (
    titre, description, id_utilisateur,
    id_categorie, id_statut, id_priorite
)
SELECT
    'Problème de connexion',
    'Impossible de se connecter au réseau.',
    u.id_utilisateur,
    (SELECT id_categorie FROM categorie WHERE libelle = 'Réseau'),
    (SELECT id_statut FROM statut WHERE libelle = 'Ouvert'),
    (SELECT id_priorite FROM priorite WHERE libelle = 'Haute')
FROM utilisateur u
WHERE u.email = 'jean@example.com'
AND NOT EXISTS (
    SELECT 1 FROM ticket t
    WHERE t.id_utilisateur = u.id_utilisateur
    AND t.titre = 'Problème de connexion'
);

-- Premier ticket administrateur
INSERT INTO ticket (
    titre, description, id_utilisateur,
    id_categorie, id_statut, id_priorite
)
SELECT
    'Imprimante en panne',
    'Impossible d’imprimer un document.',
    u.id_utilisateur,
    (SELECT id_categorie FROM categorie WHERE libelle = 'Matériel'),
    (SELECT id_statut FROM statut WHERE libelle = 'Ouvert'),
    (SELECT id_priorite FROM priorite WHERE libelle = 'Moyenne')
FROM utilisateur u
WHERE u.email = 'admin@example.com'
AND NOT EXISTS (
    SELECT 1 FROM ticket t
    WHERE t.id_utilisateur = u.id_utilisateur
    AND t.titre = 'Imprimante en panne'
);

-- Génération de 24 tickets supplémentaires
WITH RECURSIVE numeros(n) AS (
    SELECT 1
    UNION ALL
    SELECT n + 1 FROM numeros WHERE n < 24
)
INSERT INTO ticket (
    titre,
    description,
    id_utilisateur,
    id_categorie,
    id_statut,
    id_priorite,
    date_creation
)
SELECT
    'Incident informatique ' || n,
    'Description du problème informatique numéro ' || n,
    u.id_utilisateur,

    (SELECT id_categorie FROM categorie
     WHERE libelle = CASE (n - 1) % 5
         WHEN 0 THEN 'Matériel'
         WHEN 1 THEN 'Logiciel'
         WHEN 2 THEN 'Réseau'
         WHEN 3 THEN 'Sécurité'
         WHEN 4 THEN 'Autre'
     END),

    (SELECT id_statut FROM statut
     WHERE libelle = CASE (n - 1) % 3
         WHEN 0 THEN 'Ouvert'
         WHEN 1 THEN 'En cours'
         WHEN 2 THEN 'Résolu'
     END),

    (SELECT id_priorite FROM priorite
     WHERE libelle = CASE (n - 1) % 4
         WHEN 0 THEN 'Basse'
         WHEN 1 THEN 'Moyenne'
         WHEN 2 THEN 'Haute'
         WHEN 3 THEN 'Critique'
     END),

    datetime('now', '-' || n || ' days')

FROM numeros
CROSS JOIN utilisateur u

WHERE u.email = 'jean@example.com'
AND NOT EXISTS (
    SELECT 1 FROM ticket t
    WHERE t.titre = 'Incident informatique ' || n
    AND t.id_utilisateur = u.id_utilisateur
);
DROP TRIGGER IF EXISTS temp.seed_historique_creation;
COMMIT;

