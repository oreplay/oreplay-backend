<?php

declare(strict_types = 1);

namespace App\Lib\Rbac\Access;

use App\Lib\Rbac\Authorizer;
use LogicException;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use RestApi\Controller\RestApiController;

final class AccessGuard
{
    private const array HANDLER_WITHOUT_ID = [
        'GET' => RestApiController::INDEX,
        'HEAD' => RestApiController::INDEX,
        'POST' => RestApiController::STORE,
    ];
    private const array HANDLER_WITH_ID = [
        'GET' => RestApiController::SHOW,
        'HEAD' => RestApiController::SHOW,
        'PATCH' => RestApiController::UPDATE,
        'PUT' => RestApiController::PUT,
        'DELETE' => RestApiController::DESTROY,
    ];

    private const array LIBRARY_NAMESPACES_CHECKING_THEIR_OWN_ACCESS = ['RestOauth\\'];

    public static function handlerFor(string $httpMethod, ?string $id): ?string
    {
        $handlers = ($id === null || $id === '') ? self::HANDLER_WITHOUT_ID : self::HANDLER_WITH_ID;
        return $handlers[strtoupper($httpMethod)] ?? null;
    }

    /**
     * @param class-string<RestApiController> $controllerClass
     */
    public static function enforce(
        string $controllerClass,
        string $handler,
        AccessRequest $request,
        Authorizer $authorizer
    ): void {
        if (!self::_isImplemented($controllerClass, $handler)) {
            return;
        }
        $rule = self::ruleOf($controllerClass, $handler);
        if ($rule) {
            $rule->enforce($request, $authorizer);
            return;
        }
        if (!self::isExempt($controllerClass)) {
            throw new LogicException("$controllerClass::$handler declares no access rule");
        }
    }

    /**
     * @param class-string<RestApiController> $controllerClass
     */
    public static function ruleOf(string $controllerClass, string $handler): ?AccessRule
    {
        $attributes = (new ReflectionMethod($controllerClass, $handler))
            ->getAttributes(AccessRule::class, ReflectionAttribute::IS_INSTANCEOF);
        if (count($attributes) > 1) {
            throw new LogicException("$controllerClass::$handler declares more than one access rule");
        }
        return ($attributes[0] ?? null)?->newInstance();
    }

    /**
     * @param class-string<RestApiController> $controllerClass
     * @return string[]
     */
    public static function implementedHandlers(string $controllerClass): array
    {
        $handlers = array_unique([...array_values(self::HANDLER_WITHOUT_ID), ...array_values(self::HANDLER_WITH_ID)]);
        $isImplemented = fn (string $handler) => self::_isImplemented($controllerClass, $handler);
        return array_values(array_filter($handlers, $isImplemented));
    }

    /**
     * @param class-string<RestApiController> $controllerClass
     */
    public static function isExempt(string $controllerClass): bool
    {
        foreach (self::LIBRARY_NAMESPACES_CHECKING_THEIR_OWN_ACCESS as $namespace) {
            if (str_starts_with($controllerClass, $namespace)) {
                return true;
            }
        }
        return false;
    }

    private static function _isImplemented(string $controllerClass, string $handler): bool
    {
        $class = new ReflectionClass($controllerClass);
        return $class->hasMethod($handler)
            && $class->getMethod($handler)->getDeclaringClass()->getName() !== RestApiController::class;
    }
}
