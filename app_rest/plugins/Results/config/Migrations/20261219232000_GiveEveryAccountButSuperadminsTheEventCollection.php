<?php

declare(strict_types = 1);

use Migrations\BaseMigration;

class GiveEveryAccountButSuperadminsTheEventCollection extends BaseMigration
{
    public function up(): void
    {
        $this->execute("
            INSERT INTO assignments (id, user_id, role, domain_type, domain_id, subtree, created, modified)
            SELECT UUID(), users.id, 'event_manager', 'event', '', 0, NOW(3), NOW(3)
            FROM users
            WHERE users.deleted IS NULL
              AND users.is_admin = 0
              AND NOT EXISTS (
                  SELECT 1 FROM assignments
                  WHERE assignments.user_id = users.id
                    AND assignments.role = 'superadmin'
                    AND assignments.deleted IS NULL
              )
              AND NOT EXISTS (
                  SELECT 1 FROM assignments
                  WHERE assignments.user_id = users.id
                    AND assignments.role = 'event_manager'
                    AND assignments.domain_type = 'event'
                    AND assignments.domain_id = ''
                    AND assignments.deleted IS NULL
              )
        ");
    }
}
