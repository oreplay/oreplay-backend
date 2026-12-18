<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\Rbac\Access\PublicAccess;
use Results\Model\Table\OrganizersTable;

/**
 * @property OrganizersTable $Organizers
 */
class OrganizersController extends ApiController
{
    public function isPublicController(): bool
    {
        return true;
    }

    #[PublicAccess]
    public function getList()
    {
        $this->return = $this->Organizers->getOrganizers();
    }
}
