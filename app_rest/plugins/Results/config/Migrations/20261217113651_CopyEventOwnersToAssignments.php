<?php

declare(strict_types = 1);

use Migrations\BaseMigration;

class CopyEventOwnersToAssignments extends BaseMigration
{
    public function up(): void
    {
        $this->execute("
            INSERT INTO assignments (id, user_id, role, domain_type, domain_id, subtree, created, modified)
            SELECT UUID(), users_events.user_id, 'event_manager', 'event', users_events.event_id, 0, NOW(3), NOW(3)
            FROM users_events
            JOIN users ON users.id = users_events.user_id AND users.deleted IS NULL
            WHERE users_events.deleted IS NULL
              AND NOT EXISTS (
                  SELECT 1 FROM assignments
                  WHERE assignments.user_id = users_events.user_id
                    AND assignments.role = 'event_manager'
                    AND assignments.domain_type = 'event'
                    AND assignments.domain_id = users_events.event_id
                    AND assignments.deleted IS NULL
              )
        ");
    }
}
