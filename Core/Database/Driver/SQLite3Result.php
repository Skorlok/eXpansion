<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Driver;

use ManiaLivePlugins\eXpansion\Core\Database\Result;

class SQLite3Result extends Result
{
    /** @var \SQLite3Result */
    private $result;

    /** @var bool */
    private $done = false;

    /** @param \SQLite3Result $result */
    public function __construct($result)
    {
        $this->result = $result;
    }

    protected function fetchRaw()
    {
        if ($this->done) {
            return false;
        }

        $row = $this->result->fetchArray(SQLITE3_ASSOC);
        if ($row === false) {
            $this->done = true;
            return false;
        }

        // pour sqlite < 3.25, c'est gitant, merci NC1 qui tourne encore sur ubuntu 18.04 avec sqlite 3.22
        $normalized = array();
        foreach ($row as $column => $value) {
            $dot = strrpos($column, '.');
            $normalized[$dot === false ? $column : substr($column, $dot + 1)] = $value;
        }

        return $normalized;
    }

    protected function freeRaw()
    {
        $this->result->finalize();
        $this->result = null;
    }
}
