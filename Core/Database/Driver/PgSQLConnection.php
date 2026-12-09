<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Driver;

use ManiaLivePlugins\eXpansion\Core\Database\ArrayResult;
use ManiaLivePlugins\eXpansion\Core\Database\Connection;
use ManiaLivePlugins\eXpansion\Core\Database\ConnectionException;
use ManiaLivePlugins\eXpansion\Core\Database\Platform\PostgreSQLPlatform;
use ManiaLivePlugins\eXpansion\Core\Database\QueryException;

class PgSQLConnection extends Connection
{
    /** @var resource|\PgSql\Connection|null */
    protected $link;

    protected function doConnect()
    {
        if (!function_exists('pg_connect')) {
            throw new ConnectionException('[PostgreSQL] The pgsql PHP extension is not loaded');
        }

        $options = array(
            'host' => $this->params['host'],
            'port' => $this->params['port'],
            'dbname' => $this->params['database'],
            'user' => $this->params['username'],
            'password' => $this->params['password'],
            'connect_timeout' => $this->params['timeout']
        );
        $connectionString = array();
        foreach ($options as $key => $value) {
            if ($value !== null && $value !== '') {
                $connectionString[] = $key . '=\'' . addcslashes((string)$value, '\'\\') . '\'';
            }
        }

        // c'est gitant
        $warning = null;
        set_error_handler(function ($errno, $errstr) use (&$warning) {
            $warning = $errstr;
            return true;
        });
        try {
            $link = pg_connect(implode(' ', $connectionString), PGSQL_CONNECT_FORCE_NEW);
        } catch (\Exception $e) {
            $link = false;
            $warning = $e->getMessage();
        } catch (\Throwable $e) {
            $link = false;
            $warning = $e->getMessage();
        }
        restore_error_handler();

        if ($link === false) {
            $error = $warning === null ? 'unknown error' : $warning;
            throw new ConnectionException('[PostgreSQL] Unable to connect to ' . $options['host'] . ':' . $options['port'] . ': ' . $error);
        }

        $this->link = $link;

        if (pg_set_client_encoding($link, 'UTF8') !== 0) {
            $this->doClose();
            throw new ConnectionException('[PostgreSQL] Unable to set the client encoding to UTF8');
        }

        $version = pg_version($link);
        if (isset($version['server'])) {
            return $version['server'];
        }

        return (string)pg_parameter_status($link, 'server_version');
    }

    protected function doClose()
    {
        if ($this->link !== null) {
            try {
                @pg_close($this->link);
            } catch (\Exception $ignored) {
            } catch (\Throwable $ignored) {
            }
            $this->link = null;
        }
    }

    protected function escapeString($value)
    {
        if (function_exists('pg_escape_literal')) {
            $literal = pg_escape_literal($this->link, $value);
            if ($literal === false) {
                throw new QueryException('[PostgreSQL] Unable to escape a value: ' . pg_last_error($this->link));
            }

            return $literal;
        }

        return '\'' . pg_escape_string($this->link, $value) . '\'';
    }

    protected function doQuery($sql)
    {
        $result = $this->runQuery($sql);

        return $result === false ? new ArrayResult() : new PgSQLResult($result);
    }

    protected function doExecute($sql)
    {
        $result = $this->runQuery($sql);
        if ($result === false) {
            return 0;
        }
        $affected = pg_affected_rows($result);
        pg_free_result($result);

        return $affected;
    }

    protected function createPlatform($serverVersion)
    {
        return new PostgreSQLPlatform($serverVersion);
    }

    protected function isConnectionLost(QueryException $exception)
    {
        // 08xxx = connection exception
        $sqlState = (string)$exception->getDriverCode();
        if (strpos($sqlState, '08') === 0 || in_array($sqlState, array('57P01', '57P02', '57P03'), true)) {
            return true;
        }
        if ($this->link === null) {
            return true;
        }
        try {
            return pg_connection_status($this->link) === PGSQL_CONNECTION_BAD;
        } catch (\Exception $e) {
            return true;
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * @param string $sql
     *
     * @return resource|\PgSql\Result|false
     * @throws QueryException
     */
    private function runQuery($sql)
    {
        $last = false;
        $error = null;

        try {
            if (!@pg_send_query($this->link, $sql)) {
                throw new QueryException('[PostgreSQL] ' . trim(pg_last_error($this->link)), $sql);
            }

            while (($result = pg_get_result($this->link)) !== false) {
                $status = pg_result_status($result);
                if ($status === PGSQL_FATAL_ERROR || $status === PGSQL_BAD_RESPONSE) {
                    if ($error === null) {
                        $error = array(trim(pg_result_error($result)), pg_result_error_field($result, PGSQL_DIAG_SQLSTATE));
                    }
                    pg_free_result($result);
                    continue;
                }
                if ($last !== false) {
                    pg_free_result($last);
                }
                $last = $result;
            }
        } catch (QueryException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new QueryException('[PostgreSQL] ' . $e->getMessage(), $sql, null, $e);
        }

        if ($error !== null) {
            if ($last !== false) {
                pg_free_result($last);
            }
            throw new QueryException('[PostgreSQL] ' . $error[0], $sql, $error[1]);
        }

        return $last;
    }
}
