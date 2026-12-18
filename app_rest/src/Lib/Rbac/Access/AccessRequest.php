<?php

declare(strict_types = 1);

namespace App\Lib\Rbac\Access;

use App\Lib\Rbac\Action;
use Cake\Http\ServerRequest;
use Closure;
use LogicException;

final class AccessRequest
{
    public const string RESOURCE_ID = 'id';
    private const string BEARER_PREFIX = 'Bearer ';

    /**
     * @param Closure(): string $authenticate
     */
    public function __construct(
        private readonly ServerRequest $request,
        private readonly ?string $resourceId,
        private readonly Closure $authenticate
    ) {
    }

    public function userId(): string
    {
        return ($this->authenticate)();
    }

    public function idFrom(string $source): string
    {
        $id = $source === self::RESOURCE_ID ? $this->resourceId : $this->request->getParam($source);
        if ($id === null || $id === '') {
            throw new LogicException("The route has no $source to authorize against");
        }
        return (string)$id;
    }

    public function bearerToken(): ?string
    {
        $authorization = $this->request->getHeaderLine('Authorization');
        if (!str_starts_with($authorization, self::BEARER_PREFIX)) {
            return null;
        }
        return substr($authorization, strlen(self::BEARER_PREFIX));
    }

    public function bodyField(string $field): mixed
    {
        return $this->request->getData($field);
    }

    public function action(): string
    {
        return Action::forHttpMethod($this->request->getMethod());
    }
}
