<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Model\Table;

use App\Lib\Rbac\CoreRole;
use App\Lib\Rbac\Domain;
use App\Model\Entity\Assignment;
use App\Model\Table\AssignmentsTable;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\UsersFixture;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use Rankings\Lib\Rbac\RankingDomain;
use Rankings\Lib\Rbac\RankingsRole;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Entity\Event;
use Results\Model\Table\EventsTable;

class AssignmentsTableTest extends TestCase
{
    protected array $fixtures = [
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
    ];

    private AssignmentsTable $Assignments;

    public function setUp(): void
    {
        parent::setUp();
        $this->Assignments = AssignmentsTable::load();
    }

    /**
     * @param Assignment[] $assignments
     * @return string[]
     */
    private function describe(array $assignments): array
    {
        $roles = array_map(
            fn (Assignment $assignment) => $assignment->role . '@' . $assignment->domain(),
            $assignments
        );
        sort($roles);
        return $roles;
    }

    private function rolesOf(string $userId): array
    {
        $everyFixtureDomain = [
            Domain::global(),
            EventDomain::of(Event::FIRST_EVENT),
            EventDomain::of(Event::SECOND_EVENT),
        ];
        return $this->describe($this->Assignments->findForUserIn($userId, $everyFixtureDomain));
    }

    public function testFindForUserInReturnsOnlyLiveRows(): void
    {
        $firstEvent = EventDomain::of(Event::FIRST_EVENT);
        $this->Assignments->revoke(UsersFixture::USER_ADMIN_ID, ResultsRole::EVENT_MANAGER, $firstEvent);

        $this->assertSame(['superadmin@*'], $this->rolesOf(UsersFixture::USER_ADMIN_ID));
    }

    public function testFindForUserInLeavesOutOtherDomains(): void
    {
        $this->Assignments->assign(
            UsersFixture::USER_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::of(Event::SECOND_EVENT),
            false
        );

        $assignments = $this->Assignments->findForUserIn(
            UsersFixture::USER_ADMIN_ID,
            [EventDomain::of(Event::SECOND_EVENT), Domain::global()]
        );

        $expected = ['event_manager@event:' . Event::SECOND_EVENT, 'superadmin@*'];
        $this->assertSame($expected, $this->describe($assignments));
    }

    public function testFindForUserInWithoutDomainsFindsNothing(): void
    {
        $this->assertSame([], $this->Assignments->findForUserIn(UsersFixture::USER_ADMIN_ID, []));
    }

    public function testFindForUserOutsideTypeKeepsTheGrantingRolesOfOtherTypes(): void
    {
        $this->Assignments->assign(UsersFixture::USER_ADMIN_ID, 'organizer', Domain::of('federation', 'F'), true);

        $assignments = $this->Assignments->findForUserOutsideType(
            UsersFixture::USER_ADMIN_ID,
            EventsTable::AUTHORIZATION_DOMAIN,
            [CoreRole::SUPERADMIN, ResultsRole::EVENT_MANAGER]
        );

        $this->assertSame(['superadmin@*'], $this->describe($assignments));
    }

    public function testFindForUserOutsideTypeWithoutRolesFindsNothing(): void
    {
        $roles = $this->Assignments->findForUserOutsideType(
            UsersFixture::USER_ADMIN_ID,
            EventsTable::AUTHORIZATION_DOMAIN,
            []
        );
        $this->assertSame([], $roles);
    }

    public function testFindDomainIdsKeepsLiveRowsOfTheRolesAndType(): void
    {
        $this->Assignments->assign(
            UsersFixture::USER_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::of(Event::SECOND_EVENT),
            false
        );
        $this->Assignments->revoke(
            UsersFixture::USER_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::of(Event::SECOND_EVENT)
        );

        $roles = [ResultsRole::EVENT_MANAGER, CoreRole::SUPERADMIN];

        $eventIds = $this->Assignments
            ->findDomainIds(UsersFixture::USER_ADMIN_ID, EventsTable::AUTHORIZATION_DOMAIN, $roles)
            ->all()
            ->extract('domain_id')
            ->toList();

        $this->assertSame([Event::FIRST_EVENT], $eventIds);
    }

    public function testFindDomainIdsWithoutRolesFindsNothing(): void
    {
        $eventIds = $this->Assignments
            ->findDomainIds(UsersFixture::USER_ADMIN_ID, EventsTable::AUTHORIZATION_DOMAIN, [])
            ->all()
            ->toList();

        $this->assertSame([], $eventIds);
    }

    public function testAssignIsIdempotent(): void
    {
        $domain = EventDomain::of(Event::SECOND_EVENT);

        $first = $this->Assignments->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            $domain,
            false
        );
        $second = $this->Assignments->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            $domain,
            false
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(
            ['event_manager@event:' . Event::SECOND_EVENT],
            $this->rolesOf(UsersFixture::USER_NON_ADMIN_ID)
        );
    }

    public function testAssignUpdatesSubtreeOfExistingRow(): void
    {
        $domain = EventDomain::of(Event::SECOND_EVENT);
        $this->Assignments->assign(UsersFixture::USER_NON_ADMIN_ID, ResultsRole::EVENT_MANAGER, $domain, false);

        $updated = $this->Assignments->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            $domain,
            true
        );

        $stored = $this->Assignments->findForUserIn(UsersFixture::USER_NON_ADMIN_ID, [$domain]);
        $this->assertTrue($stored[0]->subtree);
        $this->assertTrue($updated->subtree);
    }

    public function testRevokeRemovesTheAssignment(): void
    {
        $this->Assignments->revoke(UsersFixture::USER_ADMIN_ID, CoreRole::SUPERADMIN, Domain::global());

        $this->assertSame(
            ['event_manager@event:' . Event::FIRST_EVENT],
            $this->rolesOf(UsersFixture::USER_ADMIN_ID)
        );
    }

    public function testAssignRefusesEveryDomainToAnyRoleButSuperadmin(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->Assignments->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            Domain::global(),
            false
        );
    }

    public function testFindRolesOutsideResourcesLeavesOutRolesHeldOnlyOnAResource(): void
    {
        $userId = UsersFixture::USER_NON_ADMIN_ID;
        $this->Assignments->assign($userId, CoreRole::SUPERADMIN, Domain::global(), true);
        $rankings = RankingDomain::collection();
        $this->Assignments->assign($userId, RankingsRole::RANKING_COORDINATOR, $rankings, false);
        $this->Assignments->assign($userId, ResultsRole::EVENT_MANAGER, EventDomain::of(Event::SECOND_EVENT), false);

        $roles = $this->Assignments->findRolesOutsideResources($userId);

        $this->assertEqualsCanonicalizing([CoreRole::SUPERADMIN, RankingsRole::RANKING_COORDINATOR], $roles);
    }

    public function testFindDomainIdsLeavesOutTheCollection(): void
    {
        $this->Assignments->assign(
            UsersFixture::USER_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::collection(),
            false
        );

        $eventIds = $this->Assignments
            ->findDomainIds(
                UsersFixture::USER_ADMIN_ID,
                EventsTable::AUTHORIZATION_DOMAIN,
                [ResultsRole::EVENT_MANAGER]
            )
            ->all()
            ->extract('domain_id')
            ->toList();

        $this->assertSame([Event::FIRST_EVENT], $eventIds);
    }
}
