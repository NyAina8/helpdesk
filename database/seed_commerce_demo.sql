-- Uniquement sur une base de démonstration migrée, après seed_test.sql.
PRAGMA foreign_keys = ON;
BEGIN IMMEDIATE;
INSERT INTO utilisateur (nom, prenom, email, mot_de_passe, email_verifie, id_role)
SELECT 'Catalogue', 'Gestionnaire', 'gestionnaire@example.test', u.mot_de_passe, 1, r.id_role
FROM utilisateur u CROSS JOIN role r
WHERE u.email = 'jean@example.com' AND r.libelle = 'GESTIONNAIRE'
ON CONFLICT(email) DO NOTHING;

INSERT OR IGNORE INTO categorie_commerciale (nom, description) VALUES
('Maintenance informatique', 'Entretien préventif et diagnostic'),
('Réparation', 'Interventions sur les équipements'),
('Installation de logiciels', 'Configuration de logiciels et systèmes'),
('Matériel informatique', 'Composants et stockage'),
('Accessoires', 'Périphériques et consommables');

WITH RECURSIVE num(n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM num WHERE n < 14)
INSERT INTO client (type, nom, prenom, email, telephone, adresse)
SELECT CASE WHEN n % 2 = 0 THEN 'entreprise' ELSE 'particulier' END,
       printf('Client fictif %02d', n), CASE WHEN n % 2 = 0 THEN '' ELSE 'Camille' END,
       printf('client%02d@example.test', n), printf('+261 00 000 00 %02d', n), 'Adresse fictive, Antananarivo'
FROM num WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = printf('client%02d@example.test', n));

WITH articles(reference, nom, categorie, type, prix, stock) AS (
    VALUES ('S-WINDOWS', 'Installation de Windows', 'Installation de logiciels', 'service', 65000, NULL),
           ('S-DIAG', 'Diagnostic informatique', 'Maintenance informatique', 'service', 25000, NULL),
           ('S-NET', 'Nettoyage d’un ordinateur', 'Maintenance informatique', 'service', 40000, NULL),
           ('S-THERM', 'Remplacement de pâte thermique', 'Réparation', 'service', 30000, NULL),
           ('S-RESEAU', 'Installation réseau local', 'Installation de logiciels', 'service', 85000, NULL),
           ('S-RESTAURE', 'Restauration système', 'Réparation', 'service', 55000, NULL),
           ('P-SSD-256', 'SSD 256 Go', 'Matériel informatique', 'produit', 110000, 6),
           ('P-SSD-512', 'SSD 512 Go', 'Matériel informatique', 'produit', 190000, 4),
           ('P-RAM-8', 'Mémoire RAM 8 Go', 'Matériel informatique', 'produit', 95000, 8),
           ('P-RAM-16', 'Mémoire RAM 16 Go', 'Matériel informatique', 'produit', 185000, 0),
           ('P-CLAVIER', 'Clavier USB', 'Accessoires', 'produit', 45000, 12),
           ('P-SOURIS', 'Souris USB', 'Accessoires', 'produit', 25000, 17),
           ('P-ADAPT', 'Adaptateur USB-C', 'Accessoires', 'produit', 35000, 5),
           ('P-CABLE', 'Câble réseau 2 m', 'Accessoires', 'produit', 12000, 9)
)
INSERT OR IGNORE INTO produit (reference, nom, id_categorie_commerciale, type, prix_ariary, stock)
SELECT a.reference, a.nom, c.id_categorie_commerciale, a.type, a.prix, a.stock
FROM articles a JOIN categorie_commerciale c ON c.nom = a.categorie;
COMMIT;
