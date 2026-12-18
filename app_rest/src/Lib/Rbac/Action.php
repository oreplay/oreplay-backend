<?php

declare(strict_types = 1);

namespace App\Lib\Rbac;

use InvalidArgumentException;

final class Action
{
    public const string READ = 'r';
    public const string EDIT = 'e';
    public const string FULL = 'f';

    private const array LEVELS = [self::READ => 1, self::EDIT => 2, self::FULL => 3];

    private const array BY_HTTP_METHOD = [
        'GET' => self::READ,
        'HEAD' => self::READ,
        'PATCH' => self::EDIT,
        'PUT' => self::EDIT,
        'POST' => self::FULL,
        'DELETE' => self::FULL,
    ];

    public static function includes(string $granted, string $requested): bool
    {
        $bothAreLevels = isset(self::LEVELS[$granted], self::LEVELS[$requested]);
        return $bothAreLevels && self::LEVELS[$granted] >= self::LEVELS[$requested];
    }

    public static function forHttpMethod(string $method): string
    {
        $action = self::BY_HTTP_METHOD[strtoupper($method)] ?? null;
        if ($action === null) {
            throw new InvalidArgumentException('No action for HTTP method ' . $method);
        }
        return $action;
    }
}
