<?php

declare(strict_types = 1);

namespace Results;

use App\Lib\Rbac\RbacRegistry;
use Cake\Core\PluginApplicationInterface;
use Cake\Routing\RouteBuilder;
use RestApi\Lib\RestPlugin;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Table\EventsTable;
use Results\Model\Table\OrganizersTable;
use Results\Model\Table\RunnersTable;

class ResultsPlugin extends RestPlugin
{
    public function bootstrap(PluginApplicationInterface $app): void
    {
        parent::bootstrap($app);
        $registry = RbacRegistry::instance();
        $registry->addPolicyFile($this->getPath() . 'config/rbac/policy.csv');
        $registry->addObject(EventsTable::AUTHORIZATION_OBJECT, EventsTable::AUTHORIZATION_DOMAIN);
        $registry->addObject(OrganizersTable::AUTHORIZATION_OBJECT, OrganizersTable::AUTHORIZATION_DOMAIN);
        $registry->addObject(RunnersTable::AUTHORIZATION_OBJECT, RunnersTable::AUTHORIZATION_DOMAIN);
        $registry->addRoleOfNewUsers(ResultsRole::EVENT_MANAGER, EventDomain::collection());
    }

    protected function routeConnectors(RouteBuilder $builder): void
    {
        $builder->connect(
            '/events/{eventID}/stages/{stageID}/results/*',
            \Results\Controller\ResultsController::route()
        );
        $builder->connect(
            '/events/{eventID}/stages/{stageID}/resultsByClass/*',
            \Results\Controller\ResultsByClassController::route()
        );
        $builder->connect(
            '/events/{eventID}/stages/{stageID}/stats-fedo/*',
            \Results\Controller\FedoStatsController::route()
        );
        $builder->connect(
            '/events/{eventID}/stages/{stageID}/stats/*',
            \Results\Controller\StatsController::route()
        );
        $builder->connect(
            '/events/{eventID}/uploads/v2/*',
            \Results\Controller\UploadsV2Controller::route()
        );
        $builder->connect(
            '/events/{eventID}/uploads/*',
            \Results\Controller\UploadsController::route()
        );
        $builder->connect(
            '/events/{eventID}/rawUploads/*',
            \Results\Controller\RawUploadsController::route()
        );
        $builder->connect(
            '/events/{eventID}/stages/{stageID}/clubs/*',
            \Results\Controller\StageClubsController::route()
        );
        $builder->connect(
            '/events/{eventID}/stages/{stageID}/classes/*',
            \Results\Controller\StageClassesController::route()
        );
        $builder->connect(
            '/events/{eventID}/stages/{stageID}/controls/{station}/punches/*',
            \Results\Controller\ControlPunchesController::route()
        );
        $builder->connect(
            '/internal/stages/{stageID}/controls/{station}/watched/*',
            \Results\Controller\WatchedControlsController::route()
        );
        $builder->connect(
            '/events/{eventID}/stages/{stageID}/stageOrders/*',
            \Results\Controller\StageOrdersController::route()
        );
        $builder->connect('/events/{eventID}/stages/*', \Results\Controller\StagesController::route());
        $builder->connect('/events/{eventID}/tokens/*', \Results\Controller\EventTokensController::route());
        $builder->connect('/events/*', \Results\Controller\EventsController::route());
        $builder->connect(
            '/organizersManagement/*',
            \Results\Controller\OrganizersManagementController::route()
        );
        $builder->connect('/organizers/*', \Results\Controller\OrganizersController::route());
        $builder->connect('/runners/search/*', \Results\Controller\RunnerSearchController::route());
    }
}
