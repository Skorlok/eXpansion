<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Platform;

class SQLitePlatform extends Platform
{
    public function getName()
    {
        return self::SQLITE;
    }

    public function quoteIdentifier($name)
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    public function getAutoIncrementPrimaryKey($column)
    {
        self::assertIdentifier($column);

        return $column . ' INTEGER PRIMARY KEY AUTOINCREMENT';
    }

    public function getTruncateTableSql($table)
    {
        self::assertIdentifier($table);

        return 'DELETE FROM ' . $table;
    }

    public function getOptimizeTableSql($table)
    {
        self::assertIdentifier($table);
        return 'VACUUM';
    }

    public function getTableExistsQuery($table)
    {
        return array(
            'SELECT 1 FROM sqlite_master WHERE type = \'table\' AND name = ? COLLATE NOCASE',
            array($table),
        );
    }

    public function getListTablesQuery()
    {
        return array(
            'SELECT name FROM sqlite_master WHERE type = \'table\' AND name NOT LIKE \'sqlite\\_%\' ESCAPE \'\\\' ORDER BY name',
            array(),
        );
    }

    public function getListColumnsQuery($table)
    {
        self::assertIdentifier($table);

        return array('PRAGMA table_info(' . $this->quoteIdentifier($table) . ')', array());
    }

    public function getIndexExistsQuery($table, $index)
    {
        return array(
            'SELECT 1 FROM sqlite_master WHERE type = \'index\' AND tbl_name = ? COLLATE NOCASE AND name = ? COLLATE NOCASE',
            array($table, $index),
        );
    }
}
