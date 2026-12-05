PRAGMA foreign_keys = ON;

-- Roles
INSERT INTO role (libelle) VALUES
('ADMIN'),
('EMPLOYE');

-- Categories
INSERT INTO categorie (libelle) VALUES
('Matériel'),
('Logiciel'),
('Réseau'),
('Sécurité'),
('Autre');

-- Statuts
INSERT INTO statut (libelle) VALUES
('Ouvert'),
('En cours'),
('Résolu');

-- Priorites
INSERT INTO priorite (libelle, niveau) VALUES
('Basse', 1),
('Moyenne', 2),
('Haute', 3),
('Critique', 4);