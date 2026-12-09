<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Platform;

use ManiaLivePlugins\eXpansion\Core\Database\DatabaseException;

abstract class Platform
{
    const MYSQL = 'mysql';
    const MARIADB = 'mariadb';
    const PGSQL = 'pgsql';
    const SQLITE = 'sqlite';

    /** @var string */
    protected $version;

    /** @var string */
    protected $rawVersion;

    /** @param string $rawVersion */
    public function __construct($rawVersion)
    {
        $this->rawVersion = (string)$rawVersion;
        $this->version = self::extractVersion($this->rawVersion);
    }

    /** @return string */
    abstract public function getName();

    /**
     * @param string $version
     *
     * @return bool
     */
    public function isVersionAtLeast($version)
    {
        return version_compare($this->version, $version, '>=');
    }

    /**
     * @param string $name
     *
     * @throws DatabaseException
     */
    public static function assertIdentifier($name)
    {
        if (!is_string($name) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $name)) {
            throw new DatabaseException('Invalid SQL identifier: ' . var_export($name, true));
        }
    }

    /**
     * @param string $name
     *
     * @return string
     */
    abstract public function quoteIdentifier($name);

    /**
     * @param string $column
     *
     * @return string
     */
    abstract public function getAutoIncrementPrimaryKey($column);

    /** @return string */
    public function getTableOptions()
    {
        return '';
    }

    /**
     * @param string $table
     *
     * @return string
     */
    public function getTruncateTableSql($table)
    {
        self::assertIdentifier($table);

        return 'TRUNCATE TABLE ' . $table;
    }

    /**
     * @param string $table
     *
     * @return string
     */
    abstract public function getOptimizeTableSql($table);

    /**
     * @param string $table
     *
     * @return array
     */
    abstract public function getTableExistsQuery($table);

    /**
     * @return array
     */
    abstract public function getListTablesQuery();

    /**
     * @param string $table
     *
     * @return array
     */
    abstract public function getListColumnsQuery($table);

    /**
     * @param string $table
     * @param string $index
     *
     * @return array
     */
    abstract public function getIndexExistsQuery($table, $index);

    /**
     * @param string $rawVersion
     *
     * @return string
     */
    protected static function extractVersion($rawVersion)
    {
        if (preg_match('/(\d+)\.(\d+)(?:\.(\d+))?/', $rawVersion, $matches)) {
            $patch = isset($matches[3]) && $matches[3] !== '' ? $matches[3] : '0';

            return $matches[1] . '.' . $matches[2] . '.' . $patch;
        }

        return '0.0.0';
    }
}
