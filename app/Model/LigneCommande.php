<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use flight\database\SimplePdo;

/**
 * @property int $id_ligne_commande
 * @property int $id_commande
 * @property int $id_produit
 * @property int $quantite
 * @property int $prix_unitaire_ariary
 */
class LigneCommande extends ActiveRecord
{
    public function __construct(SimplePdo $db)
    {
        parent::__construct($db, 'ligne_commande', ['primaryKey' => 'id_ligne_commande']);
    }
}
