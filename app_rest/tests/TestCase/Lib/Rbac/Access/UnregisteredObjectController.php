<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\Granted;
use App\Lib\Rbac\Access\GrantedOnCollection;
use RestApi\Controller\RestApiController;

abstract class UnregisteredObjectController extends RestApiController
{
    public const string OBJECT = 'objects_without_a_domain_type';

    #[GrantedOnCollection(self::OBJECT)]
    protected function getList()
    {
    }

    #[Granted(self::OBJECT)]
    protected function getData($id)
    {
    }
}
