INSERT OR IGNORE INTO role (libelle) VALUES ('GESTIONNAIRE');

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
CREATE INDEX idx_client_archive_nom ON client (date_suppression, nom, id_client);

CREATE TABLE categorie_commerciale (
    id_categorie_commerciale INTEGER PRIMARY KEY,
    nom TEXT NOT NULL COLLATE NOCASE UNIQUE CHECK (length(trim(nom)) BETWEEN 2 AND 120),
    description TEXT NOT NULL DEFAULT '',
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_suppression TEXT,
    version INTEGER NOT NULL DEFAULT 1 CHECK (version > 0)
);
CREATE INDEX idx_categorie_commerciale_archive_nom ON categorie_commerciale (date_suppression, nom, id_categorie_commerciale);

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
    CHECK ((type = 'service' AND stock IS NULL) OR (type = 'produit' AND stock IS NOT NULL))
);
CREATE INDEX idx_produit_categorie_archive ON produit (id_categorie_commerciale, date_suppression, actif);
CREATE INDEX idx_produit_archive_nom ON produit (date_suppression, nom, id_produit);

CREATE TABLE commande (
    id_commande INTEGER PRIMARY KEY,
    reference TEXT NOT NULL COLLATE NOCASE UNIQUE CHECK (length(trim(reference)) BETWEEN 1 AND 40),
    id_client INTEGER NOT NULL REFERENCES client(id_client),
    id_createur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    statut TEXT NOT NULL DEFAULT 'brouillon' CHECK (statut IN ('brouillon', 'confirmee', 'terminee', 'annulee')),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_suppression TEXT
);
CREATE INDEX idx_commande_client ON commande (id_client, date_creation);
CREATE INDEX idx_commande_createur ON commande (id_createur, date_creation);
CREATE INDEX idx_commande_statut ON commande (date_suppression, statut, date_creation);

CREATE TABLE ligne_commande (
    id_ligne_commande INTEGER PRIMARY KEY,
    id_commande INTEGER NOT NULL REFERENCES commande(id_commande),
    id_produit INTEGER NOT NULL REFERENCES produit(id_produit),
    quantite INTEGER NOT NULL CHECK (typeof(quantite) = 'integer' AND quantite BETWEEN 1 AND 1000000),
    prix_unitaire_ariary INTEGER NOT NULL CHECK (typeof(prix_unitaire_ariary) = 'integer' AND prix_unitaire_ariary BETWEEN 0 AND 1000000000)
);
CREATE INDEX idx_ligne_commande_commande ON ligne_commande (id_commande);
CREATE INDEX idx_ligne_commande_produit ON ligne_commande (id_produit);

ALTER TABLE ticket ADD COLUMN id_client INTEGER REFERENCES client(id_client);
ALTER TABLE ticket ADD COLUMN id_commande INTEGER REFERENCES commande(id_commande);
CREATE INDEX idx_ticket_client ON ticket (id_client) WHERE id_client IS NOT NULL;
CREATE INDEX idx_ticket_commande ON ticket (id_commande) WHERE id_commande IS NOT NULL;

CREATE TABLE journal_commercial (
    id_action INTEGER PRIMARY KEY,
    id_auteur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    entite TEXT NOT NULL CHECK (entite IN ('client', 'categorie_commerciale', 'produit', 'utilisateur')),
    id_entite INTEGER NOT NULL CHECK (id_entite > 0),
    action TEXT NOT NULL CHECK (action IN ('creation', 'modification', 'archivage', 'restauration', 'role')),
    detail TEXT NOT NULL DEFAULT '',
    date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_journal_commercial_entite ON journal_commercial (entite, id_entite, id_action DESC);

CREATE TABLE soumission_commerciale (
    jeton TEXT PRIMARY KEY NOT NULL,
    id_utilisateur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    entite TEXT NOT NULL CHECK (entite IN ('client', 'categorie_commerciale', 'produit')),
    id_entite INTEGER NOT NULL CHECK (id_entite > 0)
);
