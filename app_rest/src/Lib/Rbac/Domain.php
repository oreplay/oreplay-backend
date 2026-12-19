<?php

declare(strict_types = 1);

namespace App\Lib\Rbac;

use InvalidArgumentException;
use Stringable;

final readonly class Domain implements Stringable
{
    public const string GLOBAL = '*';
    private const string SEPARATOR = ':';
    public const string COLLECTION_ID = '';

    private function __construct(public string $type, public string $id)
    {
    }

    public static function of(string $type, string $id): self
    {
        if ($type === '' || $type === self::GLOBAL) {
            throw new InvalidArgumentException('A resource domain needs a resource type');
        }
        if ($id === self::COLLECTION_ID) {
            throw new InvalidArgumentException("A $type domain needs a resource id, or collection() for all of them");
        }
        return new self($type, $id);
    }

    public static function global(): self
    {
        return new self(self::GLOBAL, self::GLOBAL);
    }

    public static function collection(string $type): self
    {
        if ($type === '' || $type === self::GLOBAL) {
            throw new InvalidArgumentException('A collection needs a resource type');
        }
        return new self($type, self::COLLECTION_ID);
    }

    public static function parse(string $text): self
    {
        if ($text === self::GLOBAL) {
            return self::global();
        }
        $isCollection = $text !== '' && !str_contains($text, self::SEPARATOR);
        if ($isCollection) {
            return self::collection($text);
        }
        $parts = explode(self::SEPARATOR, $text, 2);
        $hasTypeAndId = count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '';
        if (!$hasTypeAndId) {
            throw new InvalidArgumentException('Malformed domain: ' . $text);
        }
        return self::of($parts[0], $parts[1]);
    }

    public function isGlobal(): bool
    {
        return $this->type === self::GLOBAL;
    }

    public function isCollection(): bool
    {
        return !$this->isGlobal() && $this->id === self::COLLECTION_ID;
    }

    public function equals(Domain $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }

    public function __toString(): string
    {
        if ($this->isGlobal()) {
            return self::GLOBAL;
        }
        if ($this->isCollection()) {
            return $this->type;
        }
        return $this->type . self::SEPARATOR . $this->id;
    }
}
