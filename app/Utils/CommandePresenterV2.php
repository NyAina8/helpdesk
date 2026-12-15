<?php

declare(strict_types=1);

namespace App\Utils;

final class CommandePresenterV2
{
    /** @param array<string,mixed> $commande
     * @return array<string,mixed>
     */
    public function commande(array $commande, int $montant): array
    {
        return [
            'id' => (int) $commande['id_commande'],
            'client' => (string) $commande['client'],
            'montant' => ['valeur' => $montant, 'devise' => 'MGA'],
            'statut' => (string) $commande['statut'],
            'date_commande' => substr((string) $commande['date_creation'], 0, 10),
        ];
    }
    /** @return array{erreur:array<string,mixed>} */
    public function erreur(int $statut, string $message): array
    {
        $code = match ($statut) {
            400, 422 => 'VALIDATION_ERREUR',
            401 => 'AUTHENTIFICATION_REQUISE',
            403 => 'ACCES_INTERDIT',
            404 => 'INTROUVABLE',
            405 => 'METHODE_INTERDITE',
            409 => 'CONFLIT',
            default => 'ERREUR_INTERNE',
        };
        $erreur = ['code' => $code, 'message' => $message];
        if (in_array($statut, [400, 422], true)) {
            $champ = match ($message) {
                'Choisissez un client actif.' => 'id_client',
                'La quantité doit être un entier entre 1 et 1 000 000.' => 'lignes.quantite',
                'Choisissez un produit ou service actif dans une catégorie active.' => 'lignes.id_produit',
                'Lignes de commande invalides.' => 'lignes',
                'En-tête Idempotency-Key invalide ou absent.' => 'Idempotency-Key',
                'Limite invalide (1 à 100).' => 'limite',
                'Filtres invalides.' => 'page/statut',
                'Le montant maximum de la commande est dépassé.' => 'lignes',
                default => 'commande',
            };
            $erreur['champs'] = [$champ => $message];
        }
        return ['erreur' => $erreur];
    }
}
