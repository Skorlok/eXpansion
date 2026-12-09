<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Driver;

use ManiaLivePlugins\eXpansion\Core\Database\Result;

class MySQLiResult extends Result
{
    /** @var \mysqli_result */
    private $result;

    /** @param \mysqli_result $result */
    public function __construct($result)
    {
        $this->result = $result;
    }

    protected function fetchRaw()
    {
        return mysqli_fetch_assoc($this->result);
    }

    protected function freeRaw()
    {
        mysqli_free_result($this->result);
        $this->result = null;
    }
}
