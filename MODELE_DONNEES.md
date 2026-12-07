# Modèle de données de HelpDesk

Le domaine commercial utilise ses propres catégories. Les relations dessinées vers les tickets sont facultatives. L’association se fera dans la partie 2.

```mermaid
erDiagram
    ROLE ||--o{ UTILISATEUR : attribue
    UTILISATEUR ||--o{ TICKET : possede
    CATEGORIE ||--o{ TICKET : classe
    STATUT ||--o{ TICKET : qualifie
    PRIORITE ||--o{ TICKET : priorise
    TICKET ||--o{ HISTORIQUE_TICKET : conserve
    TICKET ||--o| TICKET_CORBEILLE : archive
    UTILISATEUR ||--o{ JOURNAL_SUPPRESSION : journalise
    UTILISATEUR ||--o{ TICKET_SOUMISSION : soumet
    UTILISATEUR ||--o| VERIFICATION_EMAIL : verifie
    UTILISATEUR ||--o| REINITIALISATION_MOT_DE_PASSE : reinitialise
    TICKET o|--o{ NOTIFICATION : concerne
    UTILISATEUR ||--o{ NOTIFICATION : recoit
    UTILISATEUR ||--o| UTILISATEUR_PREFERENCES : configure
    CLIENT ||--o{ COMMANDE : passe
    UTILISATEUR ||--o{ COMMANDE : cree
    COMMANDE ||--o{ LIGNE_COMMANDE : contient
    PRODUIT ||--o{ LIGNE_COMMANDE : reference
    CATEGORIE_COMMERCIALE ||--o{ PRODUIT : classe
    CLIENT o|--o{ TICKET : associe
    COMMANDE o|--o{ TICKET : associe
    UTILISATEUR ||--o{ JOURNAL_COMMERCIAL : agit
    UTILISATEUR ||--o{ SOUMISSION_COMMERCIALE : soumet

    UTILISATEUR {
        int id_utilisateur PK
        int id_role FK
        text email UK
        text mot_de_passe
    }
    TICKET {
        int id_ticket PK
        int id_utilisateur FK
        int id_categorie FK
        int id_statut FK
        int id_priorite FK
        int id_client FK "nullable"
        int id_commande FK "nullable"
    }
    CLIENT {
        int id_client PK
        text type
        text nom
        text prenom
        text telephone
        text email
        text adresse
        text date_suppression
        int version
    }
    CATEGORIE_COMMERCIALE {
        int id_categorie_commerciale PK
        text nom UK
        text description
        text date_suppression
        int version
    }
    PRODUIT {
        int id_produit PK
        int id_categorie_commerciale FK
        text reference UK
        text nom
        text type
        int prix_ariary
        int stock "nullable pour les services"
        int actif
        text date_suppression
        int version
    }
    COMMANDE {
        int id_commande PK
        int id_client FK
        int id_createur FK
        text reference UK
        text statut
        text date_suppression
    }
    LIGNE_COMMANDE {
        int id_ligne_commande PK
        int id_commande FK
        int id_produit FK
        int quantite
        int prix_unitaire_ariary
    }
    JOURNAL_COMMERCIAL {
        int id_action PK
        int id_auteur FK
        text entite
        int id_entite
        text action
        text date_action
    }
    SOUMISSION_COMMERCIALE {
        text jeton PK
        int id_utilisateur FK
        text entite
        int id_entite
    }
```

| Entité du cahier des charges | Table |
| --- | --- |
| User | `utilisateur`, reliée à `role` |
| Customer | `client` |
| Category | `categorie_commerciale`. La table `categorie` reste dédiée aux tickets. |
| Product | `produit`, avec un type `produit` ou `service` |
| Order | `commande` |
| OrderLine | `ligne_commande` |
| AuditLog | `journal_commercial` et les historiques distincts des tickets |

Un brouillon de commande peut n’avoir aucune ligne en base. Le futur workflow devra refuser la confirmation d’une commande vide. Les identifiants du journal et des reçus commerciaux sont polymorphes. Le journal de suppression des tickets conserve un instantané de l’auteur et du ticket, même après la purge. Les mutations applicatives écrivent ces tables avec la fiche, dans une même transaction.
