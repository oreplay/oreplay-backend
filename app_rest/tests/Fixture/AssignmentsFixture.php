<?php

declare(strict_types = 1);

namespace App\Test\Fixture;

use App\Lib\Rbac\CoreRole;
use App\Lib\Rbac\Domain;
use RestApi\TestSuite\Fixture\RestApiFixture;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Entity\Event;
use Results\Model\Table\EventsTable;

class AssignmentsFixture extends RestApiFixture
{
    const LOAD = 'app.Assignments';
    const ADMIN_SUPERADMIN_ID = 'a5516e2c-8a4e-4c1b-9d7e-6f0b1c2d3e01';
    const ADMIN_EVENT_MANAGER_ID = 'a5516e2c-8a4e-4c1b-9d7e-6f0b1c2d3e02';

    public array $records = [
        [
            'id' => self::ADMIN_SUPERADMIN_ID,
            'user_id' => UsersFixture::USER_ADMIN_ID,
            'role' => CoreRole::SUPERADMIN,
            'domain_type' => Domain::GLOBAL,
            'domain_id' => Domain::GLOBAL,
            'subtree' => true,
            'created' => '2026-12-15 10:00:00',
            'modified' => '2026-12-15 10:00:00',
            'deleted' => null,
        ],
        [
            'id' => self::ADMIN_EVENT_MANAGER_ID,
            'user_id' => UsersFixture::USER_ADMIN_ID,
            'role' => ResultsRole::EVENT_MANAGER,
            'domain_type' => EventsTable::AUTHORIZATION_DOMAIN,
            'domain_id' => Event::FIRST_EVENT,
            'subtree' => false,
            'created' => '2026-12-15 10:00:00',
            'modified' => '2026-12-15 10:00:00',
            'deleted' => null,
        ],
    ];
}
