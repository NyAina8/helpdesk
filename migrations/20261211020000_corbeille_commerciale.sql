CREATE TABLE journal_commercial_v4 (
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

INSERT INTO journal_commercial_v4 (id_action, id_auteur, entite, id_entite, action, detail, date_action)
SELECT id_action, id_auteur, entite, id_entite, action, detail, date_action FROM journal_commercial;

DROP TABLE journal_commercial;
ALTER TABLE journal_commercial_v4 RENAME TO journal_commercial;

CREATE INDEX idx_journal_commercial_v2_entite ON journal_commercial (entite, id_entite, id_action DESC);
