<?php

declare(strict_types = 1);

namespace RadioRelay\Controller;

use App\Controller\ApiController;
use App\Lib\Rbac\Access\ChecksAccessItself;
use Cake\Http\Exception\BadRequestException;
use RadioRelay\Lib\Cpi\CheckMinimumEventUser;
use RadioRelay\Lib\Cpi\PayloadParser;
use RadioRelay\Lib\Cpi\ProcessPunches;
use Results\Lib\Publish\ControlChangedPublisher;
use Results\Lib\Publish\NchanChannel;
use Results\Lib\Publish\WatchedControls;
use Results\Model\Table\EventsTable;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\StagesTable;
use Results\Model\Table\TokensTable;

class CpiServerController extends ApiController
{
    public function isPublicController(): bool
    {
        return true;
    }

    #[ChecksAccessItself('the event token in the payload, and that the stage belongs to its event')]
    protected function addNew($data)
    {
        $this->log('CpiServerController: [21] ' . json_encode($data));
        switch ($data['order']) {
            case 'ProcessPunches':
                try {
                    $processor = new ProcessPunches(new PayloadParser($data));
                    $processor->setRunnersTable(RunnersTable::load())
                        ->setTokensTable(TokensTable::load())
                        ->setStagesTable(StagesTable::load());
                    if (NchanChannel::isConfigured()) {
                        $processor->setControlChangedPublisher(
                            new ControlChangedPublisher(new NchanChannel(), new WatchedControls())
                        );
                    }
                    $toRet = $processor->process();
                } catch (BadRequestException $e) {
                    $this->log('CpiServerController: [20] ' . $e->getMessage()
                        . ' ------------- ' . $e->getTraceAsString());
                    $toRet = ['KO - Error: ' . $e->getMessage(), '0', '0'];
                }
                break;
            case 'CheckConnectivity':
            case 'ProcessBatteryStatus':
                $toRet = ['OK'];
                break;
            case 'CheckMinimumEventUser':
                try {
                    $processor = new CheckMinimumEventUser(new PayloadParser($data));
                    $toRet = $processor->setEventsTable(EventsTable::load())
                        ->setTokensTable(TokensTable::load())
                        ->process();
                } catch (BadRequestException $e) {
                    $toRet = ['-1', $e->getMessage(), '', '', '', '', '', ''];
                }
                break;
            default:
                throw new BadRequestException('Invalid payload ' . json_encode($data));
        }
        $this->return = $toRet;
    }
}
