<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Lib\Import;

use Cake\TestSuite\TestCase;
use Results\Lib\Import\TeamMembersMatcher;
use Results\Model\Entity\Runner;

class TeamMembersMatcherTest extends TestCase
{
    private const array ANA_ON_LEG_ONE = [
        'first_name' => 'Ana',
        'last_name' => 'Prado',
        'runner_results' => [['leg_number' => 1]],
    ];
    private const array BEA_ON_LEG_ONE = [
        'first_name' => 'Bea',
        'last_name' => 'Pardo',
        'runner_results' => [['leg_number' => 1]],
    ];

    public function testPair_shouldNotGiveBackAStoredMemberAlreadySoftDeleted()
    {
        $matcher = new TeamMembersMatcher([$this->_storedAnaOnLegOneAlreadySoftDeleted()]);

        $paired = $matcher->pair([self::ANA_ON_LEG_ONE]);

        $this->assertSame([null], $paired);
    }

    public function testReplaced_shouldNotNameAgainAStoredMemberAlreadySoftDeletedWhenSomeoneElseRunsTheirLeg()
    {
        $matcher = new TeamMembersMatcher([$this->_storedAnaOnLegOneAlreadySoftDeleted()]);
        $matcher->pair([self::BEA_ON_LEG_ONE]);

        $replaced = $matcher->replaced();

        $this->assertSame([], $replaced);
    }

    private function _storedAnaOnLegOneAlreadySoftDeleted(): Runner
    {
        $ana = new Runner();
        $ana->first_name = 'Ana';
        $ana->last_name = 'Prado';
        $ana->leg_number = 1;
        $ana->setSoftDeleted();
        return $ana;
    }
}
