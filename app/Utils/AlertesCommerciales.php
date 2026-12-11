<?php

declare(strict_types=1);

namespace App\Utils;

/** Critères SQL communs au tableau de bord et aux listes auxquelles il renvoie. */
final class AlertesCommerciales
{
    // Seuil de réapprovisionnement préventif, ruptures incluses ; pas de prévision de consommation disponible.
    public const SEUIL_STOCK_BAS = 5;
    // Repère de suivi depuis la création, faute de date de livraison prévue dans le modèle.
    public const DELAI_RETARD_JOURS = 7;

    /** $alias est un alias SQL interne, jamais une saisie utilisateur. */
    public static function stockBasSql(string $alias = 'p'): string
    {
        return "$alias.type='produit' AND $alias.stock <= " . self::SEUIL_STOCK_BAS
            . " AND $alias.actif=1 AND $alias.date_suppression IS NULL AND c.date_suppression IS NULL";
    }

    /** Le paramètre lié est l'instant de référence UTC, avec une précision à la seconde. */
    public static function retardSql(): string
    {
        return "o.date_suppression IS NULL AND o.statut='confirmee' AND o.date_creation < datetime(?, '-"
            . self::DELAI_RETARD_JOURS . " days')";
    }
}
