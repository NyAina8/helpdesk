-- Valeurs installées par les migrations SQLite, après schema.sql.
-- Les comptes, tickets et fiches commerciales de démonstration sont facultatifs.
PRAGMA foreign_keys = ON;
BEGIN IMMEDIATE;

INSERT INTO role (libelle) VALUES
    ('ADMIN'),
    ('EMPLOYE'),
    ('GESTIONNAIRE')
ON CONFLICT(libelle) DO NOTHING;

INSERT INTO categorie (libelle) VALUES
    ('Matériel'),
    ('Logiciel'),
    ('Réseau'),
    ('Sécurité'),
    ('Autre')
ON CONFLICT(libelle) DO NOTHING;

INSERT INTO statut (libelle) VALUES
    ('Ouvert'),
    ('En cours'),
    ('Résolu')
ON CONFLICT(libelle) DO NOTHING;

INSERT INTO priorite (libelle, niveau) VALUES
    ('Basse', 1),
    ('Moyenne', 2),
    ('Haute', 3),
    ('Critique', 4)
ON CONFLICT(libelle) DO NOTHING;

-- Exemples historiques ajoutés par la migration de la table posts.
WITH exemples(title, content) AS (
    VALUES ('Hello Flight', 'Your first post from the skeleton migration.'),
           ('Build something great', 'Inject SimplePdo, use ActiveRecord, render with Twig.')
)
INSERT INTO posts (title, content, created_at, updated_at)
SELECT e.title, e.content, datetime('now'), datetime('now')
FROM exemples e
WHERE NOT EXISTS (SELECT 1 FROM posts p WHERE p.title = e.title AND p.content = e.content);

COMMIT;
