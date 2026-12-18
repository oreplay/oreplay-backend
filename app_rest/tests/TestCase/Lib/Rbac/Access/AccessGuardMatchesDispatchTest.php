<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessGuard;
use Cake\Http\Exception\HttpException;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AccessGuardMatchesDispatchTest extends TestCase
{
    private const array METHODS = ['GET', 'HEAD', 'POST', 'PATCH', 'PUT', 'DELETE', 'OPTIONS', 'TRACE', 'get', 'post'];
    private const array IDS = [null, '', '7', '0'];

    public static function requests(): array
    {
        $requests = [];
        foreach (self::METHODS as $method) {
            foreach (self::IDS as $id) {
                $requests[$method . ' ' . var_export($id, true)] = [$method, $id];
            }
        }
        return $requests;
    }

    #[DataProvider('requests')]
    public function testTheGuardChecksTheHandlerTheLibraryDispatches(string $method, ?string $id): void
    {
        $controller = $this->_controllerFor($method);

        try {
            $controller->main($id);
        } catch (HttpException) {
        }

        if ($controller->dispatchedHandler !== null) {
            $this->assertSame(
                $controller->dispatchedHandler,
                AccessGuard::handlerFor($method, $id),
                'a handler the library runs without the guard checking it would run unguarded'
            );
        }
        $this->addToAssertionCount(1);
    }

    #[DataProvider('requests')]
    public function testTheLibraryRunsNoHandlerForASecondParameter(string $method, ?string $id): void
    {
        $controller = $this->_controllerFor($method);

        try {
            $controller->main($id ?? '7', 'second');
        } catch (HttpException) {
        }

        $this->assertNull(
            $controller->dispatchedHandler,
            'the guard skips requests with a second parameter because the library refuses them'
        );
    }

    private function _controllerFor(string $method): RecordingDispatchController
    {
        $request = new ServerRequest([
            'environment' => ['REQUEST_METHOD' => $method],
            'post' => ['field' => 'value'],
        ]);
        return new RecordingDispatchController($request);
    }
}
