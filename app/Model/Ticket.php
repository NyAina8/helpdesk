<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;

class Ticket
{
    public function __construct(
        private SimplePdo $db
    ) {}

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM ticket
             WHERE id_ticket = :id"
        );

        $stmt->execute(['id' => $id]);

        $ticket = $stmt->fetch();

        return $ticket === false ? null : $ticket;
    }
}