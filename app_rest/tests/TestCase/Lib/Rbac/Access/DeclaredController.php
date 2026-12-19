<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\ChecksAccessItself;
use App\Lib\Rbac\Access\Granted;
use App\Lib\Rbac\Access\GrantedOnCollection;
use App\Lib\Rbac\Access\PublicAccess;
use App\Lib\Rbac\Access\SignedIn;
use App\Lib\Rbac\Action;
use RestApi\Controller\RestApiController;

abstract class DeclaredController extends RestApiController
{
    public const string RESOURCE_OBJECT = 'races';
    public const string RESOURCE_DOMAIN = 'race';
    public const string COLLECTION_OBJECT = 'series';
    public const string COLLECTION_DOMAIN = 'season';

    #[PublicAccess]
    protected function getList()
    {
    }

    #[GrantedOnCollection(self::COLLECTION_OBJECT)]
    protected function addNew($data)
    {
    }

    #[Granted(self::RESOURCE_OBJECT, 'eventID')]
    protected function edit($id, $data)
    {
    }

    #[Granted(self::RESOURCE_OBJECT, action: Action::FULL)]
    protected function put($id, $data)
    {
    }

    #[SignedIn]
    protected function getData($id)
    {
    }

    #[ChecksAccessItself('the event token decides')]
    protected function delete($id)
    {
    }
}
