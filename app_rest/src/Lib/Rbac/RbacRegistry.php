<?php

declare(strict_types = 1);

namespace App\Lib\Rbac;

use LogicException;

class RbacRegistry
{
    private static ?RbacRegistry $instance = null;

    /** @var array<string, string> */
    private array $policyFiles = [];

    /** @var array<class-string, AncestorContributor> */
    private array $ancestorContributors = [];

    /** @var array<string, string> */
    private array $domainTypeByObject = [];

    /** @var array<string, array{string, Domain}> */
    private array $rolesOfNewUsers = [];

    private function __construct()
    {
    }

    public static function instance(): RbacRegistry
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function addPolicyFile(string $path): void
    {
        $this->policyFiles[$path] = $path;
    }

    /**
     * @return string[]
     */
    public function policyFiles(): array
    {
        return array_values($this->policyFiles);
    }

    public function addAncestors(AncestorContributor $contributor): void
    {
        $this->ancestorContributors[$contributor::class] = $contributor;
    }

    /**
     * @return AncestorContributor[]
     */
    public function ancestorContributors(): array
    {
        return array_values($this->ancestorContributors);
    }

    public function addObject(string $object, string $domainType): void
    {
        $this->domainTypeByObject[$object] = $domainType;
    }

    public function domainTypeOf(string $object): ?string
    {
        return $this->domainTypeByObject[$object] ?? null;
    }

    public function domainTypeOfOrFail(string $object): string
    {
        return $this->domainTypeOf($object)
            ?? throw new LogicException("$object is not registered with the domain type it is checked on");
    }

    public function addRoleOfNewUsers(string $role, Domain $domain): void
    {
        $this->rolesOfNewUsers[$role . '@' . $domain] = [$role, $domain];
    }

    /**
     * @return array{string, Domain}[]
     */
    public function rolesOfNewUsers(): array
    {
        return array_values($this->rolesOfNewUsers);
    }

    public function clear(): void
    {
        $this->policyFiles = [];
        $this->ancestorContributors = [];
        $this->domainTypeByObject = [];
        $this->rolesOfNewUsers = [];
    }
}
