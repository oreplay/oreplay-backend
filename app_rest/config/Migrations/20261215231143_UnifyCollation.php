<?php

declare(strict_types = 1);

use Migrations\BaseMigration;

class UnifyCollation extends BaseMigration
{
    private const string COLLATION = 'utf8mb4_0900_ai_ci';
    private const string CHARACTER_SET_CLAUSE = 'CHARACTER SET utf8mb4 COLLATE ' . self::COLLATION;

    private const array TABLES = [
        'log_entries',
        'oauth_access_tokens',
        'oauth_authorization_codes',
        'oauth_clients',
        'users',
    ];

    public function up(): void
    {
        $this->_setDatabaseDefault();
        $this->_convertTables(self::TABLES);
    }

    private function _setDatabaseDefault(): void
    {
        $current = $this->fetchRow(
            'SELECT default_collation_name AS collation FROM information_schema.schemata WHERE schema_name = DATABASE()'
        )['collation'];
        if ($current === self::COLLATION) {
            return;
        }
        $database = $this->fetchRow('SELECT DATABASE() AS name')['name'];
        $this->execute("ALTER DATABASE `$database` " . self::CHARACTER_SET_CLAUSE);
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
