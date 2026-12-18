<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac;

use App\Lib\Rbac\CoreRole;
use App\Lib\Rbac\Domain;
use App\Lib\Rbac\DomainHierarchy;
use App\Model\Entity\Assignment;
use Cake\TestSuite\TestCase;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;

class DomainHierarchyTest extends TestCase
{
    private function assignment(string $role, Domain $domain, bool $subtree): Assignment
    {
        return new Assignment([
            'role' => $role,
            'domain_type' => $domain->type,
            'domain_id' => $domain->id,
            'subtree' => $subtree,
        ]);
    }

    private function printed(array $domains): array
    {
        return array_map(fn (Domain $domain) => (string)$domain, $domains);
    }

    public function testEventAncestorsEndWithGlobal(): void
    {
        $this->assertSame(['*'], $this->printed((new DomainHierarchy())->ancestors(EventDomain::of('7'))));
    }

    public function testCollectionAncestorsAreOnlyGlobal(): void
    {
        $hierarchy = new DomainHierarchy([new FederationOfEventContributor()]);

        $this->assertSame(['*'], $this->printed($hierarchy->ancestors(EventDomain::collection())));
    }

    public function testRoleOnACollectionDoesNotCoverItsResources(): void
    {
        $hierarchy = new DomainHierarchy();
        $onCollection = $this->assignment(ResultsRole::EVENT_MANAGER, EventDomain::collection(), true);

        $this->assertFalse($hierarchy->covers($onCollection, EventDomain::of('7')));
        $this->assertTrue($hierarchy->covers($onCollection, EventDomain::collection()));
    }

    public function testGlobalHasNoAncestors(): void
    {
        $this->assertSame([], (new DomainHierarchy())->ancestors(Domain::global()));
    }

    public function testContributedAncestorsComeBeforeGlobal(): void
    {
        $hierarchy = new DomainHierarchy([new FederationOfEventContributor(), new FederationOfEventContributor()]);

        $this->assertSame(['federation:F', '*'], $this->printed($hierarchy->ancestors(EventDomain::of('8'))));
    }

    public function testSameDomainCoversWithoutSubtree(): void
    {
        $assignment = $this->assignment(ResultsRole::EVENT_MANAGER, EventDomain::of('7'), false);

        $this->assertTrue((new DomainHierarchy())->covers($assignment, EventDomain::of('7')));
    }

    public function testOtherEventIsNotCovered(): void
    {
        $assignment = $this->assignment(ResultsRole::EVENT_MANAGER, EventDomain::of('7'), false);

        $this->assertFalse((new DomainHierarchy())->covers($assignment, EventDomain::of('8')));
    }

    public function testGlobalSubtreeCoversEvent(): void
    {
        $assignment = $this->assignment(CoreRole::SUPERADMIN, Domain::global(), true);
        $hierarchy = new DomainHierarchy();

        $this->assertTrue($hierarchy->covers($assignment, EventDomain::of('8')));
        $this->assertTrue($hierarchy->covers($assignment, Domain::global()));
    }

    public function testAncestorWithoutSubtreeDoesNotCover(): void
    {
        $assignment = $this->assignment('x', Domain::global(), false);

        $this->assertFalse((new DomainHierarchy())->covers($assignment, EventDomain::of('8')));
    }

    public function testContributedAncestorWithSubtreeCovers(): void
    {
        $assignment = $this->assignment('federation_manager', Domain::of('federation', 'F'), true);
        $hierarchy = new DomainHierarchy([new FederationOfEventContributor()]);

        $this->assertTrue($hierarchy->covers($assignment, EventDomain::of('8')));
    }

    public function testAncestorsOfADomainAreComputedOnce(): void
    {
        $contributor = new CountingAncestorContributor();
        $hierarchy = new DomainHierarchy([$contributor]);
        $federationManager = $this->assignment('federation_manager', Domain::of('federation', 'F'), true);
        $superadmin = $this->assignment(CoreRole::SUPERADMIN, Domain::global(), true);

        $hierarchy->covers($federationManager, EventDomain::of('8'));
        $hierarchy->covers($superadmin, EventDomain::of('8'));
        $hierarchy->ancestors(EventDomain::of('8'));

        $this->assertSame(1, $contributor->calls);
    }
}
