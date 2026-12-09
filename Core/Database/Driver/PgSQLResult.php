<?php

namespace ManiaLivePlugins\eXpansion\Core\Database\Driver;

use ManiaLivePlugins\eXpansion\Core\Database\Result;

class PgSQLResult extends Result
{
    /** @var resource|\PgSql\Result */
    private $result;

    /** @param resource|\PgSql\Result $result */
    public function __construct($result)
    {
        $this->result = $result;
    }

    protected function fetchRaw()
    {
        return pg_fetch_assoc($this->result);
    }

    protected function freeRaw()
    {
        pg_free_result($this->result);
        $this->result = null;
    }
}
