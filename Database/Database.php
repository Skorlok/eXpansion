<?php

namespace ManiaLivePlugins\eXpansion\Database;

use ManiaLivePlugins\eXpansion\Helpers\Formatting as StringFormatting;
use ManiaLivePlugins\eXpansion\AdminGroups\AdminGroups;
use ManiaLivePlugins\eXpansion\AdminGroups\Permission;
use ManiaLivePlugins\eXpansion\Core\types\ExpPlugin;
use ManiaLivePlugins\eXpansion\Core\Core;
use ManiaLivePlugins\eXpansion\Core\Database\Database as DatabaseLayer;
use ManiaLivePlugins\eXpansion\Gui\Gui;
use ManiaLivePlugins\eXpansion\Gui\ManiaLink\Window;
use ManiaLivePlugins\eXpansion\Helpers\ArrayOfObj;
use ManiaLivePlugins\eXpansion\Helpers\Formatting;
use ManiaLivePlugins\eXpansion\Helpers\GBXChallMapFetcher;
use ManiaLivePlugins\eXpansion\Helpers\Helper;
use Maniaplanet\DedicatedServer\Structures\GameInfos;
use ManiaLivePlugins\eXpansion\Database\Structures\DbPlayer;

/**
 * Description of Database
 *
 * @author oliverde8
 */
class Database extends ExpPlugin
{
    private $config;
    private $updateServerChallengesPending = false;

    /** @var DatabaseDao */
    private $dao;

    /** @var Window */
    private $maintainanceWindow;

    /** @var Window */
    private $backupRestoreWindow;

    public function eXpOnInit()
    {
        $this->config = Config::getInstance();
    }

    public function eXpOnLoad()
    {
        parent::eXpOnLoad();
        try {
            $this->dao = new DatabaseDao(DatabaseLayer::getConnection());
            $this->dao->installSchema();
        } catch (\Exception $e) {
            $this->dumpException("There seems be a problem while establishing the database connection.", $e);
            die();
        }
        $this->enableDedicatedEvents();
        $this->enableTickerEvent();

        foreach ($this->storage->players as $login => $player) { // get players
            $this->onPlayerConnect($login, false);
        }
        foreach ($this->storage->spectators as $login => $player) { // get spectators
            $this->onPlayerConnect($login, false);
        }

        $this->setPublicMethod('getPlayer');
        $this->setPublicMethod('showDbMaintenance');
        $this->updateServerChallenges();
        // add admin command ;)
        $cmd = AdminGroups::addAdminCommand('dbtools', $this, 'showDbMaintenance', Permission::SERVER_DATABASE);
        $cmd->setHelp('shows administrative window for database');
        $cmd->setMinParam(0);

        $this->maintainanceWindow = new Window("Database\Gui\Windows\Maintainance.xml");
        $this->maintainanceWindow->setName("DbMaintainance");
        $this->maintainanceWindow->setSize(160, 100);
        $this->maintainanceWindow->setTitle("Database Maintenance");

        $this->backupRestoreWindow = new Window("Database\Gui\Windows\BackupRestore.xml");
        $this->backupRestoreWindow->setName("DbBackupRestore");
        $this->backupRestoreWindow->setSize(160, 100);
        $this->backupRestoreWindow->setTitle('Database Backup and Restore');
    }

    public function eXpOnReady()
    {
        $this->registerManialinkCallback('maintainanceTruncate', true);
        $this->registerManialinkCallback('maintainanceRepair', true);
        $this->registerManialinkCallback('maintainanceOptimize', true);
        $this->registerManialinkCallback('maintainanceBackup', true);
        $this->registerManialinkCallback('restoreFile', false, true);
        $this->registerManialinkCallback('deleteFile', false, true);
        $this->registerManialinkCallback('createBackup', true);
    }

    public function onSettingsChanged(\ManiaLivePlugins\eXpansion\Core\types\config\Variable $var)
    {
        $this->config = Config::getInstance();
    }

