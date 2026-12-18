<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac;

use App\Lib\Rbac\RbacRegistry;
use App\Test\TestCase\PluginRbacRegistry;
use Cake\TestSuite\TestCase;

class RbacRegistryTest extends TestCase
{
    private RbacRegistry $registry;

    public function setUp(): void
    {
        parent::setUp();
        $this->registry = RbacRegistry::instance();
        $this->registry->clear();
    }

    public function tearDown(): void
    {
        PluginRbacRegistry::rebuild();
        parent::tearDown();
    }

    public function testAddPolicyFileIsIdempotent(): void
    {
        $this->registry->addPolicyFile('/plugins/Results/config/rbac/policy.csv');
        $this->registry->addPolicyFile('/plugins/Results/config/rbac/policy.csv');
        $this->registry->addPolicyFile('/plugins/Rankings/config/rbac/policy.csv');

        $this->assertSame(
            ['/plugins/Results/config/rbac/policy.csv', '/plugins/Rankings/config/rbac/policy.csv'],
            $this->registry->policyFiles()
        );
    }

    public function testAddAncestorsIsIdempotentPerClass(): void
    {
        $this->registry->addAncestors(new FederationOfEventContributor());
        $this->registry->addAncestors(new FederationOfEventContributor());

        $this->assertCount(1, $this->registry->ancestorContributors());
    }

    public function testObjectKeepsTheDomainTypeItIsCheckedOn(): void
    {
        $this->registry->addObject('rankings', 'ranking');

        $this->assertSame('ranking', $this->registry->domainTypeOf('rankings'));
        $this->assertNull($this->registry->domainTypeOf('events'));
    }
}
