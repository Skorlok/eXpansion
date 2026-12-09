<?php

namespace ManiaLivePlugins\eXpansion\Core\Database;

class ArrayResult extends Result
{
    /** @var array[] */
    private $rows;

    /**
     * @param array[] $rows
     */
    public function __construct(array $rows = array())
    {
        $this->rows = array_values($rows);
    }

    protected function fetchRaw()
    {
        if (empty($this->rows)) {
            return false;
        }

        return array_shift($this->rows);
    }

    protected function freeRaw()
    {
        $this->rows = array();
    }
}