    public function onTick()
    {
        if ($this->updateServerChallengesPending) {
            $this->updateServerChallenges();
        }
        if ($this->config->enableBackup) {
            if (time() % (60 * 15) == 0) { // check every 15 minutes
                $var = MetaData::getInstance()->getVariable('autoBackupFiles');
                $params = $var->getRawValue();

                // check if we need to do a backup
                $lastBackupTime = 0;
                if (!empty($params)) {
                    $backupTimes = array_keys($params);
                    $lastBackupTime = end($backupTimes);
                }
                if (time() - $lastBackupTime < ($this->config->backupInterval * 60 * 60)) {
                    return;
                }

                $name = $this->storage->serverLogin . "_" . date("Y-m-d_H-i");
                if (!$this->createBackup(null, array("filename" => $name))) {
                    return;
                }

                $params[time()] = $name . ".json";

                $retention = intval($this->config->backupRetention);
                if ($retention < 1) {
                    $retention = 1;
                }
                $cutoff = time() - ($retention * 24 * 60 * 60); // in days
                foreach ($params as $time => $filename) {
                    if ($time < $cutoff) {
                        unset($params[$time]);
                        $filePath = "./backup/" . $filename;
                        if (file_exists($filePath)) {
                            unlink($filePath);
                        }
                    }
                }

                $var->setRawValue($params);
                \ManiaLivePlugins\eXpansion\Core\ConfigManager::getInstance()->check();
            }
        }
    }

    public function onPlayerConnect($login, $isSpec)
    {
        $row = $this->dao->getPlayer($login);
        // get player data
        $time = \time();
        $player = $this->storage->getPlayerObject($login);
        $player->lastTimeUpdate = $time;

        if ($row === null) {
            $this->dao->insertPlayer($player->login, $player->nickName, $time, $player->iPAddress, $player->path);

            $dbPlayer = new DbPlayer($player->login, 0, $time, 0);
        } else {
            $this->dao->updatePlayerConnection($login, $player->nickName, $time, $player->iPAddress, $player->path);

            $dbPlayer = new DbPlayer($player->login, $row->player_timeplayed, $time, $row->player_wins);
        }
        $this->storage->dbPlayers[$login] = $dbPlayer;
    }

    public function onPlayerDisconnect($login, $reason = null)
    {
        $this->updatePlayTime($this->storage->getDisconnectPlayerObject($login));
        unset($this->storage->dbPlayers[$login]);
    }

    public function onEndMatch($rankings, $winnerTeamOrMap)
    {
        $winner = ArrayOfObj::getObjbyPropValue(Core::$rankings, "rank", "1");
        if (sizeof($this->storage->players) > 1 && $this->eXpGetCurrentCompatibilityGameMode() != GameInfos::GAMEMODE_TEAM && !Core::$useTeams && $winner && $winner->bestTime != -1) {
            $this->incrementWins($winner);
        }

        foreach ($this->storage->players as $login => $player) { // get players
            $this->updatePlayTime($player);
        }

        foreach ($this->storage->spectators as $login => $player) { // get spectators
            $this->updatePlayTime($player);
        }
    }

    public function onMapListModified($curMapIndex, $nextMapIndex, $isListModified)
    {
        $this->updateServerChallengesPending = true;
    }

    public function onBeginMap($map, $warmUp, $matchContinuation)
    {
        $current = $this->storage->currentMap;
        if (!$this->storage->isRelay && $current->lapRace && $current->nbCheckpoints > 0) {
            $this->dao->updateMapLaps($current->uId, $current->nbLaps, $current->nbCheckpoints);
        }
    }

