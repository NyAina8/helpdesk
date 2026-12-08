ALTER TABLE ticket_soumission ADD COLUMN disponible INTEGER NOT NULL DEFAULT 1 CHECK (disponible IN (0,1));
ALTER TABLE commande ADD COLUMN version INTEGER NOT NULL DEFAULT 1 CHECK (version > 0);
ALTER TABLE commande ADD COLUMN date_terminaison TEXT;
ALTER TABLE produit ADD COLUMN stock_restitue INTEGER NOT NULL DEFAULT 0 CHECK (typeof(stock_restitue) = 'integer' AND stock_restitue BETWEEN 0 AND 1000000);

-- Préserver aussi la table originale, conformément à la passation sans suppression.
ALTER TABLE journal_commercial RENAME TO journal_commercial_partie1;
CREATE TABLE journal_commercial (
    id_action INTEGER PRIMARY KEY,
    id_auteur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur),
    entite TEXT NOT NULL CHECK (entite IN ('client', 'categorie_commerciale', 'produit', 'utilisateur', 'commande')),
    id_entite INTEGER NOT NULL CHECK (id_entite > 0),
    action TEXT NOT NULL CHECK (action IN ('creation', 'modification', 'archivage', 'restauration', 'role', 'confirmation', 'terminaison', 'annulation', 'ligne')),
    detail TEXT NOT NULL DEFAULT '',
    date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
INSERT INTO journal_commercial SELECT * FROM journal_commercial_partie1;
CREATE INDEX idx_journal_commercial_v2_entite ON journal_commercial (entite, id_entite, id_action DESC);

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
CREATE INDEX idx_mouvement_produit ON mouvement_stock (id_produit, sens);
CREATE INDEX idx_commande_terminaison ON commande (date_terminaison) WHERE date_terminaison IS NOT NULL;
