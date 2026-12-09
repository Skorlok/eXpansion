<?php

namespace ManiaLivePlugins\eXpansion\Core\Database;

abstract class Result
{
    /** @var bool */
    private $freed = false;

    /**
     * @return array|false|null
     */
    abstract protected function fetchRaw();

    abstract protected function freeRaw();

    /** @return array|false */
    public function fetch()
    {
        if ($this->freed) {
            return false;
        }

        $row = $this->fetchRaw();
        if (!is_array($row)) {
            $this->free();

            return false;
        }

        return self::normalizeRow($row);
    }

    /** @return \stdClass|false */
    public function fetchObject()
    {
        $row = $this->fetch();

        return $row === false ? false : (object)$row;
    }

    /** @return array[] */
    public function fetchAll()
    {
        $rows = array();
        while (($row = $this->fetch()) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function free()
    {
        if (!$this->freed) {
            $this->freed = true;
            $this->freeRaw();
        }
    }

    public function __destruct()
    {
        $this->free();
    }

    /**
     * @param array $row
     *
     * @return array
     */
    public static function normalizeRow(array $row)
    {
        $normalized = array();
        foreach ($row as $column => $value) {
            if ($value !== null && !is_string($value)) {
                $value = self::scalarToString($value);
            }
            $normalized[strtolower($column)] = $value;
        }

        return $normalized;
    }

    /**
     * @param mixed $value
     *
     * @return string
     */
    private static function scalarToString($value)
    {
        $string = (string)$value;
        if (is_float($value) && strpos($string, ',') !== false) {
            $string = str_replace(',', '.', $string);
        }

        return $string;
    }
}