    /**
     * @param \Maniaplanet\DedicatedServer\Structures\Map[] $mapsByUid
     */
    private function updateMapsLaps(array $mapsByUid)
    {
        try {
            $uids = $this->dao->getLapMapsWithoutLaps(array_keys($mapsByUid));
        } catch (\Exception $e) {
            $this->dumpException("Error while reading the laps of the maps", $e);
            return;
        }

        $directory = rtrim(Helper::getPaths()->getDefaultMapPath(), '/\\') . DIRECTORY_SEPARATOR;
        foreach ($uids as $uid) {
            if (!isset($mapsByUid[$uid]) || !is_file($directory . $mapsByUid[$uid]->fileName)) {
                continue;
            }

            try {
                $gbx = new GBXChallMapFetcher(true, false, false);
                $gbx->processFile($directory . $mapsByUid[$uid]->fileName);
            } catch (\Exception $e) {
                continue;
            }

            if ($gbx->nbLaps > 0 && $gbx->nbChecks > 0) {
                $this->dao->updateMapLaps($uid, $gbx->nbLaps, $gbx->nbChecks);
            }
        }
    }

    public function updatePlayTime($player)
    {
        $time = time();
        if (empty($player) || (!$player->spectator && $this->storage->isRelay))
            return;

        if (isset($player->lastTimeUpdate)) {
            $this->dao->addPlayTime($player->login, $time - $player->lastTimeUpdate);
        }
        $player->lastTimeUpdate = $time;
    }

    public function updateServerChallenges()
    {
        $this->updateServerChallengesPending = false;
        if ($this->storage->isRelay) {
            return;
        }
        //get database challenges
        $mapsByUid = array();
        foreach ($this->storage->maps as $map) {
            $mapsByUid[$map->uId] = $map;

            if (!isset($map->strippedName)) {
                $map->strippedName = Formatting::stripStyles($map->name);
            }
        }

        $allMapsByUid = $mapsByUid;

        try {
            $addTimes = $this->dao->getMapAddTimes(array_keys($mapsByUid));
        } catch (\Exception $e) {
            $this->dumpException("Error while updating server challenges", $e);
            return;
        }

        foreach ($addTimes as $uid => $addTime) {
            if (isset($mapsByUid[$uid])) {
                $mapsByUid[$uid]->addTime = $addTime;
                unset($mapsByUid[$uid]);
            }
        }

        $count = count($mapsByUid);

        if (!empty($mapsByUid)) {
            $this->console("Found " . $count . " new maps to add to database.");
            $inserted = 0;
            foreach ($mapsByUid as $map) {
                $this->insertMap($map);
                $map->addTime = time();
                $inserted++;
                if ($inserted % 100 === 0) {
                    $this->console("Adding maps to database: " . $inserted . " / " . $count . "...");
                }
            }
            $this->console("Done adding maps to database: " . $inserted . " / " . $count . ".");
        }

        $current = $this->storage->currentMap;
        if ($current && $current->lapRace && $current->nbCheckpoints > 0) {
            $this->dao->updateMapLaps($current->uId, $current->nbLaps, $current->nbCheckpoints);
        }
        $this->updateMapsLaps($allMapsByUid);
    }

    public function insertMap($data)
    {
        if (empty($data->mood)) {
            $connection = $this->connection;
            try {
                $data = $connection->getMapInfo($data->fileName);
            } catch (\Exception $e) {
            }
        }

        $this->dao->insertMap($data, StringFormatting::stripStyles($data->name), time());
    }

    /**
     * @param string $login
     *
     * @return DbPlayer|\stdClass|null
     */
    public function getPlayer($login)
    {
        if (isset($this->storage->dbPlayers[$login])) {
            return $this->storage->dbPlayers[$login];
        }

        return $this->dao->getPlayer($login);
    }

