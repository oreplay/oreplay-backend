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
    private array $_uploadedClaimingALeg = [];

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
        $claimingALeg = array_filter($uploadedMembers, fn(array $runnerData) => self::_claimsALeg($runnerData));
        $this->_uploadedClaimingALeg = array_merge($this->_uploadedClaimingALeg, array_values($claimingALeg));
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
        return array_values(array_filter($this->_unpaired,
            fn(Runner $stored) => self::_someoneRunsTheLegOf($stored, $this->_uploadedClaimingALeg)));
    }

    private function _takeThePersonOf(array $runnerData, bool $legHasToMatch): ?Runner
    {
        foreach ($this->_unpaired as $index => $stored) {
            if ($legHasToMatch && !$stored->runsTheLegOf($runnerData)) {
                continue;
            }
            if (!$legHasToMatch && !self::_someoneRunsTheLegOf($stored, $this->_uploadedMembers)) {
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
        uasort($uploadedMembers, fn(array $a, array $b) => Runner::legDeclaredBy($a) <=> Runner::legDeclaredBy($b));
        return $uploadedMembers;
    }

    private static function _claimsALeg(array $runnerData): bool
    {
        return Runner::legDeclaredBy($runnerData) || !empty($runnerData['runner_results']);
    }

    private static function _someoneRunsTheLegOf(Runner $stored, array $uploadedMembers): bool
    {
        foreach ($uploadedMembers as $runnerData) {
            if ($stored->runsTheLegOf($runnerData)) {
                return true;
            }
        }
        return false;
    }
}
