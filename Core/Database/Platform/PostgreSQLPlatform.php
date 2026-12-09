<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Platform;

class PostgreSQLPlatform extends Platform
{
    public function getName()
    {
        return self::PGSQL;
    }

    public function quoteIdentifier($name)
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    public function getAutoIncrementPrimaryKey($column)
    {
        self::assertIdentifier($column);

        return $column . ' SERIAL PRIMARY KEY';
    }

    public function getOptimizeTableSql($table)
    {
        self::assertIdentifier($table);
        return 'VACUUM ANALYZE ' . $table;
    }

    public function getTableExistsQuery($table)
    {
        return array(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = ?',
            array(strtolower($table)),
        );
    }

    public function getListTablesQuery()
    {
        return array(
            'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = \'BASE TABLE\' ORDER BY table_name',
            array(),
        );
    }

    public function getListColumnsQuery($table)
    {
        return array(
            'SELECT column_name AS name, data_type AS type FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? ORDER BY ordinal_position',
            array(strtolower($table)),
        );
    }

    public function getIndexExistsQuery($table, $index)
    {
        return array(
            'SELECT 1 FROM pg_indexes WHERE schemaname = current_schema() AND tablename = ? AND indexname = ?',
            array(strtolower($table), strtolower($index)),
        );
    }
}
