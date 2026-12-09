<?php

require_once __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

use ManiaLivePlugins\eXpansion\Core\Database\Database;
use ManiaLivePlugins\eXpansion\Helpers\Console;

ini_set('display_errors', 1);
error_reporting(E_ALL);
gc_enable();

new \setup();

class setup
{

    private $ip = "127.0.0.1";
    private $port = 5000;
    private $user = "SuperAdmin";
    private $pass = "SuperAdmin";
    private $isRemote = false;
    private $admins = array();
    private $connection = null;

    private $db_ip = "127.0.0.1";
    private $db_port = "3306";
    private $db_user = "";
    private $db_pass = "";
    private $db_database = "";

    public function __construct()
    {
        $expansion = <<<'EOT'
   
   

                     __   __                      _             
                     \ \ / /                     (_)            
                  ___ \ ' / _ __   __ _ _ __  ___ _  ___  _ __  
                 / _ \ > < | '_ \ / _` | '_ \/ __| |/ _ \| '_ \ 
                |  __// . \| |_) | (_| | | | \__ \ | (_) | | | |
                 \___/_/ \_\ .__/ \__,_|_| |_|___/_|\___/|_| |_|
...........................| |.........Plugin Pack for Manialive...............
                           |_|                                                  
EOT;
        Console::out($expansion);

        Console::out("\nWelcome to " . Console::b_white . "e" . Console::b_cyan . "X" . Console::b_white . "pansion" . Console::white . " setup\n");
        Console::out("\n");
        $this->tryConnect();
        $this->setAdmins();
        $this->setMySql();
        Console::out(Console::b_green . "Everything is now OK.\n");
        Console::out("Write config.ini file (y)? ");
        if ($this->getInput("y") == "y") {
            $this->writeConfig();

            Console::out(Console::b_green . "Start eXpansion (y)? ");
            if ($this->getInput("y") == "y") {
                exec(PHP_BINARY . " bootstrapper.php");
            }
        } else {
            Console::out("Aborted, config file not modified.");
            exit(1);
        }
    }

    public function getInput($defaultValue = "")
    {
        Console::out(Console::b_yellow);
        $line = trim(fgets(STDIN));
        if ($line == "") {
            echo $defaultValue . "\n";
            return $defaultValue;
        }
        return $line;
    }


    public function tryConnect()
    {
        Console::out(Console::b_green . "Dedicated server connection setup:\n");
        Console::out(Console::white . "Please enter dedicated server ip (127.0.0.1): ");
        $this->ip = $this->getInput("127.0.0.1");
        Console::out(Console::white . "Please enter dedicated xml-rpc port (5000): ");
        $this->port = (int)$this->getInput(5000);
        Console::out(Console::white . "Please enter dedicated user (SuperAdmin): ");
        $this->user = $this->getInput("SuperAdmin");
        Console::out(Console::white . "Please enter dedicated password (SuperAdmin): ");
        $this->pass = $this->getInput("SuperAdmin");
        Console::out(Console::white . "Is the ManiaPlanet dedicated server on a different machine as eXpansion ? (false): ");
        $this->isRemote = in_array(strtolower($this->getInput("false")), array("1", "true", "y", "yes"), true);
        $connection = null;
        try {
            Console::out("Trying to connect...", "Connect", Console::b_green);
            $this->connection = \Maniaplanet\DedicatedServer\Connection::factory($this->ip, $this->port, 5, $this->user, $this->pass);
            $this->connection->isRelayServer();
            Console::success();
            Console::outTm("Connected to server: " . $this->connection->getServerName() . "\n");
        } catch (\Exception $ex) {
            Console::fail();
            Console::out_error($ex->getMessage());
            Console::out("Try again (y)?");
            if ($this->getInput("y") == "y") {
                $this->tryConnect();
            } else {
                Console::out(Console::white . "Setup aborted. No config written.");
                exit(0);
            }
        }
        return;
    }

