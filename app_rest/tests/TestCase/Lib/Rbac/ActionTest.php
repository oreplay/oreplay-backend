<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac;

use App\Lib\Rbac\Action;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class ActionTest extends TestCase
{
    private const string UNKNOWN_ACTION = 'publish';

    public static function inclusions(): array
    {
        return [
            'full includes edit' => [Action::FULL, Action::EDIT, true],
            'full includes read' => [Action::FULL, Action::READ, true],
            'edit includes read' => [Action::EDIT, Action::READ, true],
            'read includes itself' => [Action::READ, Action::READ, true],
            'read does not include edit' => [Action::READ, Action::EDIT, false],
            'edit does not include full' => [Action::EDIT, Action::FULL, false],
            'an unknown grant includes nothing' => [self::UNKNOWN_ACTION, Action::READ, false],
            'full does not include an unknown action' => [Action::FULL, self::UNKNOWN_ACTION, false],
        ];
    }

    #[DataProvider('inclusions')]
    public function testActionIncludes(string $granted, string $requested, bool $expected): void
    {
        $this->assertSame($expected, Action::includes($granted, $requested));
    }

    public static function httpMethods(): array
    {
        return [
            ['GET', Action::READ],
            ['HEAD', Action::READ],
            ['PATCH', Action::EDIT],
            ['PUT', Action::EDIT],
            ['POST', Action::FULL],
            ['DELETE', Action::FULL],
        ];
    }

    #[DataProvider('httpMethods')]
    public function testForHttpMethod(string $method, string $expected): void
    {
        $this->assertSame($expected, Action::forHttpMethod($method));
    }

    public function testForHttpMethodRejectsUnknown(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Action::forHttpMethod('OPTIONS');
    }
}
