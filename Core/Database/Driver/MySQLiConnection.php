<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Driver;

use ManiaLivePlugins\eXpansion\Core\Database\ArrayResult;
use ManiaLivePlugins\eXpansion\Core\Database\Connection;
use ManiaLivePlugins\eXpansion\Core\Database\ConnectionException;
use ManiaLivePlugins\eXpansion\Core\Database\Platform\MySQLPlatform;
use ManiaLivePlugins\eXpansion\Core\Database\QueryException;

class MySQLiConnection extends Connection
{
    private static $connectionLostErrors = array(
        2006, // MySQL server has gone away
        2013, // Lost connection to MySQL server during query
        4031, // The client was disconnected by the server because of inactivity
    );

    /** @var \mysqli|null */
    protected $link;

    protected $backslashEscapes = true;

    protected function doConnect()
    {
        if (!function_exists('mysqli_init')) {
            throw new ConnectionException('[MySQL] The mysqli PHP extension is not loaded');
        }

        $link = mysqli_init();
        mysqli_options($link, MYSQLI_OPT_CONNECT_TIMEOUT, (int)$this->params['timeout']);

        $error = null;
        try {
            $connected = @mysqli_real_connect($link, $this->params['host'], $this->params['username'], $this->params['password'], $this->params['database'], (int)$this->params['port']);
            if (!$connected) {
                $error = '(' . mysqli_connect_errno() . ') ' . mysqli_connect_error();
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }
        if ($error !== null) {
            throw new ConnectionException('[MySQL] Unable to connect to ' . $this->params['host'] . ':' . (int)$this->params['port'] . ': ' . $error);
        }

        $this->link = $link;

        if (!$this->setCharset('utf8mb4') && !$this->setCharset('utf8')) {
            $this->doClose();
            throw new ConnectionException('[MySQL] Unable to set the connection charset');
        }

        return mysqli_get_server_info($link);
    }

    /**
     * @param string $charset
     *
     * @return bool
     */
    private function setCharset($charset)
    {
        try {
            return @mysqli_set_charset($this->link, $charset);
        } catch (\Exception $e) {
            return false;
        }
    }

    protected function initSession()
    {
        // Used to get a similar behavior between MySQL and Postgre
        $this->doExecute("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,PIPES_AS_CONCAT'");
    }

    protected function doClose()
    {
        if ($this->link !== null) {
            try {
                @mysqli_close($this->link);
            } catch (\Exception $ignored) {
            } catch (\Throwable $ignored) {
            }
            $this->link = null;
        }
    }

    protected function escapeString($value)
    {
        return '\'' . mysqli_real_escape_string($this->link, $value) . '\'';
    }

    protected function doQuery($sql)
    {
        $result = $this->runQuery($sql);
        if ($result instanceof \mysqli_result) {
            return new MySQLiResult($result);
        }

        return new ArrayResult();
    }

    protected function doExecute($sql)
    {
        $result = $this->runQuery($sql);
        if ($result instanceof \mysqli_result) {
            mysqli_free_result($result);
        }

        return max(0, (int)mysqli_affected_rows($this->link));
    }

    protected function createPlatform($serverVersion)
    {
        return new MySQLPlatform($serverVersion);
    }

    protected function isConnectionLost(QueryException $exception)
    {
        return in_array((int)$exception->getDriverCode(), self::$connectionLostErrors, true);
    }

    /**
     * @param string $sql
     *
     * @return \mysqli_result|bool
     * @throws QueryException
     */
    private function runQuery($sql)
    {
        try {
            $result = @mysqli_query($this->link, $sql);
        } catch (\mysqli_sql_exception $e) {
            throw new QueryException('[MySQL] ' . $e->getMessage(), $sql, $e->getCode(), $e);
        } catch (\Exception $e) {
            throw new QueryException('[MySQL] ' . $e->getMessage(), $sql, $this->lastErrorCode(), $e);
        }

        if ($result === false) {
            throw new QueryException('[MySQL] ' . mysqli_error($this->link), $sql, $this->lastErrorCode());
        }

        return $result;
    }

    /**
     * @return int|null
     */
    private function lastErrorCode()
    {
        try {
            return mysqli_errno($this->link);
        } catch (\Exception $e) {
            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
