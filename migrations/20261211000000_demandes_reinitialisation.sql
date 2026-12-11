CREATE TABLE demande_reinitialisation (
    empreinte_email TEXT NOT NULL,
    date_demande INTEGER NOT NULL
);

CREATE INDEX idx_demande_reinitialisation_email_date
ON demande_reinitialisation (empreinte_email, date_demande);

CREATE INDEX idx_demande_reinitialisation_date
ON demande_reinitialisation (date_demande);
