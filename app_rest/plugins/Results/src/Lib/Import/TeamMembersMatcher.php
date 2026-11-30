<?php

declare(strict_types = 1);

namespace Results\Lib\Import;

use Results\Model\Entity\Runner;

class TeamMembersMatcher
{
    private const array LEG_HAS_TO_MATCH_IN_EACH_ROUND = [true, false];

    /**
     * @var Runner[]
     */
    private array $_unpaired;
    private array $_uploadedMembers = [];

    /**
     * @param Runner[] $storedMembers
     */
    public function __construct(array $storedMembers)
    {
        $stillInTheTeam = array_filter($storedMembers, fn(Runner $stored) => !$stored->deleted);
        usort($stillInTheTeam, fn(Runner $a, Runner $b) => (int)$a->leg_number <=> (int)$b->leg_number);
        $this->_unpaired = $stillInTheTeam;
    }

    /**
     * @return array<int|string, Runner|null>
     */
    public function pair(array $uploadedMembers): array
    {
        $this->_uploadedMembers = array_merge($this->_uploadedMembers, array_values($uploadedMembers));
        $paired = array_fill_keys(array_keys($uploadedMembers), null);
        foreach (self::LEG_HAS_TO_MATCH_IN_EACH_ROUND as $legHasToMatch) {
            foreach (self::_inLegOrder($uploadedMembers) as $key => $runnerData) {
                $paired[$key] ??= $this->_takeThePersonOf($runnerData, $legHasToMatch);
            }
        }
        return $paired;
    }

    /**
     * @return Runner[]
     */
    public function replaced(): array
    {
        return array_values(array_filter($this->_unpaired, fn(Runner $stored) => $this->_someoneRunsTheLegOf($stored)));
    }

    private function _takeThePersonOf(array $runnerData, bool $legHasToMatch): ?Runner
    {
        foreach ($this->_unpaired as $index => $stored) {
            if ($legHasToMatch && !$stored->runsTheLegOf($runnerData)) {
                continue;
            }
            if (!$legHasToMatch && !$this->_someoneRunsTheLegOf($stored)) {
                continue;
            }
            if ($stored->isSamePersonAs($runnerData)) {
                unset($this->_unpaired[$index]);
                return $stored;
            }
        }
        return null;
    }

    private static function _inLegOrder(array $uploadedMembers): array
    {
        uasort($uploadedMembers, fn(array $a, array $b) => self::_legOf($a) <=> self::_legOf($b));
        return $uploadedMembers;
    }

    private static function _legOf(array $runnerData): int
    {
        return (int)($runnerData['runner_results'][0]['leg_number'] ?? 0);
    }

    private function _someoneRunsTheLegOf(Runner $stored): bool
    {
        foreach ($this->_uploadedMembers as $runnerData) {
            if ($stored->runsTheLegOf($runnerData)) {
                return true;
            }
        }
        return false;
    }
}
