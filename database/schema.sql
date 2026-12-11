-- Instantané des migrations SQLite pour une base neuve. Charger ensuite seed.sql.
-- Pour mettre à jour une base existante, utiliser php runway migrate.
PRAGMA foreign_keys = ON;
BEGIN IMMEDIATE;

CREATE TABLE _migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                applied_at TEXT NOT NULL
            );

CREATE TABLE posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    content TEXT,
    created_at TEXT,
    updated_at TEXT
);

CREATE TABLE role (
    id_role INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE categorie (
    id_categorie INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE statut (
    id_statut INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE priorite (
    id_priorite INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE,
    niveau INTEGER NOT NULL UNIQUE
);

CREATE TABLE utilisateur (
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

CREATE TABLE ticket (
    id_ticket INTEGER PRIMARY KEY AUTOINCREMENT,
    titre TEXT NOT NULL,
    description TEXT NOT NULL,
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_utilisateur INTEGER NOT NULL,
    id_categorie INTEGER NOT NULL,
    id_statut INTEGER NOT NULL,
    id_priorite INTEGER NOT NULL,
    id_client INTEGER REFERENCES client(id_client),
    id_commande INTEGER REFERENCES commande(id_commande),
    FOREIGN KEY (id_utilisateur) REFERENCES utilisateur(id_utilisateur),
    FOREIGN KEY (id_categorie) REFERENCES categorie(id_categorie),
    FOREIGN KEY (id_statut) REFERENCES statut(id_statut),
    FOREIGN KEY (id_priorite) REFERENCES priorite(id_priorite)
);

CREATE TABLE historique_ticket (
    id_historique INTEGER PRIMARY KEY AUTOINCREMENT,
    action TEXT NOT NULL,
    description TEXT,
    date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_ticket INTEGER NOT NULL,
    FOREIGN KEY (id_ticket) REFERENCES ticket(id_ticket)
);

CREATE TABLE tentative_connexion (
    id_tentative INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    date_tentative INTEGER NOT NULL
);

CREATE TABLE verification_email (
    id_verification INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur INTEGER NOT NULL UNIQUE,
    token TEXT NOT NULL UNIQUE,
    date_expiration INTEGER NOT NULL,
    FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateur(id_utilisateur)
        ON DELETE CASCADE
);

CREATE TABLE reinitialisation_mot_de_passe (
    id_reinitialisation INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur INTEGER NOT NULL UNIQUE,
    token TEXT NOT NULL UNIQUE,
    date_expiration INTEGER NOT NULL,
    FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateur(id_utilisateur)
        ON DELETE CASCADE
);

CREATE TABLE ticket_corbeille (
    id_ticket INTEGER PRIMARY KEY REFERENCES ticket(id_ticket),
    date_suppression TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reference TEXT NOT NULL UNIQUE,
    id_auteur INTEGER REFERENCES utilisateur(id_utilisateur) ON DELETE SET NULL
);

CREATE TABLE journal_suppression (
    id_action INTEGER PRIMARY KEY AUTOINCREMENT,
    id_ticket INTEGER NOT NULL,
    titre_ticket TEXT NOT NULL,
    id_auteur INTEGER NOT NULL,
    nom_auteur TEXT NOT NULL,
    action TEXT NOT NULL CHECK (action IN ('suppression', 'restauration', 'purge')),
    date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE utilisateur_preferences (
    id_utilisateur INTEGER PRIMARY KEY,
    langue TEXT NOT NULL DEFAULT 'fr' CHECK (langue IN ('fr', 'en')),
    notifications INTEGER NOT NULL DEFAULT 1 CHECK (notifications IN (0, 1)),
    FOREIGN KEY (id_utilisateur) REFERENCES utilisateur(id_utilisateur) ON DELETE CASCADE
);

CREATE TABLE ticket_soumission (
    token TEXT PRIMARY KEY,
    id_utilisateur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    id_ticket INTEGER NOT NULL,
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    disponible INTEGER NOT NULL DEFAULT 1 CHECK (disponible IN (0,1))
);

CREATE TABLE notification (
    id_notification INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur) ON DELETE CASCADE,
    id_ticket INTEGER REFERENCES ticket(id_ticket) ON DELETE SET NULL,
    ancien_statut TEXT NOT NULL,
    nouveau_statut TEXT NOT NULL,
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_lecture TEXT
);

CREATE TABLE client (
    id_client INTEGER PRIMARY KEY,
    type TEXT NOT NULL DEFAULT 'particulier' CHECK (type IN ('particulier', 'entreprise')),
    nom TEXT NOT NULL CHECK (length(trim(nom)) BETWEEN 2 AND 120),
    prenom TEXT NOT NULL DEFAULT '',
    email TEXT NOT NULL DEFAULT '',
    telephone TEXT NOT NULL CHECK (length(trim(telephone)) BETWEEN 6 AND 30),
    adresse TEXT NOT NULL DEFAULT '',
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_suppression TEXT,
    version INTEGER NOT NULL DEFAULT 1 CHECK (version > 0),
    CHECK (type = 'particulier' OR prenom = '')
);

CREATE TABLE categorie_commerciale (
    id_categorie_commerciale INTEGER PRIMARY KEY,
    nom TEXT NOT NULL COLLATE NOCASE UNIQUE CHECK (length(trim(nom)) BETWEEN 2 AND 120),
    description TEXT NOT NULL DEFAULT '',
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_suppression TEXT,
    version INTEGER NOT NULL DEFAULT 1 CHECK (version > 0)
);

CREATE TABLE produit (
    id_produit INTEGER PRIMARY KEY,
    reference TEXT NOT NULL COLLATE NOCASE UNIQUE CHECK (length(reference) BETWEEN 2 AND 40),
    nom TEXT NOT NULL CHECK (length(trim(nom)) BETWEEN 2 AND 120),
    description TEXT NOT NULL DEFAULT '',
    id_categorie_commerciale INTEGER NOT NULL REFERENCES categorie_commerciale(id_categorie_commerciale),
    type TEXT NOT NULL CHECK (type IN ('produit', 'service')),
    prix_ariary INTEGER NOT NULL CHECK (typeof(prix_ariary) = 'integer' AND prix_ariary BETWEEN 0 AND 1000000000),
    stock INTEGER CHECK (stock IS NULL OR (typeof(stock) = 'integer' AND stock BETWEEN 0 AND 1000000)),
    actif INTEGER NOT NULL DEFAULT 1 CHECK (actif IN (0, 1)),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_suppression TEXT,
    version INTEGER NOT NULL DEFAULT 1 CHECK (version > 0),
    stock_restitue INTEGER NOT NULL DEFAULT 0 CHECK (typeof(stock_restitue) = 'integer' AND stock_restitue BETWEEN 0 AND 1000000),
    CHECK ((type = 'service' AND stock IS NULL) OR (type = 'produit' AND stock IS NOT NULL))
);

CREATE TABLE commande (
    id_commande INTEGER PRIMARY KEY,
    reference TEXT NOT NULL COLLATE NOCASE UNIQUE CHECK (length(trim(reference)) BETWEEN 1 AND 40),
    id_client INTEGER NOT NULL REFERENCES client(id_client),
    id_createur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    statut TEXT NOT NULL DEFAULT 'brouillon' CHECK (statut IN ('brouillon', 'confirmee', 'terminee', 'annulee')),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_suppression TEXT,
    version INTEGER NOT NULL DEFAULT 1 CHECK (version > 0),
    date_terminaison TEXT
);

CREATE TABLE ligne_commande (
    id_ligne_commande INTEGER PRIMARY KEY,
    id_commande INTEGER NOT NULL REFERENCES commande(id_commande),
    id_produit INTEGER NOT NULL REFERENCES produit(id_produit),
    quantite INTEGER NOT NULL CHECK (typeof(quantite) = 'integer' AND quantite BETWEEN 1 AND 1000000),
    prix_unitaire_ariary INTEGER NOT NULL CHECK (typeof(prix_unitaire_ariary) = 'integer' AND prix_unitaire_ariary BETWEEN 0 AND 1000000000)
);

-- Instantané du journal de la partie 1, conservé par la migration des commandes.
CREATE TABLE "journal_commercial_partie1" (
    id_action INTEGER PRIMARY KEY,
    id_auteur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    entite TEXT NOT NULL CHECK (entite IN ('client', 'categorie_commerciale', 'produit', 'utilisateur')),
    id_entite INTEGER NOT NULL CHECK (id_entite > 0),
    action TEXT NOT NULL CHECK (action IN ('creation', 'modification', 'archivage', 'restauration', 'role')),
    detail TEXT NOT NULL DEFAULT '',
    date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE soumission_commerciale (
    jeton TEXT PRIMARY KEY NOT NULL,
    id_utilisateur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    entite TEXT NOT NULL CHECK (entite IN ('client', 'categorie_commerciale', 'produit')),
    id_entite INTEGER NOT NULL CHECK (id_entite > 0)
);

CREATE TABLE "journal_commercial" (
    id_action INTEGER PRIMARY KEY,
    id_auteur INTEGER REFERENCES utilisateur(id_utilisateur),
    entite TEXT NOT NULL CHECK (entite IN ('client', 'categorie_commerciale', 'produit', 'utilisateur', 'commande')),
    id_entite INTEGER CHECK (id_entite > 0),
    action TEXT NOT NULL CHECK (action IN ('creation', 'modification', 'archivage', 'restauration', 'role', 'confirmation', 'terminaison', 'annulation', 'ligne', 'connexion_echouee', 'purge')),
    detail TEXT NOT NULL DEFAULT '',
    date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (
        (action = 'connexion_echouee' AND entite = 'utilisateur' AND id_auteur IS NULL
            AND detail IN ('identifiants', 'limite', 'non_verifie'))
        OR (action <> 'connexion_echouee' AND id_auteur IS NOT NULL AND id_entite IS NOT NULL)
    )
);

CREATE TABLE commande_soumission (
    jeton TEXT PRIMARY KEY NOT NULL,
    id_utilisateur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    id_commande INTEGER NOT NULL REFERENCES commande(id_commande)
);

CREATE TABLE mouvement_stock (
    id_mouvement INTEGER PRIMARY KEY,
    id_commande INTEGER NOT NULL REFERENCES commande(id_commande),
    id_produit INTEGER NOT NULL REFERENCES produit(id_produit),
    quantite INTEGER NOT NULL CHECK (typeof(quantite) = 'integer' AND quantite BETWEEN 1 AND 1000000),
    sens TEXT NOT NULL CHECK (sens IN ('debit', 'restitution')),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (id_commande, id_produit, sens)
);

CREATE TABLE changement_email (
    id_utilisateur INTEGER PRIMARY KEY REFERENCES utilisateur(id_utilisateur) ON DELETE CASCADE,
    nouvel_email TEXT NOT NULL,
    token TEXT NOT NULL UNIQUE,
    date_expiration INTEGER NOT NULL,
    empreinte_mot_de_passe TEXT NOT NULL
);

CREATE TABLE demande_reinitialisation (
    empreinte_email TEXT NOT NULL,
    date_demande INTEGER NOT NULL
);

CREATE INDEX idx_tentative_email_date
ON tentative_connexion(email, date_tentative);

CREATE INDEX idx_historique_ticket_date
ON historique_ticket (
    id_ticket,
    date_action DESC,
    id_historique DESC
);

CREATE INDEX idx_journal_suppression_ticket ON journal_suppression(id_ticket, id_action);

CREATE INDEX idx_ticket_date_creation ON ticket(date_creation);

CREATE INDEX idx_ticket_utilisateur_date ON ticket(id_utilisateur, date_creation);

CREATE INDEX idx_notification_owner_unread ON notification (id_utilisateur, date_lecture, id_notification DESC);

CREATE INDEX idx_client_archive_nom ON client (date_suppression, nom, id_client);

CREATE INDEX idx_categorie_commerciale_archive_nom ON categorie_commerciale (date_suppression, nom, id_categorie_commerciale);

CREATE INDEX idx_produit_categorie_archive ON produit (id_categorie_commerciale, date_suppression, actif);

CREATE INDEX idx_produit_archive_nom ON produit (date_suppression, nom, id_produit);

CREATE INDEX idx_commande_client ON commande (id_client, date_creation);

CREATE INDEX idx_commande_createur ON commande (id_createur, date_creation);

CREATE INDEX idx_commande_statut ON commande (date_suppression, statut, date_creation);

CREATE INDEX idx_ligne_commande_commande ON ligne_commande (id_commande);

CREATE INDEX idx_ligne_commande_produit ON ligne_commande (id_produit);

CREATE INDEX idx_ticket_client ON ticket (id_client) WHERE id_client IS NOT NULL;

CREATE INDEX idx_ticket_commande ON ticket (id_commande) WHERE id_commande IS NOT NULL;

CREATE INDEX idx_journal_commercial_entite ON "journal_commercial_partie1" (entite, id_entite, id_action DESC);

CREATE INDEX idx_journal_commercial_v2_entite ON journal_commercial (entite, id_entite, id_action DESC);

CREATE INDEX idx_mouvement_produit ON mouvement_stock (id_produit, sens);

CREATE INDEX idx_commande_terminaison ON commande (date_terminaison) WHERE date_terminaison IS NOT NULL;

CREATE INDEX idx_demande_reinitialisation_email_date
ON demande_reinitialisation (empreinte_email, date_demande);

CREATE INDEX idx_demande_reinitialisation_date
ON demande_reinitialisation (date_demande);

-- Ces migrations sont déjà représentées dans le schéma ci-dessus.
INSERT INTO _migrations (name, applied_at) VALUES
    ('20240803000000_create_posts.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261205000000_create_helpdesk.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261205010000_ticket_trash.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261206000000_dashboard_indexes.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261206010000_profile_preferences.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261207000000_ticket_submissions.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261207010000_internal_notifications.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261208000000_commerce.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261209000000_commandes.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261210000000_changement_email.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261211000000_demandes_reinitialisation.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261211010000_journal_actions_sensibles.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    ('20261211020000_corbeille_commerciale.sql', strftime('%Y-%m-%dT%H:%M:%SZ', 'now'));

COMMIT;
