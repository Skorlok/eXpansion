<?php

namespace ManiaLivePlugins\eXpansion\Core\Database;

class Database
{
    /** @var Connection|null */
    private static $connection = null;

    /** @var string[] */
    private static $drivers = array(
        'mysql' => 'ManiaLivePlugins\\eXpansion\\Core\\Database\\Driver\\MySQLiConnection',
        'pgsql' => 'ManiaLivePlugins\\eXpansion\\Core\\Database\\Driver\\PgSQLConnection',
        'sqlite' => 'ManiaLivePlugins\\eXpansion\\Core\\Database\\Driver\\SQLite3Connection',
    );

    /** @var string[] */
    private static $typeAliases = array(
        'mysql' => 'mysql',
        'mysqli' => 'mysql', //backward compatibility with MySQLi
        'mariadb' => 'mysql',
        'pgsql' => 'pgsql',
        'postgres' => 'pgsql',
        'postgresql' => 'pgsql',
        'sqlite' => 'sqlite',
        'sqlite3' => 'sqlite' //backward compatibility with SQLite3, but nobody ever used it
    );

    /** @return Connection */
    public static function getConnection()
    {
        if (self::$connection === null) {
            /** @var Config $config */
            $config = Config::getInstance();
            self::$connection = self::create($config->toArray());
        }

        return self::$connection;
    }

    /** @param Connection|null $connection */
    public static function setConnection($connection = null)
    {
        if ($connection !== null && !$connection instanceof Connection) {
            throw new DatabaseException('setConnection() expects a Connection or null');
        }
        if (self::$connection !== null && self::$connection !== $connection) {
            self::$connection->close();
        }
        self::$connection = $connection;
    }

    /**
     * @param array $params
     *
     * @return Connection
     */
    public static function create(array $params)
    {
        $params = self::normalizeParams($params);
        $class = self::$drivers[$params['type']];

        return new $class($params);
    }

    /**
     * @param string $type
     *
     * @return string|null
     */
    public static function normalizeType($type)
    {
        $type = strtolower(trim((string)$type));

        return isset(self::$typeAliases[$type]) ? self::$typeAliases[$type] : null;
    }

    /**
     * @param array $params
     *
     * @return array
     */
    public static function normalizeParams(array $params)
    {
        $type = self::normalizeType(isset($params['type']) ? $params['type'] : '');
        if ($type === null) {
            throw new DatabaseException('Unknown database type ' . var_export(isset($params['type']) ? $params['type'] : null, true) . ', expected mysql, pgsql or sqlite');
        }

        $defaults = array(
            'host' => '127.0.0.1',
            'port' => $type === 'pgsql' ? 5432 : 3306,
            'username' => $type === 'pgsql' ? 'postgres' : 'root',
            'password' => '',
            'database' => 'expansion',
            'path' => null,
            'timeout' => 5
        );
        foreach ($defaults as $key => $value) {
            $missing = !isset($params[$key]) || ($params[$key] === '' && $key !== 'password');
            if ($missing) {
                $params[$key] = $value;
            }
        }
        $params['type'] = $type;

        if ($type === 'sqlite') {
            $params['path'] = self::resolveSqlitePath($params['path'], $params['database']);
        }

        return $params;
    }

    /**
     * @param string|null $path
     * @param string $database
     *
     * @return string
     */
    private static function resolveSqlitePath($path, $database)
    {
        if ($path === ':memory:') {
            return $path;
        }
        if ($path === null || $path === '') {
            $path = 'data' . DIRECTORY_SEPARATOR . $database . '.db';
        }

        $isAbsolute = $path[0] === '/' || $path[0] === '\\' || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path);
        if (!$isAbsolute) {
            $root = defined('APP_ROOT') ? APP_ROOT : getcwd() . DIRECTORY_SEPARATOR;
            $path = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . $path;
        }

        return $path;
    }
}
