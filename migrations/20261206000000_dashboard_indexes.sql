CREATE INDEX IF NOT EXISTS idx_ticket_date_creation ON ticket(date_creation);
CREATE INDEX IF NOT EXISTS idx_ticket_utilisateur_date ON ticket(id_utilisateur, date_creation);
