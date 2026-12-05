
INSERT INTO utilisateur (
    nom,
    prenom,
    email,
    mot_de_passe,
    email_verifie,
    id_role
) VALUES (
    'Rakoto',
    'Jean',
    'jean@example.com',
    '$2y$10$928YBBHF.E0ztm9NtcqB0uJdADW7uRbVYdiAIysqgoKN0lTRTqzxa',
    1,
    (SELECT id_role FROM role WHERE libelle = 'EMPLOYE')
);