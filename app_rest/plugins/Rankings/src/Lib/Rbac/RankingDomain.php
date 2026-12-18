<?php

declare(strict_types = 1);

namespace Rankings\Lib\Rbac;

use App\Lib\Rbac\Domain;
use Rankings\Model\Table\RankingsTable;

final class RankingDomain
{
    public static function of(string $rankingId): Domain
    {
        return Domain::of(RankingsTable::AUTHORIZATION_DOMAIN, $rankingId);
    }

    public static function collection(): Domain
    {
        return Domain::collection(RankingsTable::AUTHORIZATION_DOMAIN);
    }
}
