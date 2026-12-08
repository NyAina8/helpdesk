<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use flight\database\SimplePdo;

/**
 * @property int $id_commande
 * @property string $reference
 * @property int $id_client
 * @property int $id_createur
 * @property string $statut
 * @property int $version
 */
class Commande extends ActiveRecord
{
    public function __construct(SimplePdo $db)
    {
        parent::__construct($db, 'commande', ['primaryKey' => 'id_commande']);
    }
}
