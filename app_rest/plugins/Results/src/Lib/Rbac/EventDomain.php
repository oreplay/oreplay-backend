<?php

declare(strict_types = 1);

namespace Results\Lib\Rbac;

use App\Lib\Rbac\Domain;
use Results\Model\Table\EventsTable;

final class EventDomain
{
    public static function of(string $eventId): Domain
    {
        return Domain::of(EventsTable::AUTHORIZATION_DOMAIN, $eventId);
    }

    public static function collection(): Domain
    {
        return Domain::collection(EventsTable::AUTHORIZATION_DOMAIN);
    }
}
