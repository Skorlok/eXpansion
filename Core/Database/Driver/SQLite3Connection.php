<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Driver;

use ManiaLivePlugins\eXpansion\Core\Database\ArrayResult;
use ManiaLivePlugins\eXpansion\Core\Database\Connection;
use ManiaLivePlugins\eXpansion\Core\Database\ConnectionException;
use ManiaLivePlugins\eXpansion\Core\Database\Platform\SQLitePlatform;
use ManiaLivePlugins\eXpansion\Core\Database\QueryException;

class SQLite3Connection extends Connection
{
    /** @var \SQLite3|null */
    protected $link;

    protected function doConnect()
    {
        if (!class_exists('SQLite3')) {
            throw new ConnectionException('[SQLite] The sqlite3 PHP extension is not loaded');
        }

        $path = $this->params['path'];
        if ($path !== ':memory:') {
            $directory = dirname($path);
            if (!is_dir($directory) && !@mkdir($directory, 0755, true)) {
                throw new ConnectionException('[SQLite] Unable to create the directory ' . $directory);
            }
        }

        try {
            $this->link = new \SQLite3($path, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
        } catch (\Exception $e) {
            throw new ConnectionException('[SQLite] Unable to open ' . $path . ': ' . $e->getMessage(), 0, $e);
        }

        $this->link->enableExceptions(true);
        $this->link->busyTimeout(max(1, (int)$this->params['timeout']) * 1000);

        $version = \SQLite3::version();

        return $version['versionString'];
    }

    protected function initSession()
    {
        $this->doExecute('PRAGMA foreign_keys = ON');

        if ($this->params['path'] !== ':memory:') {
            try {
                $this->doExecute('PRAGMA journal_mode = WAL');
            } catch (QueryException $ignored) {
            }
        }
    }

    protected function doClose()
    {
        if ($this->link !== null) {
            try {
                $this->link->close();
            } catch (\Exception $ignored) {
            }
            $this->link = null;
        }
    }

    protected function escapeString($value)
    {
        return '\'' . \SQLite3::escapeString($value) . '\'';
    }

    protected function doQuery($sql)
    {
        try {
            $result = $this->link->query($sql);
        } catch (\Exception $e) {
            throw new QueryException('[SQLite] ' . $e->getMessage(), $sql, $this->link->lastErrorCode(), $e);
        }

        if ($result === false) {
            throw new QueryException('[SQLite] ' . $this->link->lastErrorMsg(), $sql, $this->link->lastErrorCode());
        }

        if (!$result instanceof \SQLite3Result) {
            return new ArrayResult();
        }

        if ($result->numColumns() === 0) {
            $result->finalize();

            return new ArrayResult();
        }

        return new SQLite3Result($result);
    }

    protected function doExecute($sql)
    {
        try {
            $success = $this->link->exec($sql);
        } catch (\Exception $e) {
            throw new QueryException('[SQLite] ' . $e->getMessage(), $sql, $this->link->lastErrorCode(), $e);
        }

        if (!$success) {
            throw new QueryException('[SQLite] ' . $this->link->lastErrorMsg(), $sql, $this->link->lastErrorCode());
        }

        return $this->link->changes();
    }

    protected function createPlatform($serverVersion)
    {
        return new SQLitePlatform($serverVersion);
    }
}
