<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AnyOf;
use App\Lib\Rbac\Access\Granted;
use App\Lib\Rbac\Access\SignedIn;
use RestApi\Controller\RestApiController;

abstract class AnyOfController extends RestApiController
{
    public const string FIRST_REFUSAL = 'first refusal';
    public const string SECOND_REFUSAL = 'second refusal';

    #[AnyOf(new RefusingRule(self::FIRST_REFUSAL), new RefusingRule(self::SECOND_REFUSAL))]
    protected function getList()
    {
    }

    #[AnyOf(new Granted(DeclaredController::RESOURCE_OBJECT), new RefusingRule(self::SECOND_REFUSAL))]
    protected function getData($id)
    {
    }

    #[AnyOf(new RefusingRule(self::FIRST_REFUSAL), new Granted(DeclaredController::RESOURCE_OBJECT))]
    protected function edit($id, $data)
    {
    }

    #[AnyOf(new SignedIn(), new RefusingRule(self::SECOND_REFUSAL))]
    protected function put($id, $data)
    {
    }

    #[AnyOf(new Granted(UnregisteredObjectController::OBJECT), new RefusingRule(self::SECOND_REFUSAL))]
    protected function delete($id)
    {
    }
}
