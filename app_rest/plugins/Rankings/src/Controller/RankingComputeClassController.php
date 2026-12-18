<?php

declare(strict_types = 1);

namespace Rankings\Controller;

use App\Lib\FullBaseUrl;
use App\Lib\Rbac\Access\AnyOf;
use Cake\Http\Exception\NotFoundException;
use Rankings\Lib\Rbac\Access\GrantedOnRankingReadingItsSource;
use Rankings\Lib\Rbac\Access\InternalRankingSecret;
use Rankings\Model\Table\RankingsTable;
use React\Http\Browser;
use React\Promise\PromiseInterface;
use RestApi\Lib\Exception\DetailedException;
use Results\Controller\ApiController;
use Results\Lib\ResultsSorter;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\TeamsTable;

class RankingComputeClassController extends ApiController
{
    private RunnersTable $Runners;
    private TeamsTable $Teams;
    private RankingsTable $Rankings;

    public function initialize(): void
    {
        parent::initialize();
        $this->Runners = RunnersTable::load();
        $this->Teams = TeamsTable::load();
        $this->Rankings = RankingsTable::load();
    }

    public function isPublicController(): bool
    {
        return true;
    }

    public static function rankingRequest(Browser $browser, string $subpath): PromiseInterface
    {
        $domain = FullBaseUrl::host();
        if ($domain === 'http://dev.example.com') {
            $domain = 'https://www.oreplay.es';
            //$domain = 'http://host.docker.internal';
        } else if ($domain === 'https://localhost') {
            $domain = 'http://localhost';
        }
        $url = $domain . '/api/v1/rankings' . $subpath;

        $payload = [InternalRankingSecret::FIELD => InternalRankingSecret::value()];

        return $browser->post($url, ['Content-Type' => 'application/json'], json_encode($payload));
    }

    #[AnyOf(new GrantedOnRankingReadingItsSource(), new InternalRankingSecret())]
    protected function addNew($data)
    {
        $rankingId = $this->request->getParam('rankingID');
        $eventId = $this->request->getParam('eventID');
        $stageId = $this->request->getParam('stageID');
        $classId = $this->request->getParam('classID');

        $filters = ['class_id' => $classId];
        $participants = array_merge(
            $this->Teams->findTeamsInStage($eventId, $stageId, $filters)->toArray(),
            $this->Runners->findRunnersInStage($eventId, $stageId, $filters)->toArray()
        );

        if (!$participants) {
            throw new NotFoundException('Not found participants');
        }

        usort($participants, ResultsSorter::sortStages());
        try {
            $this->return = $this->Rankings->saveRanking($rankingId, $stageId, $classId, $participants);
        } catch (DetailedException $e) {
            if (!InternalRankingSecret::matches($data[InternalRankingSecret::FIELD] ?? null)) {
                throw $e;
            }
            $this->log($e->getMessage());
            $this->return = ['error' => $e->getMessage()];
        }
    }
}
