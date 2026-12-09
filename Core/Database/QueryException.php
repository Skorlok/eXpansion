<?php

namespace ManiaLivePlugins\eXpansion\Core\Database;

class QueryException extends DatabaseException
{
    /** @var string */
    protected $sql;

    /** @var string|null */
    protected $driverCode;

    /**
     * @param string $message
     * @param string $sql
     * @param string|int|null $driverCode
     * @param \Exception|null $previous
     */
    public function __construct($message, $sql = '', $driverCode = null, $previous = null)
    {
        parent::__construct(
            $message,
            is_numeric($driverCode) ? (int)$driverCode : 0,
            $previous instanceof \Exception ? $previous : null
        );
        $this->sql = (string)$sql;
        $this->driverCode = ($driverCode === null || $driverCode === '') ? null : (string)$driverCode;
    }

    /** @return string */
    public function getSql()
    {
        return $this->sql;
    }

    /** @return string|null */
    public function getDriverCode()
    {
        return $this->driverCode;
    }
}
