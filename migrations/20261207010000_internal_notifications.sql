CREATE TABLE IF NOT EXISTS notification (
    id_notification INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur INTEGER NOT NULL REFERENCES utilisateur(id_utilisateur) ON DELETE CASCADE,
    id_ticket INTEGER REFERENCES ticket(id_ticket) ON DELETE SET NULL,
    ancien_statut TEXT NOT NULL,
    nouveau_statut TEXT NOT NULL,
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_lecture TEXT
);
CREATE INDEX IF NOT EXISTS idx_notification_owner_unread ON notification (id_utilisateur, date_lecture, id_notification DESC);