    public function setAdmins()
    {
        Console::out(Console::b_green . "\nNext we'll setup master admins...\n");
        $players = $this->connection->getPlayerList();
        Console::out("Found " . Console::b_green . count($players) . Console::white . " players at server...\n");
        Console::out("Would you like to go though all players on server to add as master admin (y/" . Console::b_white . "n" . Console::white . "): ");

        if ($this->getInput("n") == "y") {
            $x = 1;
            foreach ($players as $player) {
                Console::outTm("Player:" . $player->nickName . "\n");
                Console::out(Console::white . "[" . $x . "/" . count($players) . "] Add " . $player->login . " as master admin (y/" . Console::b_white . "n" . Console::white . "/cancel)? " . Console::b_yellow);
                $answer = $this->getInput("n");
                if ($answer == "y") {
                    $this->admins[] = $player->login;
                }
                if ($answer == "cancel") {
                    break;
                }
                $x++;
            }
        } else {
            Console::out(Console::white . "Enter in-game login for Masteradmin: " . Console::b_yellow);
            $this->admins[] = $this->getInput("");
        }
    }

    public function setMySql()
    {
        Console::out(Console::b_green . "Next we'll setup mysql-connection...\n");
        Console::out(Console::white . "Create new user and database (y/" . Console::b_white . "n" . Console::white . "/cancel)? ");
        $answer = $this->getInput("n");
        if ($answer == "y") {
            $this->createMySqlUser();
        } elseif ($answer == "cancel") {
            Console::out(Console::white . "Setup aborted. No config written.");
            exit(0);
        } else {
            $this->setMySqlUser();
        }
    }


    public function createMySqlUser()
    {
        Console::out(Console::white . "Please enter mysql server ip (127.0.0.1): ");
        $this->db_ip = $this->getInput("127.0.0.1");
        Console::out(Console::white . "Please enter mysql server port (3306): ");
        $this->db_port = (int)$this->getInput(3306);
        Console::out(Console::white . "Please enter mysql superuser (root): ");
        $user = $this->getInput("root");
        Console::out(Console::white . "Please enter mysql superuser password (empty): ");
        $pass = $this->getInput("");
        try {
            echo Console::white;
            Console::out("Trying to connect...", "MySQLI", Console::b_green);
            $link = @mysqli_connect($this->db_ip, $user, $pass, null, $this->db_port);
            if (!$link) {
                throw new \Exception(mysqli_connect_error());
            }
            Console::ok();
        } catch (\Exception $ex) {
            Console::fail();
            Console::out_error($ex->getMessage());
            Console::out("Try again (y)? ");
            if ($this->getInput("y") == "y") {
                $this->createMySqlUser();
                return;
            } else {
                Console::out(Console::white . "Setup aborted. No config written.");
                exit(0);
            }
        }

        Console::out(Console::white . "Please enter new user name: ");
        $this->db_user = $this->getInput("");
        Console::out(Console::white . "Please enter new user password: ");
        $this->db_pass = $this->getInput("");
        Console::out(Console::white . "Please enter new database name (" . $this->db_user . "): ");
        $this->db_database = $this->getInput($this->db_user);
        try {
            echo Console::white;
            Console::out("Creating user and database", "MySQLI", Console::b_green);

            $database = '`' . str_replace('`', '``', $this->db_database) . '`';
            $user = mysqli_real_escape_string($link, $this->db_user);
            $password = mysqli_real_escape_string($link, $this->db_pass);

            // PHP < 7.4 can't use caching_sha2_password, the default authentication of MySQL 8
            $serverInfo = mysqli_get_server_info($link);
            $isMySql8 = stripos($serverInfo, 'mariadb') === false && version_compare($serverInfo, '8.0.0', '>=');
            $identified = PHP_VERSION_ID < 70400 && $isMySql8
                ? "IDENTIFIED WITH mysql_native_password BY '$password'"
                : "IDENTIFIED BY '$password'";

            $accounts = array();
            foreach (array('%', 'localhost', '127.0.0.1') as $host) {
                $accounts[] = "'$user'@'$host'";
            }

            $this->query($link, "CREATE DATABASE IF NOT EXISTS $database CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            try {
                foreach ($accounts as $account) {
                    $this->query($link, "CREATE USER IF NOT EXISTS $account $identified");
                    $this->query($link, "ALTER USER $account $identified");
                }
            } catch (\Exception $ex) {
                if ($ex->getCode() != 1064) {
                    throw $ex;
                }
                foreach ($accounts as $account) {
                    $this->query($link, "GRANT USAGE ON *.* TO $account IDENTIFIED BY '$password'");
                }
            }
            foreach ($accounts as $account) {
                $this->query($link, "GRANT ALL PRIVILEGES ON $database.* TO $account");
            }
            mysqli_close($link);

            Database::create(array('type' => 'mysql', 'host' => $this->db_ip, 'port' => $this->db_port, 'username' => $this->db_user, 'password' => $this->db_pass, 'database' => $this->db_database))->connect();

            Console::ok();
        } catch (\Exception $ex) {
            Console::fail();
            Console::out_error($ex->getMessage());
            Console::out("Try again (y)? ");
            if ($this->getInput("y") == "y") {
                $this->createMySqlUser();
            } else {
                Console::out(Console::white . "Setup aborted. No config written.");
                exit(0);
            }
        }
    }


