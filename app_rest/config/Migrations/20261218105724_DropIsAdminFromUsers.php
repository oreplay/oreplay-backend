<?php

declare(strict_types = 1);

use Migrations\BaseMigration;

class DropIsAdminFromUsers extends BaseMigration
{
    public function up(): void
    {
        $this->table('users')->removeColumn('is_admin')->update();
    }
}
