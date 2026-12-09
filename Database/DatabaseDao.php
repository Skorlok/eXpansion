<?php

namespace ManiaLivePlugins\eXpansion\Database;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;
use ManiaLivePlugins\eXpansion\Core\Database\DatabaseException;
use ManiaLivePlugins\eXpansion\Core\Database\Platform\Platform;

class DatabaseDao
{
    const BACKUP_FORMAT = 'expansion-backup';
    const BACKUP_VERSION = 1;

    // mini cache, pour aller plus vite, 28K maps c'est long
    const INSERT_ROWS = 100; // limite sqlite
    const INSERT_BYTES = 262144; // limite mysql 5

    private static $obsoleteColumns = array(
        'exp_players' => array('player_onlinerights', 'player_nicknameStripped'),
        'exp_maps' => array(
            'mx_trackID', 'mx_userID', 'mx_username', 'mx_uploadedAt', 'mx_updatedAt', 'mx_typeName', 'mx_mapType',
            'mx_titlePack', 'mx_styleName', 'mx_displayCost', 'mx_modName', 'mx_lightMap', 'mx_exeVersion',
            'mx_exeBuild', 'mx_environmentName', 'mx_vehicleName', 'mx_unlimiterRequired', 'mx_routeName',
            'mx_lengthName', 'mx_laps', 'mx_difficultyName', 'mx_replayTypeName', 'mx_replayWRID', 'mx_replayWRTime',
            'mx_replayWRUserID', 'mx_replayWRUsername', 'mx_ratingVoteCount', 'mx_ratingVoteAverage',
            'mx_replayCount', 'mx_trackValue', 'mx_comments', 'mx_commentsCount', 'mx_awardCount',
            'mx_hasScreenshot', 'mx_hasThumbnail', 'challenge_addedby',
        ),
    );

    /** @var Connection */
    private $db;

    /** @param Connection $db */
    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public function installSchema()
    {
        $platform = $this->db->getPlatform();

        if (!$this->db->tableExists('exp_players')) {
            $this->db->execute(
                'CREATE TABLE exp_players ('
                . 'player_login VARCHAR(50) NOT NULL PRIMARY KEY, '
                . 'player_nickname VARCHAR(100) NOT NULL, '
                . 'player_updated INT NOT NULL DEFAULT 0, '
                . 'player_wins INT NOT NULL DEFAULT 0, '
                . 'player_timeplayed INT NOT NULL DEFAULT 0, '
                . 'player_ip VARCHAR(50), '
                . 'player_nation VARCHAR(100)'
                . ')' . $platform->getTableOptions()
            );
        }

        if (!$this->db->tableExists('exp_maps')) {
            $this->db->execute(
                'CREATE TABLE exp_maps ('
                . $platform->getAutoIncrementPrimaryKey('challenge_id') . ', '
                . 'challenge_uid VARCHAR(27) NOT NULL, '
                . 'challenge_name VARCHAR(300) NOT NULL, '
                . 'challenge_nameStripped VARCHAR(100) NOT NULL, '
                . 'challenge_file VARCHAR(200) NOT NULL, '
                . 'challenge_author VARCHAR(30) NOT NULL, '
                . 'challenge_environment VARCHAR(15) NOT NULL, '
                . 'challenge_mood VARCHAR(50) NOT NULL, '
                . 'challenge_bronzeTime INT NOT NULL, '
                . 'challenge_silverTime INT NOT NULL, '
                . 'challenge_goldTime INT NOT NULL, '
                . 'challenge_authorTime INT NOT NULL, '
                . 'challenge_copperPrice INT NOT NULL, '
                . 'challenge_lapRace INT NOT NULL, '
                . 'challenge_nbLaps INT NOT NULL, '
                . 'challenge_nbCheckpoints INT NOT NULL, '
                . 'challenge_addtime INT'
                . ')' . $platform->getTableOptions()
            );
            $this->db->execute('CREATE INDEX exp_maps_uid ON exp_maps (challenge_uid)');
        }

        if ($this->isMySQL()) {
            $this->upgradeLegacyTables();
        }
    }

