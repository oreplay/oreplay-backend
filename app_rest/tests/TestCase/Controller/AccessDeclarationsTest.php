<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Lib\Rbac\Access\AccessGuard;
use App\Lib\Rbac\Access\AccessRule;
use App\Lib\Rbac\Access\AnyOf;
use App\Lib\Rbac\Access\Granted;
use App\Lib\Rbac\Access\GrantedOnCollection;
use App\Lib\Rbac\RbacRegistry;
use App\Test\TestCase\PluginRbacRegistry;
use Cake\TestSuite\TestCase;
use ReflectionClass;

class AccessDeclarationsTest extends TestCase
{
    public function testEveryActionOfARoutedControllerDeclaresOneAccessRule(): void
    {
        $undeclared = [];
        foreach ($this->_routableControllers() as $controller) {
            foreach (AccessGuard::implementedHandlers($controller) as $handler) {
                if (AccessGuard::ruleOf($controller, $handler) === null) {
                    $undeclared[] = "$controller::$handler";
                }
            }
        }

        $this->assertSame([], $undeclared);
    }

    public function testEveryGrantedObjectIsRegisteredWithItsDomainType(): void
    {
        PluginRbacRegistry::rebuild();
        $registry = RbacRegistry::instance();

        $unregistered = [];
        foreach ($this->_routableControllers() as $controller) {
            foreach (AccessGuard::implementedHandlers($controller) as $handler) {
                foreach ($this->_rulesWithin(AccessGuard::ruleOf($controller, $handler)) as $rule) {
                    $isGranted = $rule instanceof Granted || $rule instanceof GrantedOnCollection;
                    if ($isGranted && $registry->domainTypeOf($rule->object) === null) {
                        $unregistered[] = "$controller::$handler grants {$rule->object}, which no plugin registers";
                    }
                }
            }
        }

        $this->assertSame([], $unregistered);
    }

    /**
     * @return AccessRule[]
     */
    private function _rulesWithin(?AccessRule $rule): array
    {
        if ($rule instanceof AnyOf) {
            return array_merge(...array_map(fn (AccessRule $each) => $this->_rulesWithin($each), $rule->rules));
        }
        return $rule ? [$rule] : [];
    }

    /**
     * @return class-string<ApiController>[]
     */
    private function _routableControllers(): array
    {
        $files = [
            ...glob(APP . 'Controller/*Controller.php'),
            ...glob(ROOT . '/plugins/*/src/Controller/*Controller.php'),
        ];
        $controllers = [];
        foreach ($files as $file) {
            $class = $this->_classOf($file);
            $reflection = new ReflectionClass($class);
            $isRoutable = !$reflection->isAbstract() && $reflection->isSubclassOf(ApiController::class);
            if ($isRoutable && !AccessGuard::isExempt($class)) {
                $controllers[] = $class;
            }
        }
        return $controllers;
    }

    private function _classOf(string $file): string
    {
        $isPlugin = preg_match('#/plugins/([^/]+)/src/Controller/#', $file, $plugin) === 1;
        $namespace = $isPlugin ? $plugin[1] : 'App';
        return $namespace . '\\Controller\\' . basename($file, '.php');
    }
}
