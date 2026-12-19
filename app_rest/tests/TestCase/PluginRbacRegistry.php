<?php

declare(strict_types = 1);

namespace App\Test\TestCase;

use App\Application;
use App\Lib\Rbac\RbacRegistry;

final class PluginRbacRegistry
{
    public static function rebuild(): void
    {
        RbacRegistry::instance()->clear();
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
    }
}
