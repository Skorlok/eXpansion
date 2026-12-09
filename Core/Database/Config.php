<?php

namespace ManiaLivePlugins\eXpansion\Core\Database;

class Config extends \ManiaLive\Utilities\Singleton
{
    /** @var string|null */
    public $type = null;

    /** @var string|null */
    public $host = null;

    /** @var int|null */
    public $port = null;

    /** @var string|null */
    public $username = null;

    public $password = '';

    public $database = 'expansion';

    /** @var string|null */
    public $path = null;

    public $timeout = 5;

    /**
     * @return array
     */
    public function toArray()
    {
        $params = array(
            'type' => $this->type === null ? 'mysql' : $this->type,
            'host' => $this->host,
            'port' => $this->port,
            'username' => $this->username,
            'password' => $this->password,
            'database' => $this->database,
            'path' => $this->path,
        );

        $params['timeout'] = $this->timeout;

        return $params;
    }
}
