<?php

namespace ManiaLivePlugins\eXpansion\Core\Database;

use ManiaLivePlugins\eXpansion\Core\Database\Platform\Platform;

abstract class Connection
{
    /** @var array */
    protected $params;

    /** @var Platform|null */
    protected $platform;

    /** @var bool */
    protected $connected = false;

    /** @var bool */
    protected $backslashEscapes = false;

    /** @param array $params */
    public function __construct(array $params)
    {
        $this->params = $params;
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @return string
     * @throws ConnectionException
     */
    abstract protected function doConnect();

    abstract protected function doClose();

    /**
     * @param string $value
     *
     * @return string
     */
    abstract protected function escapeString($value);

    /**
     * @param string $sql
     *
     * @return Result
     * @throws QueryException
     */
    abstract protected function doQuery($sql);

    /**
     * @param string $sql
     *
     * @return int
     * @throws QueryException
     */
    abstract protected function doExecute($sql);

    /**
     * @param string $serverVersion
     *
     * @return Platform
     */
    abstract protected function createPlatform($serverVersion);

    protected function initSession()
    {
    }

    /**
     * @param QueryException $exception
     *
     * @return bool
     */
    protected function isConnectionLost(QueryException $exception)
    {
        return false;
    }

    /** @throws ConnectionException */
    public function connect()
    {
        if ($this->connected) {
            return;
        }

        $serverVersion = $this->doConnect();
        $this->connected = true;

        $this->platform = $this->createPlatform($serverVersion);

        try {
            $this->initSession();
        } catch (\Exception $e) {
            $this->close();
            throw new ConnectionException('Unable to initialize the session: ' . $e->getMessage(), 0, $e);
        }
    }

    public function close()
    {
        if ($this->connected) {
            $this->connected = false;
            $this->doClose();
        }
    }

    /** @return Platform */
    public function getPlatform()
    {
        $this->connect();

        return $this->platform;
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return Result
     */
    public function query($sql, array $params = array())
    {
        return $this->run('doQuery', $this->bind($sql, $params));
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return int
     */
    public function execute($sql, array $params = array())
    {
        return $this->run('doExecute', $this->bind($sql, $params));
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return array
     */
    public function fetchAll($sql, array $params = array())
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return array|null
     */
    public function fetchRow($sql, array $params = array())
    {
        $result = $this->query($sql, $params);
        $row = $result->fetch();
        $result->free();

        return $row === false ? null : $row;
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return \stdClass|null
     */
    public function fetchObject($sql, array $params = array())
    {
        $row = $this->fetchRow($sql, $params);

        return $row === null ? null : (object)$row;
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return string|null
     */
    public function fetchValue($sql, array $params = array())
    {
        $row = $this->fetchRow($sql, $params);

        return $row === null ? null : reset($row);
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return array
     */
    public function fetchColumn($sql, array $params = array())
    {
        $values = array();
        foreach ($this->fetchAll($sql, $params) as $row) {
            $values[] = reset($row);
        }

        return $values;
    }

    /**
     * @param string $table
     *
     * @return bool
     */
    public function tableExists($table)
    {
        Platform::assertIdentifier($table);
        list($sql, $params) = $this->getPlatform()->getTableExistsQuery($table);

        return $this->fetchRow($sql, $params) !== null;
    }

    /**  @return string[] */
    public function getTables()
    {
        list($sql, $params) = $this->getPlatform()->getListTablesQuery();

        return $this->fetchNames($sql, $params);
    }

    /**
     * @param string $table
     *
     * @return string[]
     */
    public function getColumns($table)
    {
        Platform::assertIdentifier($table);
        list($sql, $params) = $this->getPlatform()->getListColumnsQuery($table);

        return $this->fetchNames($sql, $params);
    }

    /**
     * @param string $table
     *
     * @return string[]
     */
    public function getColumnTypes($table)
    {
        Platform::assertIdentifier($table);
        list($sql, $params) = $this->getPlatform()->getListColumnsQuery($table);

        $types = array();
        foreach ($this->fetchAll($sql, $params) as $row) {
            $types[strtolower($row['name'])] = strtolower((string)$row['type']);
        }

        return $types;
    }

    /**
     * @param string $table
     * @param string $column
     *
     * @return bool
     */
    public function columnExists($table, $column)
    {
        return in_array(strtolower($column), $this->getColumns($table), true);
    }

    /**
     * @param string $table
     * @param string $index
     *
     * @return bool
     */
    public function indexExists($table, $index)
    {
        Platform::assertIdentifier($table);
        Platform::assertIdentifier($index);
        list($sql, $params) = $this->getPlatform()->getIndexExistsQuery($table, $index);

        return $this->fetchRow($sql, $params) !== null;
    }

    /** @param string $table */
    public function truncate($table)
    {
        $this->execute($this->getPlatform()->getTruncateTableSql($table));
    }

    /** @param string $table */
    public function optimize($table)
    {
        $this->execute($this->getPlatform()->getOptimizeTableSql($table));
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return string[]
     */
    private function fetchNames($sql, array $params)
    {
        $names = array();
        foreach ($this->fetchAll($sql, $params) as $row) {
            $names[] = strtolower($row['name']);
        }

        return $names;
    }

    /**
     * @param mixed $value
     *
     * @return string
     */
    public function quote($value)
    {
        if (!is_array($value)) {
            return $this->quoteScalar($value);
        }
        if (empty($value)) {
            return 'NULL';
        }

        $literals = array();
        foreach ($value as $item) {
            $literals[] = $this->quoteScalar($item);
        }

        return implode(', ', $literals);
    }

    /**
     * @param mixed $value
     *
     * @return string
     */
    protected function quoteScalar($value)
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value)) {
            return (string)$value;
        }
        if (is_float($value)) {
            if (is_nan($value) || is_infinite($value)) {
                throw new DatabaseException('NAN and INF can\'t be stored in a database');
            }
            return var_export($value, true);
        }
        if (is_object($value) && method_exists($value, '__toString')) {
            $value = (string)$value;
        }
        if (!is_string($value)) {
            throw new DatabaseException('Unsupported parameter type: ' . gettype($value));
        }

        $this->connect();

        return $this->escapeString($value);
    }

    /**
     * @param string $method
     * @param string $sql
     *
     * @return mixed
     */
    protected function run($method, $sql)
    {
        $this->connect();

        try {
            $result = $this->$method($sql);
        } catch (QueryException $e) {
            if (!$this->isConnectionLost($e)) {
                throw $e;
            }
            $this->close();
            $this->connect();
            $result = $this->$method($sql);
        }

        return $result;
    }

    /**
     * @param string $sql
     * @param array $params
     *
     * @return string
     */
    protected function bind($sql, array $params)
    {
        if (empty($params)) {
            return $sql;
        }

        $positional = null;
        $values = array();
        foreach ($params as $key => $value) {
            $isInt = is_int($key);
            if ($positional === null) {
                $positional = $isInt;
            } elseif ($positional !== $isInt) {
                throw new DatabaseException('Named and positional parameters can\'t be mixed');
            }
            $values[$isInt ? $key : ltrim($key, ':')] = $value;
        }
        if ($positional) {
            $values = array_values($values);
        }

        $length = strlen($sql);
        $bound = '';
        $position = 0;
        $i = 0;

        while ($i < $length) {
            $skip = strcspn($sql, '\'"`-/?:', $i);
            if ($skip > 0) {
                $bound .= substr($sql, $i, $skip);
                $i += $skip;
                if ($i >= $length) {
                    break;
                }
            }

            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($char === '\'' || $char === '"' || $char === '`') {
                $end = $this->findQuoteEnd($sql, $i, $length);
                $bound .= substr($sql, $i, $end - $i + 1);
                $i = $end + 1;
            } elseif ($char === '-' && $next === '-') {
                $end = strpos($sql, "\n", $i);
                $end = $end === false ? $length - 1 : $end;
                $bound .= substr($sql, $i, $end - $i + 1);
                $i = $end + 1;
            } elseif ($char === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $end = $end === false ? $length - 1 : $end + 1;
                $bound .= substr($sql, $i, $end - $i + 1);
                $i = $end + 1;
            } elseif ($char === '?' && $positional) {
                if (!array_key_exists($position, $values)) {
                    throw new DatabaseException('Missing value for the parameter #' . ($position + 1));
                }
                $bound .= $this->quote($values[$position]);
                $position++;
                $i++;
            } elseif ($char === ':' && $next === ':') {
                $bound .= '::';
                $i += 2;
            } elseif ($char === ':' && !$positional && preg_match('/\G:([A-Za-z_][A-Za-z0-9_]*)/', $sql, $matches, 0, $i)) {
                if (!array_key_exists($matches[1], $values)) {
                    throw new DatabaseException('Missing value for the parameter :' . $matches[1]);
                }
                $bound .= $this->quote($values[$matches[1]]);
                $i += strlen($matches[0]);
            } else {
                $bound .= $char;
                $i++;
            }
        }

        if ($positional && $position !== count($values)) {
            throw new DatabaseException(count($values) . ' parameters given but ' . $position . ' placeholders found');
        }

        return $bound;
    }

    /**
     * @param string $sql
     * @param int $start
     * @param int $length
     *
     * @return int
     */
    private function findQuoteEnd($sql, $start, $length)
    {
        $quote = $sql[$start];
        $i = $start + 1;
        while ($i < $length) {
            $char = $sql[$i];
            if ($char === '\\' && $this->backslashEscapes && $quote !== '`') {
                $i += 2;
                continue;
            }
            if ($char === $quote) {
                if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                    $i += 2;
                    continue;
                }

                return $i;
            }
            $i++;
        }

        return $length - 1;
    }
}
