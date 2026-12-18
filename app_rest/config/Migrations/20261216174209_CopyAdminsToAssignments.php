<?php

declare(strict_types = 1);

use Migrations\BaseMigration;

class CopyAdminsToAssignments extends BaseMigration
{
    public function up(): void
    {
        $this->execute("
            INSERT INTO assignments (id, user_id, role, domain_type, domain_id, subtree, created, modified)
            SELECT UUID(), users.id, 'superadmin', '*', '*', 1, NOW(3), NOW(3)
            FROM users
            WHERE users.is_admin = 1
              AND users.deleted IS NULL
              AND NOT EXISTS (
                  SELECT 1 FROM assignments
                  WHERE assignments.user_id = users.id
                    AND assignments.role = 'superadmin'
                    AND assignments.domain_type = '*'
                    AND assignments.deleted IS NULL
              )
        ");
    }
}