    public function setMySqlUser()
    {
        Console::out(Console::white . "Please enter mysql server ip (127.0.0.1): ");
        $this->db_ip = $this->getInput("127.0.0.1");
        Console::out(Console::white . "Please enter mysql server port (3306): ");
        $this->db_port = (int)$this->getInput(3306);
        Console::out(Console::white . "Please enter mysql user (" . $this->db_user . "): ");
        $this->db_user = $this->getInput($this->db_user);
        Console::out(Console::white . "Please enter mysql password: ");
        $this->db_pass = $this->getInput("");
        Console::out("Please enter mysql database name: ");
        $this->db_database = $this->getInput("");

        try {
            echo Console::white;
            Console::out("Trying to connect...", "MySQLI", Console::b_green);
            Database::create(array('type' => 'mysql', 'host' => $this->db_ip, 'port' => $this->db_port, 'username' => $this->db_user, 'password' => $this->db_pass, 'database' => $this->db_database))->connect();
            Console::ok();
        } catch (\Exception $ex) {
            Console::fail();
            Console::out_error($ex->getMessage());
            Console::out("Try again (y)? ");
            if ($this->getInput("y") == "y") {
                $this->setMySqlUser();
            } else {
                Console::out(Console::white . "Setup aborted. No config written.");
                exit(0);
            }
        }
    }


    public function writeConfig()
    {
        $config = ";------------------
; ManiaLive
;------------------

; whether to write console output into a file, default is Off
config.runtimeLog = false
config.maxErrorCount = 15

;------------------
; Dedicated Server
;------------------
server.host = " . $this->ini($this->ip) . "
server.port = " . (int)$this->port . "
server.user = " . $this->ini($this->user) . "
server.password = " . $this->ini($this->pass) . "
server.timeout = 30
server.isRemote = " . ($this->isRemote ? "true" : "false") . "

;------------------
; Database
;------------------
database.host = " . $this->ini($this->db_ip) . "
database.port = " . (int)$this->db_port . "
database.username = " . $this->ini($this->db_user) . "
database.password = " . $this->ini($this->db_pass) . "
database.database = " . $this->ini($this->db_database) . "
database.type = 'mysql'

;------------------
; Master Admins
;------------------
";
        foreach ($this->admins as $admin) {
            $config .= "manialive.admins[] = " . $this->ini($admin) . "\n";
        }

        $filename = __DIR__ . DIRECTORY_SEPARATOR . "config" . DIRECTORY_SEPARATOR . "config.ini";
        if (file_exists($filename)) {
            Console::out("config.ini exists, replace contents (n)?");
            if ($this->getInput("n") != "y") {
                Console::out("Aborted, config file not modified.");
                exit(0);
            }
        }
        file_put_contents($filename, $config);
    }

    private function query($link, $sql)
    {
        try {
            $result = mysqli_query($link, $sql);
        } catch (\Exception $ex) {
            throw new \Exception($ex->getMessage(), (int)$ex->getCode());
        }
        if ($result === false) {
            throw new \Exception(mysqli_error($link), mysqli_errno($link));
        }
    }

    private function ini($value)
    {
        $value = (string)$value;
        if (strpos($value, "'") === false) {
            return "'" . $value . "'";
        }

        return '"' . str_replace(array('\\', '"', '$'), array('\\\\', '\\"', '\\$'), $value) . '"';
    }
}
