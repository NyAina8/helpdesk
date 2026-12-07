<?php

declare(strict_types=1);

namespace App\Model;

enum EntiteCommerciale: string
{
    case Client = 'client';
    case Categorie = 'categorie_commerciale';
    case Produit = 'produit';

    public function route(): string
    {
        return match ($this) {
            self::Client => 'clients',
            self::Categorie => 'categories-commerciales',
            self::Produit => 'produits',
        };
    }

    public function titre(): string
    {
        return match ($this) {
            self::Client => 'Clients',
            self::Categorie => 'Catégories commerciales',
            self::Produit => 'Produits et services',
        };
    }

    public function identifiant(): string
    {
        return 'id_' . $this->value;
    }

    /** @return list<string> */
    public function champs(): array
    {
        return match ($this) {
            self::Client => ['type', 'nom', 'prenom', 'email', 'telephone', 'adresse'],
            self::Categorie => ['nom', 'description'],
            self::Produit => ['reference', 'nom', 'description', 'id_categorie_commerciale', 'type', 'prix_ariary', 'stock', 'actif'],
        };
    }

    /** @return list<string> */
    public function champsRecherche(): array
    {
        return match ($this) {
            self::Client => ['nom', 'prenom', 'telephone', 'email'],
            self::Categorie => ['nom', 'description'],
            self::Produit => ['reference', 'nom', 'description'],
        };
    }

    /** @return list<string> */
    public function tris(): array
    {
        return $this === self::Produit
            ? ['nom', 'reference', 'prix_ariary', 'stock', 'date_creation']
            : ['nom', 'date_creation'];
    }

    /** @return list<string> */
    public function types(): array
    {
        return match ($this) {
            self::Client => ['particulier', 'entreprise'],
            self::Categorie => [],
            self::Produit => ['produit', 'service'],
        };
    }

    /** @return array<string, int|string> */
    public function valeursInitiales(): array
    {
        return match ($this) {
            self::Client => ['type' => 'particulier'],
            self::Categorie => [],
            self::Produit => ['type' => 'produit', 'actif' => 1, 'stock' => 0],
        };
    }
}
