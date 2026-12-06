-- SQLite: keep deleted tickets and their history until an explicit purge.
CREATE TABLE IF NOT EXISTS ticket_corbeille (
    id_ticket INTEGER PRIMARY KEY REFERENCES ticket(id_ticket),
    date_suppression TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reference TEXT NOT NULL UNIQUE,
    id_auteur INTEGER REFERENCES utilisateur(id_utilisateur) ON DELETE SET NULL
);

-- Ticket/actor identifiers and names are audit snapshots, not live relationships.
-- No cascade can erase this journal when the source ticket is purged.
CREATE TABLE IF NOT EXISTS journal_suppression (
    id_action INTEGER PRIMARY KEY AUTOINCREMENT,
    id_ticket INTEGER NOT NULL,
    titre_ticket TEXT NOT NULL,
    id_auteur INTEGER NOT NULL,
    nom_auteur TEXT NOT NULL,
    action TEXT NOT NULL CHECK (action IN ('suppression', 'restauration', 'purge')),
    date_action TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_journal_suppression_ticket ON journal_suppression(id_ticket, id_action);
