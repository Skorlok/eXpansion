<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Platform;

class MySQLPlatform extends Platform
{
    /** @var bool */
    private $mariaDb;

    public function __construct($rawVersion)
    {
        $this->mariaDb = stripos($rawVersion, 'mariadb') !== false;
        if ($this->mariaDb) {
            $rawVersion = preg_replace('/^5\.5\.5-/', '', $rawVersion);
        }
        parent::__construct($rawVersion);
    }

    public function getName()
    {
        return $this->mariaDb ? self::MARIADB : self::MYSQL;
    }

    /** @return bool */
    public function isMariaDB()
    {
        return $this->mariaDb;
    }

    public function supportsUtf8mb4()
    {
        return $this->isVersionAtLeast('5.5.3');
    }

    public function quoteIdentifier($name)
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    public function getAutoIncrementPrimaryKey($column)
    {
        self::assertIdentifier($column);

        return $column . ' INT NOT NULL AUTO_INCREMENT PRIMARY KEY';
    }

    public function getTableOptions()
    {
        if ($this->supportsUtf8mb4()) {
            return ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        }

        return ' ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci';
    }

    public function getOptimizeTableSql($table)
    {
        self::assertIdentifier($table);

        return 'OPTIMIZE TABLE ' . $table;
    }

    public function getTableExistsQuery($table)
    {
        return array(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            array($table),
        );
    }

    public function getListTablesQuery()
    {
        return array(
            'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = \'BASE TABLE\' ORDER BY table_name',
            array(),
        );
    }

    public function getListColumnsQuery($table)
    {
        return array(
            'SELECT column_name AS name, data_type AS type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
            array($table),
        );
    }

    public function getIndexExistsQuery($table, $index)
    {
        return array(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
            array($table, $index),
        );
    }
}