    private function upgradeLegacyTables()
    {
        $types = $this->db->getColumnTypes('exp_players');
        foreach (array('player_updated', 'player_timeplayed') as $column) {
            if (isset($types[$column]) && $types[$column] === 'mediumint') {
                $this->db->execute('ALTER TABLE exp_players MODIFY ' . $column . ' INT NOT NULL DEFAULT 0');
            }
        }

        foreach (self::$obsoleteColumns as $table => $columns) {
            $existing = $this->db->getColumns($table);
            $drops = array();
            foreach ($columns as $column) {
                if (in_array(strtolower($column), $existing, true)) {
                    $drops[] = 'DROP COLUMN ' . $column;
                }
            }
            if (!empty($drops)) {
                $this->db->execute('ALTER TABLE ' . $table . ' ' . implode(', ', $drops));
            }
        }

        if (!$this->db->indexExists('exp_maps', 'exp_maps_uid') && !$this->db->indexExists('exp_maps', 'challenge_uid')) {
            $this->db->execute('CREATE INDEX exp_maps_uid ON exp_maps (challenge_uid)');
        }
    }

    /**
     * @param string $login
     *
     * @return \stdClass|null
     */
    public function getPlayer($login)
    {
        return $this->db->fetchObject('SELECT * FROM exp_players WHERE player_login = ?', array((string)$login));
    }

    /**
     * @param string $login
     * @param string $nickname
     * @param int $time
     * @param string $ip
     * @param string $nation
     */
    public function insertPlayer($login, $nickname, $time, $ip, $nation)
    {
        $this->db->execute('INSERT INTO exp_players (player_login, player_nickname, player_updated, player_ip, player_nation, player_wins, player_timeplayed)'
        . ' VALUES (:login, :nickname, :updated, :ip, :nation, 0, 0)',
        array(':login' => (string)$login, ':nickname' => self::fit($nickname, 100), ':updated' => (int)$time, ':ip' => self::fit($ip, 50), ':nation' => self::fit($nation, 100)));
    }

    /**
     * @param string $login
     * @param string $nickname
     * @param int $time
     * @param string $ip
     * @param string $nation
     */
    public function updatePlayerConnection($login, $nickname, $time, $ip, $nation)
    {
        $this->db->execute('UPDATE exp_players SET player_nickname = :nickname, player_updated = :updated, player_ip = :ip, player_nation = :nation WHERE player_login = :login',
            array(':login' => (string)$login, ':nickname' => self::fit($nickname, 100), ':updated' => (int)$time, ':ip' => self::fit($ip, 50), ':nation' => self::fit($nation, 100)));
    }

    /**
     * @param string $login
     * @param int $seconds
     */
    public function addPlayTime($login, $seconds)
    {
        $this->db->execute(
            'UPDATE exp_players SET player_timeplayed = player_timeplayed + :seconds WHERE player_login = :login',
            array('seconds' => (int)$seconds, 'login' => (string)$login)
        );
    }

    /** @param string $login */
    public function incrementWins($login)
    {
        $this->db->execute('UPDATE exp_players SET player_wins = player_wins + 1 WHERE player_login = ?', array((string)$login));
    }

    /**
     * @param string $login
     *
     * @return int
     */
    public function getWins($login)
    {
        return (int)$this->db->fetchValue('SELECT player_wins FROM exp_players WHERE player_login = ?', array((string)$login));
    }

    /**
     * @param string[] $uids
     *
     * @return array
     */
    public function getMapAddTimes(array $uids)
    {
        if (empty($uids)) {
            return array();
        }

        $rows = $this->db->fetchAll(
            'SELECT challenge_uid, challenge_addtime FROM exp_maps WHERE challenge_uid IN (:uids)',
            array('uids' => array_map('strval', array_values($uids)))
        );

        $times = array();
        foreach ($rows as $row) {
            $times[$row['challenge_uid']] = $row['challenge_addtime'];
        }

        return $times;
    }

    /**
     * @param \Maniaplanet\DedicatedServer\Structures\Map $map
     * @param string $strippedName
     * @param int $addTime
     */
    public function insertMap($map, $strippedName, $addTime)
    {
        $this->db->execute('INSERT INTO exp_maps'
        . ' (challenge_uid, challenge_name, challenge_nameStripped, challenge_file, challenge_author, challenge_environment, challenge_mood,'
        . ' challenge_bronzeTime, challenge_silverTime, challenge_goldTime, challenge_authorTime, challenge_copperPrice, challenge_lapRace,'
        . ' challenge_nbLaps, challenge_nbCheckpoints, challenge_addtime)'
        . ' VALUES (:uid, :name, :nameStripped, :file, :author, :environment, :mood, :bronzeTime, :silverTime, :goldTime, :authorTime, :copperPrice, :lapRace, :nbLaps, :nbCheckpoints, :addtime)',
            array(
                'uid' => (string)$map->uId,
                'name' => self::fit($map->name, 300),
                'nameStripped' => self::fit($strippedName, 100),
                'file' => self::fit($map->fileName, 200),
                'author' => self::fit($map->author, 30),
                'environment' => self::fit($map->environnement, 15),
                'mood' => self::fit($map->mood, 50),
                'bronzeTime' => (int)$map->bronzeTime,
                'silverTime' => (int)$map->silverTime,
                'goldTime' => (int)$map->goldTime,
                'authorTime' => (int)$map->authorTime,
                'copperPrice' => (int)$map->copperPrice,
                'lapRace' => $map->lapRace ? 1 : 0,
                'nbLaps' => (int)$map->nbLaps,
                'nbCheckpoints' => (int)$map->nbCheckpoints,
                'addtime' => (int)$addTime,
            )
        );
    }

