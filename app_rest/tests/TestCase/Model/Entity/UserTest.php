<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Model\Entity;

use App\Lib\Rbac\CoreRole;
use App\Lib\Rbac\Domain;
use App\Model\Entity\User;
use App\Model\Table\AssignmentsTable;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\UsersFixture;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\TestCase;

class UserTest extends TestCase
{
    protected array $fixtures = [
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
    ];

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    public function testScope_superadminByAssignment_isWildcard(): void
    {
        AssignmentsTable::load()->assign(UsersFixture::USER_NON_ADMIN_ID, CoreRole::SUPERADMIN, Domain::global(), true);

        $user = new User(['id' => UsersFixture::USER_NON_ADMIN_ID, 'is_admin' => false]);

        $this->assertSame('*', $user->scope);
    }

    public function testScope_isAdminWithoutSuperadminAssignment_isEmpty(): void
    {
        $user = new User(['id' => UsersFixture::USER_NON_ADMIN_ID, 'is_admin' => true]);

        $this->assertSame('', $user->scope, 'scope comes from assignments, not from is_admin');
    }

    public function testScope_withoutId_isEmpty(): void
    {
        $this->assertSame('', (new User())->scope);
    }
}
