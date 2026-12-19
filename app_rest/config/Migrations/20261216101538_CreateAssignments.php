<?php

declare(strict_types = 1);

use Migrations\BaseMigration;

class CreateAssignments extends BaseMigration
{
    public function change(): void
    {
        $table = $this->table('assignments', ['id' => false, 'collation' => 'utf8mb4_0900_ai_ci']);
        $table
            ->addColumn('id', 'string', [
                'length' => 36,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'string', [
                'limit' => 36,
                'null' => false,
            ])
            ->addColumn('role', 'string', [
                'limit' => 64,
                'null' => false,
            ])
            ->addColumn('domain_type', 'string', [
                'limit' => 32,
                'null' => false,
            ])
            ->addColumn('domain_id', 'string', [
                'limit' => 36,
                'null' => false,
            ])
            ->addColumn('subtree', 'boolean', [
                'default' => false,
                'null' => false,
            ])
            ->addColumn('created', 'timestamp', [
                'length' => 3,
                'null' => false,
            ])
            ->addColumn('modified', 'timestamp', [
                'length' => 3,
                'null' => false,
            ])
            ->addColumn('deleted', 'timestamp', [
                'length' => 3,
                'null' => true,
            ])
            ->addIndex(['user_id', 'domain_type', 'domain_id']);
        $table->create();
    }
}