    public function incrementWins($player)
    {
        $this->dao->incrementWins($player->login);
        if ($this->config->showWins) {
            $w = $this->dao->getWins($player->login);

            $msg_pub = eXpGetMessage('#rank#Congratulations to #variable#%1$s#rank# for their #variable#%2$s#rank# win!');
            $msg_self = eXpGetMessage('#rank#Congratulations for your #variable#%1$s#rank# win!');

            $wins = $this->numberize($w);
            if ($w <= 100 && $w % 10 == 0) {
                $this->eXpChatSendServerMessage($msg_pub, null, array(StringFormatting::stripCodes($player->cleanNickName, "wosnm"), $wins));
            } elseif ($w % 25 == 0) {
                $this->eXpChatSendServerMessage($msg_pub, null, array(StringFormatting::stripCodes($player->cleanNickName, "wosnm"), $wins));
            } else {
                if (isset($this->storage->players[$player->login]) || isset($this->storage->spectators[$player->login])) {
                    $this->eXpChatSendServerMessage($msg_self, $player->login, array($wins));
                }
            }
        }
    }

    public function numberize($num)
    {
        if ($num >= 10 && $num <= 20) {
            $num = $num . 'th';
        } elseif (substr($num, -1) == 1) {
            $num = $num . 'st';
        } elseif (substr($num, -1) == 2) {
            $num = $num . 'nd';
        } elseif (substr($num, -1) == 3) {
            $num = $num . 'rd';
        } else {
            $num = $num . 'th';
        }

        return $num;
    }

    public function showDbMaintenance($login)
    {
        if (!AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return;
        }
        $tables = array();
        foreach ($this->dao->getTables() as $table) {
            $tables[] = array(
                'name' => $table,
                'text' => $this->maintainanceWindow->handleSpecialChars($table),
            );
        }
        $this->maintainanceWindow->setParam("tables", $tables);
        $this->maintainanceWindow->show($login);
    }

    /**
     * @param array $params
     *
     * @return string[]
     */
    private function getCheckedTables($params)
    {
        $existing = $this->dao->getTables();
        $tables = array();
        foreach ($params as $key => $value) {
            if (strpos($key, 'cb_') === 0 && $value == '1' && in_array(strtolower(substr($key, 3)), $existing, true)) {
                $tables[] = substr($key, 3);
            }
        }

        return $tables;
    }

    public function maintainanceRepair($login, $params = array())
    {
        if (!AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return;
        }
        foreach ($this->getCheckedTables($params) as $tableName) {
            try {
                $status = $this->dao->repairTable($tableName);
            } catch (\Exception $e) {
                $this->connection->chatSendServerMessage("Error while repairing table " . $tableName . ": " . $e->getMessage(), $login);
                continue;
            }
            if ($status === null) {
                $this->connection->chatSendServerMessage("Repairing tables is only available on MySQL and MariaDB.", $login);
                return;
            }
            $this->connection->chatSendServerMessage("Table " . $tableName . " repaired with " . $status, $login);
        }
    }

    public function maintainanceOptimize($login, $params = array())
    {
        if (!AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return;
        }
        foreach ($this->getCheckedTables($params) as $tableName) {
            try {
                $status = $this->dao->optimizeTable($tableName);
            } catch (\Exception $e) {
                $this->connection->chatSendServerMessage("Error while optimizing table " . $tableName . ": " . $e->getMessage(), $login);
                continue;
            }
            $this->connection->chatSendServerMessage("Table " . $tableName . " Optimized with " . $status, $login);
        }
    }

    public function maintainanceTruncate($login, $params = array())
    {
        if (!AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return;
        }
        foreach ($this->getCheckedTables($params) as $tableName) {
            try {
                $this->dao->truncateTable($tableName);
            } catch (\Exception $e) {
                $this->connection->chatSendServerMessage("Error while clearing table " . $tableName . ": " . $e->getMessage(), $login);
                continue;
            }
            $this->connection->chatSendServerMessage('Table \'$0d0' . $tableName . '$fff\' contents is now $d00CLEARED$fff!', $login);
        }
    }

    public function maintainanceBackup($login, $params = array())
    {
        if (!AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return;
        }
        $this->showBackupRestore($login);
    }

    public function eXpOnUnload()
    {
        if ($this->maintainanceWindow !== null) {
            $this->maintainanceWindow->erase();
        }
        $this->maintainanceWindow = null;

        if ($this->backupRestoreWindow !== null) {
            $this->backupRestoreWindow->erase();
        }
        $this->backupRestoreWindow = null;
    }

