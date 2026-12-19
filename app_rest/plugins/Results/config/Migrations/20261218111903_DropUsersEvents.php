<?php

declare(strict_types = 1);

use Migrations\BaseMigration;

class DropUsersEvents extends BaseMigration
{
    public function up(): void
    {
        $this->table('users_events')->drop()->save();
    }
}
