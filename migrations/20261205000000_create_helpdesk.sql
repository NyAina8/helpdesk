-- Initialize the SQLite HelpDesk schema without replacing existing data.
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS role (
    id_role INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS categorie (
    id_categorie INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS statut (
    id_statut INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS priorite (
    id_priorite INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE,
    niveau INTEGER NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS utilisateur (
    id_utilisateur INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    prenom TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    mot_de_passe TEXT NOT NULL,
    email_verifie INTEGER NOT NULL DEFAULT 0
        CHECK (email_verifie IN (0, 1)),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_role INTEGER NOT NULL,
    FOREIGN KEY (id_role) REFERENCES role(id_role)
);

CREATE TABLE IF NOT EXISTS ticket (
    id_ticket INTEGER PRIMARY KEY AUTOINCREMENT,
    titre TEXT NOT NULL,
    description TEXT NOT NULL,
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_utilisateur INTEGER NOT NULL,
    id_categorie INTEGER NOT NULL,
    id_statut INTEGER NOT NULL,
    id_priorite INTEGER NOT NULL,
    FOREIGN KEY (id_utilisateur) REFERENCES utilisateur(id_utilisateur),
    FOREIGN KEY (id_categorie) REFERENCES categorie(id_categorie),
    FOREIGN KEY (id_statut) REFERENCES statut(id_statut),
    FOREIGN KEY (id_priorite) REFERENCES priorite(id_priorite)
);

CREATE TABLE IF NOT EXISTS historique_ticket (
    id_historique INTEGER PRIMARY KEY AUTOINCREMENT,
    action TEXT NOT NULL,
    description TEXT,
    date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_ticket INTEGER NOT NULL,
    FOREIGN KEY (id_ticket) REFERENCES ticket(id_ticket)
);

CREATE TABLE IF NOT EXISTS tentative_connexion (
    id_tentative INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    date_tentative INTEGER NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_tentative_email_date
ON tentative_connexion(email, date_tentative);

CREATE TABLE IF NOT EXISTS verification_email (
    id_verification INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur INTEGER NOT NULL UNIQUE,
    token TEXT NOT NULL UNIQUE,
    date_expiration INTEGER NOT NULL,
    FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateur(id_utilisateur)
        ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS reinitialisation_mot_de_passe (
    id_reinitialisation INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur INTEGER NOT NULL UNIQUE,
    token TEXT NOT NULL UNIQUE,
    date_expiration INTEGER NOT NULL,
    FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateur(id_utilisateur)
        ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_historique_ticket_date
ON historique_ticket (
    id_ticket,
    date_action DESC,
    id_historique DESC
);

-- Reference values only; demo accounts remain an explicit local setup step.
PRAGMA foreign_keys = ON;

-- Roles
INSERT OR IGNORE INTO role (libelle) VALUES
('ADMIN'),
('EMPLOYE');

-- Categories
INSERT OR IGNORE INTO categorie (libelle) VALUES
('Matériel'),
('Logiciel'),
('Réseau'),
('Sécurité'),
('Autre');

-- Statuts
INSERT OR IGNORE INTO statut (libelle) VALUES
('Ouvert'),
('En cours'),
('Résolu');

-- Priorites
INSERT OR IGNORE INTO priorite (libelle, niveau) VALUES
('Basse', 1),
('Moyenne', 2),
('Haute', 3),
('Critique', 4);

