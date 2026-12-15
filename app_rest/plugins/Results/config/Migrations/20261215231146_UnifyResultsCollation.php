<?php

declare(strict_types = 1);

use Migrations\BaseMigration;

class UnifyResultsCollation extends BaseMigration
{
    private const string COLLATION = 'utf8mb4_0900_ai_ci';
    private const string CHARACTER_SET_CLAUSE = 'CHARACTER SET utf8mb4 COLLATE ' . self::COLLATION;

    private const array TABLES = [
        'answers',
        'classes',
        'clubs',
        'control_types',
        'controls',
        'course_controls',
        'courses',
        'events',
        'federations',
        'organizers',
        'raw_uploads',
        'result_types',
        'runner_results',
        'runners',
        'splits',
        'stage_orders',
        'stage_types',
        'stages',
        'team_results',
        'teams',
        'tokens',
        'upload_logs',
        'users_events',
        'users_federations',
    ];

    public function up(): void
    {
        $this->_convertTables(self::TABLES);
    }

    /**
     * @param string[] $tables
     */
    private function _convertTables(array $tables): void
    {
        $current = $this->_currentTableCollations();
        $this->execute('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $tableExists = isset($current[$table]);
                if ($tableExists && $current[$table] !== self::COLLATION) {
                    $this->execute("ALTER TABLE `$table` CONVERT TO " . self::CHARACTER_SET_CLAUSE);
                }
            }
        } finally {
            $this->execute('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * @return array<string, string>
     */
    private function _currentTableCollations(): array
    {
        $rows = $this->fetchAll(
            "SELECT table_name AS name, table_collation AS collation FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
        );
        return array_column($rows, 'collation', 'name');
    }
}