    public function showBackupRestore($login)
    {
        if (!AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return;
        }

        if (!is_dir("./backup")) {
            if (!mkdir("./backup", 0777)) {
                $this->connection->chatSendServerMessage("Error while creating backup folder", $login);
                return;
            }
        }

        $files = scandir("./backup");

        $items = array();
        $data  = array();
        $i     = 0;
        foreach ($files === false ? array() : $files as $name) {
            if (!preg_match('/^[^.].*\.(json|sql)$/i', $name)) {
                continue;
            }
            $items[$i] = array(Gui::fixString($name));
            $data[$i]  = array(
                -1,
                'exp:eXpansion.Database:restoreFile:' . $name,
                'exp:eXpansion.Database:deleteFile:' . $name,
            );
            $i++;
        }

        $this->backupRestoreWindow->setParam('backupItems', $items);
        $this->backupRestoreWindow->setParam('backupData', $data);
        $this->backupRestoreWindow->show($login);
    }

    public function restoreFile($login, $file)
    {
        if (!AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return;
        }

        $file = str_replace('–', '-', $file);
        $path = './backup/' . basename($file);
        if (!is_file($path)) {
            $this->connection->chatSendServerMessage("Backup file not found.", $login);
            return;
        }

        try {
            $warnings = $this->dao->restoreBackup($path);
        } catch (\Exception $e) {
            $this->notify($login, "Error while restoring " . basename($path) . ": " . $e->getMessage());
            return;
        }

        $this->notify($login, "Backup restored successfully.");
        foreach ($warnings as $warning) {
            $this->notify($login, $warning);
        }
    }

    public function deleteFile($login, $file)
    {
        if (!AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return;
        }

        $file = str_replace('–', '-', $file);
        $path = './backup/' . basename($file);
        if (is_file($path)) {
            unlink($path);
        }
        $this->connection->chatSendServerMessage("Deleted.", $login);
        $this->showBackupRestore($login);
    }

    /**
     * @param string|null $login
     * @param array $inputboxes
     *
     * @return bool
     */
    public function createBackup($login, $inputboxes = array())
    {
        if ($login !== null && !AdminGroups::hasPermission($login, Permission::SERVER_DATABASE)) {
            return false;
        }

        if (empty($inputboxes['filename'])) {
            $this->notify($login, "No backup filename given, canceling backup!");
            return false;
        }

        if (!is_dir("./backup")) {
            if (!mkdir("./backup", 0777)) {
                $this->notify($login, "Error while creating backup folder");
                return false;
            }
        }

        $name = ltrim(preg_replace('/[^A-Za-z0-9_.-]+/', '_', (string)$inputboxes['filename']), '.');
        if ($name === '') {
            $this->notify($login, "Invalid backup filename, canceling backup!");
            return false;
        }
        $fileName = "./backup/" . $name . ".json";

        if (file_exists($fileName)) {
            $this->notify($login, "Backup file already exists, canceling backup!");
            return false;
        }

        $fileHandler = @fopen($fileName, "wb");
        if ($fileHandler === false) {
            $this->notify($login, "Unable to create the backup file " . $fileName);
            return false;
        }
        $this->notify($login, "Creating database backup...");

        try {
            $this->dao->writeBackup($fileHandler);
            fclose($fileHandler);
        } catch (\Exception $e) {
            fclose($fileHandler);
            unlink($fileName);
            $this->notify($login, "Error while creating the backup: " . $e->getMessage());
            return false;
        }

        $this->notify($login, "Backup Complete!");
        if ($login !== null) {
            $this->showBackupRestore($login);
        }

        return true;
    }

    /**
     * @param string|null $login
     * @param string $message
     */
    private function notify($login, $message)
    {
        $message = preg_replace('/\s+/', ' ', trim($message));
        if ($login === null) {
            $this->console($message);
        } else {
            $this->connection->chatSendServerMessage($message, $login);
        }
    }
}