    /**
     * @param string[] $uids
     *
     * @return string[]
     */
    public function getLapMapsWithoutLaps(array $uids)
    {
        if (empty($uids)) {
            return array();
        }

        return $this->db->fetchColumn(
            'SELECT challenge_uid FROM exp_maps WHERE challenge_uid IN (:uids) AND challenge_lapRace = 1 AND (challenge_nbLaps <= 0 OR challenge_nbCheckpoints <= 0)',
            array('uids' => array_map('strval', array_values($uids)))
        );
    }

    /**
     * @param string $uid
     * @param int $nbLaps
     * @param int $nbCheckpoints
     */
    public function updateMapLaps($uid, $nbLaps, $nbCheckpoints)
    {
        $this->db->execute(
            'UPDATE exp_maps SET challenge_nbLaps = :nbLaps, challenge_nbCheckpoints = :nbCheckpoints WHERE challenge_uid = :uid',
            array('nbLaps' => (int)$nbLaps, 'nbCheckpoints' => (int)$nbCheckpoints, 'uid' => (string)$uid)
        );
    }

    /** @return string[] */
    public function getTables()
    {
        return $this->db->getTables();
    }

    /** @param string $table */
    public function truncateTable($table)
    {
        $this->db->truncate($table);
    }

    /**
     * @param string $table
     *
     * @return string
     */
    public function optimizeTable($table)
    {
        if ($this->isMySQL()) {
            return self::statusMessage($this->db->fetchAll($this->db->getPlatform()->getOptimizeTableSql($table)));
        }
        $this->db->optimize($table);

        return 'OK';
    }

    /**
     * @param string $table
     *
     * @return string|null
     */
    public function repairTable($table)
    {
        if (!$this->isMySQL()) {
            return null;
        }
        Platform::assertIdentifier($table);

        return self::statusMessage($this->db->fetchAll('REPAIR TABLE ' . $table));
    }

    /** @param resource $handle */
    public function writeBackup($handle)
    {
        $platform = $this->db->getPlatform();
        self::writeLine($handle, array(
            'format' => self::BACKUP_FORMAT,
            'version' => self::BACKUP_VERSION,
            'engine' => $platform->getName(),
            'date' => date('c'),
        ));

        $total = 0;
        foreach ($this->db->getTables() as $table) {
            $columns = $this->db->getColumns($table);
            self::writeLine($handle, array('table' => $table, 'columns' => $columns));

            $result = $this->db->query('SELECT ' . $this->quoteNames($columns) . ' FROM ' . $platform->quoteIdentifier($table));
            while (($row = $result->fetch()) !== false) {
                self::writeLine($handle, array_values($row), $table);
                $total++;
            }
        }

        self::writeLine($handle, array('end' => true, 'rows' => $total));
    }

