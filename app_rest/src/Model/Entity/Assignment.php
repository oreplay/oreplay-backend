<?php

declare(strict_types = 1);

namespace App\Model\Entity;

use App\Lib\Rbac\Domain;
use RestApi\Model\Entity\RestApiEntity;

/**
 * @property string $id
 * @property string $user_id
 * @property string $role
 * @property string $domain_type
 * @property string $domain_id
 * @property bool $subtree
 */
class Assignment extends RestApiEntity
{
    protected array $_accessible = [
        '*' => false,
        'user_id' => true,
        'role' => true,
        'domain_type' => true,
        'domain_id' => true,
        'subtree' => true,
    ];

    public function domain(): Domain
    {
        if ($this->domain_type === Domain::GLOBAL) {
            return Domain::global();
        }
        if ($this->domain_id === Domain::COLLECTION_ID) {
            return Domain::collection($this->domain_type);
        }
        return Domain::of($this->domain_type, $this->domain_id);
    }
}
