<?php

declare(strict_types=1);

namespace App\Utils;

use DateTimeImmutable;
use InvalidArgumentException;

class TicketPeriod
{
    /** @return array{debut:string,fin:string} */
    public static function parse(mixed $start, mixed $end): array
    {
        $today = new DateTimeImmutable('today');
        $start = $start === null || $start === '' ? $today->modify('-29 days')->format('Y-m-d') : $start;
        $end = $end === null || $end === '' ? $today->format('Y-m-d') : $end;
        foreach ([$start, $end] as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException('Dates invalides.');
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) {
                throw new InvalidArgumentException('Utilisez des dates valides au format AAAA-MM-JJ.');
            }
        }
        $first = new DateTimeImmutable($start);
        $last = new DateTimeImmutable($end);
        if ($first > $last || (int) $first->diff($last)->days > 365) {
            throw new InvalidArgumentException('Choisissez une période de 366 jours maximum, avec le début avant la fin.');
        }
        return ['debut' => $start, 'fin' => $end];
    }
}