    /**
     * @param string $path
     *
     * @return string[]
     * @throws DatabaseException
     */
    public function restoreBackup($path)
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'json') {
            return $this->restoreJson($path);
        }
        if ($extension === 'sql') {
            $this->runSqlFile($path);
            return array();
        }

        throw new DatabaseException('Unsupported backup file: ' . basename($path));
    }

    /**
     * @param string $path
     *
     * @return string[]
     */
    private function restoreJson($path)
    {
        $tables = self::checkJsonBackup($path);

        $restored = array();
        $missingTables = array();
        $missingColumns = array();
        $existing = $this->db->getTables();
        foreach ($tables as $table => $columns) {
            if (!in_array($table, $existing, true)) {
                $missingTables[] = $table;
                continue;
            }
            $restored[$table] = array_intersect($columns, $this->db->getColumns($table));
            foreach (array_diff($columns, $restored[$table]) as $column) {
                $missingColumns[] = $table . '.' . $column;
            }
        }

        $handle = self::open($path);
        $table = null;
        $columns = null;
        $rows = array();
        $size = 0;
        try {
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line === '' || ($line[0] === '[' && $columns === null)) {
                    continue;
                }
                $data = json_decode($line, true);

                if ($line[0] === '[') {
                    $values = array();
                    foreach ($columns as $index => $column) {
                        $values[] = $this->db->quote($data[$index]);
                    }
                    $rows[] = implode(', ', $values);
                    $size += strlen(end($rows));
                    if (count($rows) >= self::INSERT_ROWS || $size >= self::INSERT_BYTES) {
                        $this->insertRows($table, $columns, $rows);
                        $rows = array();
                        $size = 0;
                    }
                } elseif (isset($data['table'])) {
                    $this->endTable($table, $columns, $rows);
                    $table = strtolower($data['table']);
                    $columns = empty($restored[$table]) ? null : $restored[$table];
                    $rows = array();
                    $size = 0;
                    if ($columns !== null) {
                        $this->db->truncate($table);
                    }
                }
            }
            $this->endTable($table, $columns, $rows);
        } catch (\Exception $e) {
            fclose($handle);
            throw new DatabaseException('Restoring the table ' . $table . ' failed, the database is only partially restored: ' . $e->getMessage(), 0, $e);
        }
        fclose($handle);

        $warnings = array();
        if (!empty($missingTables)) {
            $warnings[] = 'Tables not restored, missing in the database: ' . implode(', ', $missingTables);
        }
        if (!empty($missingColumns)) {
            $warnings[] = 'Columns not restored, missing in the database: ' . implode(', ', $missingColumns);
        }

        return $warnings;
    }

    /**
     * @param string $path
     *
     * @return array
     * @throws DatabaseException
     */
    private static function checkJsonBackup($path)
    {
        $tables = array();
        $columns = null;
        $header = false;
        $end = false;
        $rows = 0;
        $number = 0;

        $handle = self::open($path);
        try {
            while (($line = fgets($handle)) !== false) {
                $number++;
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if ($end) {
                    throw self::invalidBackup($number, 'data after the end line');
                }
                $data = json_decode($line, true);
                if (!is_array($data)) {
                    throw self::invalidBackup($number, 'not valid JSON');
                }

                if (!$header) {
                    if (!isset($data['format']) || $data['format'] !== self::BACKUP_FORMAT) {
                        throw self::invalidBackup($number, 'not an eXpansion backup');
                    }
                    if (!isset($data['version']) || $data['version'] !== self::BACKUP_VERSION) {
                        throw self::invalidBackup($number, 'backup made by an unsupported version of eXpansion');
                    }
                    $header = true;
                } elseif ($line[0] === '[') {
                    if ($columns === null) {
                        throw self::invalidBackup($number, 'row outside of a table');
                    }
                    if (count($data) !== count($columns)) {
                        throw self::invalidBackup($number, count($data) . ' values for ' . count($columns) . ' columns');
                    }
                    foreach ($data as $value) {
                        if ($value !== null && !is_scalar($value)) {
                            throw self::invalidBackup($number, 'invalid value');
                        }
                    }
                    $rows++;
                } elseif (isset($data['end'])) {
                    if (!isset($data['rows']) || $data['rows'] !== $rows) {
                        throw self::invalidBackup($number, 'rows are missing');
                    }
                    $end = true;
                } else {
                    if (!isset($data['table'], $data['columns']) || !self::isIdentifier($data['table']) || !is_array($data['columns'])) {
                        throw self::invalidBackup($number, 'invalid table');
                    }
                    $table = strtolower($data['table']);
                    if (isset($tables[$table])) {
                        throw self::invalidBackup($number, 'table ' . $table . ' saved twice');
                    }
                    $columns = array();
                    foreach ($data['columns'] as $column) {
                        if (!self::isIdentifier($column) || in_array(strtolower($column), $columns, true)) {
                            throw self::invalidBackup($number, 'invalid columns for the table ' . $table);
                        }
                        $columns[] = strtolower($column);
                    }
                    $tables[$table] = $columns;
                }
            }
        } catch (\Exception $e) {
            fclose($handle);
            throw $e;
        }
        fclose($handle);

        if (!$end) {
            throw self::invalidBackup($number, 'the file is cut');
        }

        return $tables;
    }

    /**
     * @param string|null $table
     * @param string[]|null $columns
     * @param string[] $rows
     */
    private function endTable($table, $columns, array $rows)
    {
        if ($columns === null) {
            return;
        }
        $this->insertRows($table, $columns, $rows);

        // les IDs sur postgre ne sont pas mis à jour après un insert comme sur mysql
        if ($this->db->getPlatform()->getName() === Platform::PGSQL) {
            $serials = $this->db->fetchColumn(
                'SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_default LIKE \'nextval(%\'',
                array($table)
            );
            foreach ($serials as $column) {
                $this->db->execute(
                    'SELECT setval(pg_get_serial_sequence(?, ?), COALESCE(MAX(' . $this->quoteNames(array($column)) . '), 0) + 1, false) FROM ' . $this->quoteNames(array($table)),
                    array($table, $column)
                );
            }
        }
    }

    /**
     * @param string $table
     * @param string[] $columns
     * @param string[] $rows
     */
    private function insertRows($table, array $columns, array $rows)
    {
        if (empty($rows)) {
            return;
        }

        $sql = 'INSERT INTO ' . $this->db->getPlatform()->quoteIdentifier($table) . ' (' . $this->quoteNames($columns) . ')';
        if ($this->db->getPlatform()->getName() === Platform::SQLITE) {
            $sql .= ' SELECT ' . implode(' UNION ALL SELECT ', $rows);
        } else {
            $sql .= ' VALUES (' . implode('), (', $rows) . ')';
        }
        $this->db->execute($sql);
    }

    /** @param string $path */
    private function runSqlFile($path)
    {
        $handle = self::open($path);
        $statement = '';
        $number = 0;
        try {
            while (($line = fgets($handle)) !== false) {
                if (substr($line, 0, 2) === '--' || trim($line) === '') {
                    continue;
                }
                $statement .= $line;
                if (substr(rtrim($line), -1) === ';') {
                    $number++;
                    $this->db->execute($statement);
                    $statement = '';
                }
            }
        } catch (\Exception $e) {
            fclose($handle);
            throw new DatabaseException('statement ' . $number . ' failed, the database is only partially restored: ' . $e->getMessage(), 0, $e);
        }
        fclose($handle);

        if (trim($statement) !== '') {
            throw new DatabaseException('the file is cut in the middle of a statement, the database wasn\'t changed');
        }
    }

    /**
     * @param string[] $names
     *
     * @return string
     */
    private function quoteNames(array $names)
    {
        $platform = $this->db->getPlatform();
        $quoted = array();
        foreach ($names as $name) {
            $quoted[] = $platform->quoteIdentifier($name);
        }

        return implode(', ', $quoted);
    }

    /**
     * @param mixed $name
     *
     * @return bool
     */
    private static function isIdentifier($name)
    {
        return is_string($name) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
    }

    /**
     * @param int $line
     * @param string $reason
     *
     * @return DatabaseException
     */
    private static function invalidBackup($line, $reason)
    {
        return new DatabaseException('invalid backup file at line ' . $line . ': ' . $reason . ', the database wasn\'t changed');
    }

    /**
     * @param string $path
     *
     * @return resource
     */
    private static function open($path)
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new DatabaseException('unable to read ' . basename($path));
        }

        return $handle;
    }

    /**
     * @param resource $handle
     * @param array $data
     * @param string $table
     */
    private static function writeLine($handle, array $data, $table = '')
    {
        $json = @json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (json_last_error() !== JSON_ERROR_NONE || !is_string($json)) {
            throw new DatabaseException('unable to save a row of the table ' . $table . ' (error ' . json_last_error() . ')');
        }
        self::write($handle, $json . "\n");
    }

    /** @return bool */
    private function isMySQL() // or MariaDB
    {
        $name = $this->db->getPlatform()->getName();

        return $name === Platform::MYSQL || $name === Platform::MARIADB;
    }

    /**
     * @param string|null $value
     * @param int $length
     *
     * @return string
     */
    private static function fit($value, $length)
    {
        $value = (string)$value;

        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    }

    /**
     * @param array $rows
     *
     * @return string
     */
    private static function statusMessage(array $rows)
    {
        $messages = array();
        foreach ($rows as $row) {
            $messages[] = $row['msg_type'] . ': ' . $row['msg_text'];
        }

        return implode(' / ', $messages);
    }

    /**
     * @param resource $handle
     * @param string $data
     */
    private static function write($handle, $data)
    {
        if (fwrite($handle, $data) === false) {
            throw new \Exception('Writting to file failed!', 4);
        }
    }
}
