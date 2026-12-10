CREATE TABLE changement_email (
    id_utilisateur INTEGER PRIMARY KEY REFERENCES utilisateur(id_utilisateur) ON DELETE CASCADE,
    nouvel_email TEXT NOT NULL,
    token TEXT NOT NULL UNIQUE,
    date_expiration INTEGER NOT NULL,
    empreinte_mot_de_passe TEXT NOT NULL
);
