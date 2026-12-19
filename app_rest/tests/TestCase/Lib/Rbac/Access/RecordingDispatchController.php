<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use Cake\Controller\Component;
use LogicException;
use RestApi\Controller\RestApiController;

final class RecordingDispatchController extends RestApiController
{
    public ?string $dispatchedHandler = null;

    public function initialize(): void
    {
    }

    protected function _setLanguage(): void
    {
    }

    protected function _setUserLang(): void
    {
    }

    protected function _loadOAuthServerComponent(): Component
    {
        throw new LogicException('Dispatch is recorded without authentication');
    }

    protected function getLocalOauth()
    {
    }

    protected function getList()
    {
        $this->dispatchedHandler = self::INDEX;
    }

    protected function addNew($data)
    {
        $this->dispatchedHandler = self::STORE;
    }

    protected function getData($id)
    {
        $this->dispatchedHandler = self::SHOW;
    }

    protected function edit($id, $data)
    {
        $this->dispatchedHandler = self::UPDATE;
    }

    protected function put($id, $data)
    {
        $this->dispatchedHandler = self::PUT;
    }

    protected function delete($id)
    {
        $this->dispatchedHandler = self::DESTROY;
    }
}
