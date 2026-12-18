<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac;

use App\Lib\Rbac\Action;
use App\Lib\Rbac\Authorizer;
use App\Lib\Rbac\CoreRole;
use App\Lib\Rbac\Domain;
use App\Lib\Rbac\DomainHierarchy;
use App\Lib\Rbac\DomainReach;
use App\Lib\Rbac\RbacRegistry;
use App\Model\Table\AssignmentsTable;
use App\Model\Table\UsersTable;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\PluginRbacRegistry;
use Cake\Http\Exception\ForbiddenException;
use Cake\I18n\DateTime;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\TestCase;
use Casbin\Exceptions\InvalidFilePathException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Rankings\Lib\Rbac\RankingDomain;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Entity\Event;
use Results\Model\Table\EventsTable;

class AuthorizerTest extends TestCase
{
    private const string CORE_POLICY = CONFIG . 'rbac/policy.csv';
    private const string RESULTS_POLICY = ROOT . '/plugins/Results/config/rbac/policy.csv';
    private const string TYPED_OBJECT = 'typed_objects_of_the_test';

    protected array $fixtures = [
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
    ];

    private Authorizer $authorizer;

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    public function setUp(): void
    {
        parent::setUp();
        AssignmentsTable::load()->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::of(Event::SECOND_EVENT),
            false
        );
        $this->authorizer = new Authorizer([self::CORE_POLICY, self::RESULTS_POLICY]);
    }

    public function tearDown(): void
    {
        PluginRbacRegistry::rebuild();
        parent::tearDown();
    }

    public function testPoliciesAreReadOnlyWhenTheFirstQuestionIsAsked(): void
    {
        $authorizer = new Authorizer(['/nonexistent/policy.csv']);

        $this->expectException(InvalidFilePathException::class);
        $authorizer->can(UsersFixture::USER_ADMIN_ID, EventDomain::of(Event::FIRST_EVENT), 'events', Action::READ);
    }

    public function testOwnerCanEditOwnEvent(): void
    {
        $canEdit = $this->authorizer->can(
            UsersFixture::USER_NON_ADMIN_ID,
            EventDomain::of(Event::SECOND_EVENT),
            'events',
            Action::EDIT
        );

        $this->assertTrue($canEdit);
    }

    public function testOwnerCannotEditOtherEvent(): void
    {
        $canEdit = $this->authorizer->can(
            UsersFixture::USER_NON_ADMIN_ID,
            EventDomain::of(Event::FIRST_EVENT),
            'events',
            Action::EDIT
        );

        $this->assertFalse($canEdit);
    }

    public function testOwnerCannotUseAnObjectTheirRoleLacks(): void
    {
        RbacRegistry::instance()->addObject(self::TYPED_OBJECT, EventsTable::AUTHORIZATION_DOMAIN);

        $canReadTheObject = $this->authorizer->can(
            UsersFixture::USER_NON_ADMIN_ID,
            EventDomain::of(Event::SECOND_EVENT),
            self::TYPED_OBJECT,
            Action::READ
        );

        $this->assertFalse($canReadTheObject);
    }

    public function testADeletedUserLosesTheRolesTheyHeld(): void
    {
        UsersTable::load()->updateAll(['deleted' => DateTime::now()], ['id' => UsersFixture::USER_NON_ADMIN_ID]);
        $authorizer = new Authorizer([self::CORE_POLICY, self::RESULTS_POLICY]);

        $canEdit = $authorizer->can(
            UsersFixture::USER_NON_ADMIN_ID,
            EventDomain::of(Event::SECOND_EVENT),
            EventsTable::AUTHORIZATION_OBJECT,
            Action::EDIT
        );

        $this->assertFalse($canEdit);
    }

    public function testADeletedSuperadminIsNoLongerOne(): void
    {
        UsersTable::load()->updateAll(['deleted' => DateTime::now()], ['id' => UsersFixture::USER_ADMIN_ID]);
        $authorizer = new Authorizer([self::CORE_POLICY, self::RESULTS_POLICY]);

        $canEdit = $authorizer->can(
            UsersFixture::USER_ADMIN_ID,
            EventDomain::of(Event::SECOND_EVENT),
            EventsTable::AUTHORIZATION_OBJECT,
            Action::EDIT
        );

        $this->assertFalse($canEdit);
        $this->assertSame([], $authorizer->permissionsOutsideResources(UsersFixture::USER_ADMIN_ID));
    }

    public function testSuperadminCanDoAnythingAnywhere(): void
    {
        $canManageRankings = $this->authorizer->can(
            UsersFixture::USER_ADMIN_ID,
            RankingDomain::of('any-ranking'),
            'rankings',
            Action::FULL
        );

        $this->assertTrue($canManageRankings);
        $this->assertTrue($this->_canDoAnything(UsersFixture::USER_ADMIN_ID));
        $this->assertFalse($this->_canDoAnything(UsersFixture::USER_NON_ADMIN_ID));
    }

    public function testPermissionsOutsideResourcesOfSuperadmin(): void
    {
        $permissions = $this->authorizer->permissionsOutsideResources(UsersFixture::USER_ADMIN_ID);

        $this->assertSame(['*:f'], $permissions);
    }

    public function testPermissionsOutsideResourcesLeaveOutRolesHeldOnlyInAnEvent(): void
    {
        $permissions = $this->authorizer->permissionsOutsideResources(UsersFixture::USER_NON_ADMIN_ID);

        $this->assertSame([], $permissions);
    }

    public function testPermissionsOutsideResourcesMergeTheRolesOnEveryDomainAndOnCollections(): void
    {
        AssignmentsTable::load()->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::collection(),
            false
        );
        AssignmentsTable::load()->assign(UsersFixture::USER_NON_ADMIN_ID, CoreRole::SUPERADMIN, Domain::global(), true);

        $permissions = $this->authorizer->permissionsOutsideResources(UsersFixture::USER_NON_ADMIN_ID);

        $this->assertEqualsCanonicalizing(['events:f', '*:f'], $permissions);
    }

    public function testUserWithoutAssignmentsIsDenied(): void
    {
        $canRead = $this->authorizer->can('nobody', EventDomain::of(Event::FIRST_EVENT), 'events', Action::READ);

        $this->assertFalse($canRead);
        $this->assertFalse($this->_canDoAnything('nobody'));
    }

    public function testUserIdNamedLikeARoleDoesNotHoldThatRole(): void
    {
        $this->assertFalse($this->_canDoAnything(CoreRole::SUPERADMIN));
    }

    public function testAuthorizeThrowsForbiddenWhenDenied(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->authorizer->authorize(
            UsersFixture::USER_NON_ADMIN_ID,
            EventDomain::of(Event::FIRST_EVENT),
            'events',
            Action::EDIT
        );
    }

    public function testPluginPolicyIsLoadedWithoutTouchingTheCore(): void
    {
        $coreOnly = new Authorizer([self::CORE_POLICY]);
        $user = UsersFixture::USER_NON_ADMIN_ID;
        $event = EventDomain::of(Event::SECOND_EVENT);

        $this->assertFalse($coreOnly->can($user, $event, 'events', Action::EDIT));
        $this->assertTrue($this->authorizer->can($user, $event, 'events', Action::EDIT));
    }

    public function testRolesGranting(): void
    {
        $eventReaders = $this->authorizer->rolesGranting('events', Action::READ);
        sort($eventReaders);

        $this->assertSame([ResultsRole::EVENT_MANAGER, CoreRole::SUPERADMIN], $eventReaders);
        $this->assertSame([CoreRole::SUPERADMIN], $this->authorizer->rolesGranting('rankings', Action::READ));
    }

    public function testReachOfASuperadminCoversEveryEventAndKeepsTheirOwnEvents(): void
    {
        $reach = $this->authorizer->reach(UsersFixture::USER_ADMIN_ID, 'events', Action::READ);

        $this->assertTrue($reach->coversEveryDomain);
        $this->assertSame([Event::FIRST_EVENT], $this->_assignedIdsOf($reach));
    }

    public function testReachOfAnEventManagerIsTheirOwnEvent(): void
    {
        $reach = $this->authorizer->reach(UsersFixture::USER_NON_ADMIN_ID, 'events', Action::FULL);

        $this->assertFalse($reach->coversEveryDomain);
        $this->assertSame([Event::SECOND_EVENT], $this->_assignedIdsOf($reach));
    }

    public function testReachLeavesOutRolesThatDoNotGrantTheAction(): void
    {
        $reach = $this->authorizer->reach(UsersFixture::USER_NON_ADMIN_ID, 'rankings', Action::READ);

        $this->assertFalse($reach->coversEveryDomain);
        $this->assertSame([], $this->_assignedIdsOf($reach));
    }

    public function testReachOfARoleOnTheCollectionCoversNoEventLikeCan(): void
    {
        AssignmentsTable::load()->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::collection(),
            false
        );

        $reach = $this->authorizer->reach(UsersFixture::USER_NON_ADMIN_ID, 'events', Action::READ);
        $canReadAnyEvent = $this->authorizer->can(
            UsersFixture::USER_NON_ADMIN_ID,
            EventDomain::of('any-event'),
            'events',
            Action::READ
        );

        $this->assertFalse($canReadAnyEvent);
        $this->assertFalse($reach->coversEveryDomain);
        $this->assertSame([Event::SECOND_EVENT], $this->_assignedIdsOf($reach));
    }

    public function testAnObjectIsRefusedOnADomainOfAnotherType(): void
    {
        RbacRegistry::instance()->addObject(self::TYPED_OBJECT, EventsTable::AUTHORIZATION_DOMAIN);
        $rankingDomain = RankingDomain::of('any-ranking');

        $this->expectException(LogicException::class);
        $this->authorizer->can(UsersFixture::USER_ADMIN_ID, $rankingDomain, self::TYPED_OBJECT, Action::READ);
    }

    public static function everyKindOfDomain(): array
    {
        return [
            'a resource' => [EventDomain::of(Event::FIRST_EVENT)],
            'a collection' => [EventDomain::collection()],
        ];
    }

    #[DataProvider('everyKindOfDomain')]
    public function testAnUnregisteredObjectIsRefusedOnEveryDomain(Domain $domain): void
    {
        $this->expectExceptionMessage('objects_without_a_type is not registered');
        $this->authorizer->can(UsersFixture::USER_ADMIN_ID, $domain, 'objects_without_a_type', Action::READ);
    }

    public function testAnObjectIsRefusedOnEveryDomainAtOnce(): void
    {
        $this->expectExceptionMessage('events is checked on a resource or its collection, not on every domain');
        $this->authorizer->can(UsersFixture::USER_ADMIN_ID, Domain::global(), 'events', Action::READ);
    }

    public function testAnObjectIsCheckedOnItsCollection(): void
    {
        RbacRegistry::instance()->addObject(self::TYPED_OBJECT, EventsTable::AUTHORIZATION_DOMAIN);

        $canCreate = $this->authorizer->can(
            UsersFixture::USER_ADMIN_ID,
            EventDomain::collection(),
            self::TYPED_OBJECT,
            Action::FULL
        );

        $this->assertTrue($canCreate);
    }

    public function testReachRefusesARoleOnAParentDomainItCannotList(): void
    {
        AssignmentsTable::load()->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            Domain::of('federation', 'F'),
            true
        );
        $authorizer = new Authorizer(
            [self::CORE_POLICY, self::RESULTS_POLICY],
            new DomainHierarchy([new FederationOfEventContributor()])
        );

        $this->expectException(LogicException::class);
        $authorizer->reach(UsersFixture::USER_NON_ADMIN_ID, 'events', Action::READ);
    }

    public function testReachIgnoresARoleOnAParentDomainWhenNoPluginNamesParents(): void
    {
        AssignmentsTable::load()->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            Domain::of('federation', 'F'),
            true
        );

        $reach = $this->authorizer->reach(UsersFixture::USER_NON_ADMIN_ID, 'events', Action::READ);

        $this->assertSame([Event::SECOND_EVENT], $this->_assignedIdsOf($reach));
    }

    /**
     * @return string[]
     */
    private function _canDoAnything(string $userId): bool
    {
        return $this->authorizer->can($userId, Domain::global(), Authorizer::ANY_OBJECT, Action::FULL);
    }

    private function _assignedIdsOf(DomainReach $reach): array
    {
        return $reach->assignedIds->all()->extract('domain_id')->toList();
    }
}
