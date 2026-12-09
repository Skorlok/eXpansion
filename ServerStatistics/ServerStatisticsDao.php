<?php

namespace ManiaLivePlugins\eXpansion\ServerStatistics;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;

class ServerStatisticsDao
{
    /** @var Connection */
    private $db;

    /**  @param Connection $db */
    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public function installSchema()
    {
        if ($this->db->tableExists('exp_server_stats')) {
            return;
        }

        $this->db->execute(
            'CREATE TABLE exp_server_stats ('
            . 'server_login VARCHAR(50) NOT NULL, '
            . 'server_gamemode INT NOT NULL, '
            . 'server_nbPlayers INT NOT NULL, '
            . 'server_nbSpec INT NOT NULL, '
            . 'server_mlRunTime INT NOT NULL, '
            . 'server_upTime INT NOT NULL, '
            . 'server_load DOUBLE PRECISION NOT NULL, '
            . 'server_ramTotal BIGINT NOT NULL, '
            . 'server_ramFree BIGINT NOT NULL, '
            . 'server_phpRamUsage BIGINT NOT NULL, '
            . 'server_updateDate INT NOT NULL'
            . ')' . $this->db->getPlatform()->getTableOptions()
        );
        $this->db->execute('CREATE INDEX exp_server_stats_login ON exp_server_stats (server_login, server_updateDate)');
    }

    /**
     * @param string $serverLogin
     * @param array $stats
     * @param int $date
     */
    public function addStats($serverLogin, array $stats, $date)
    {
        $this->db->execute(
            'INSERT INTO exp_server_stats (server_login, server_gamemode, server_nbPlayers, server_nbSpec, server_mlRunTime, server_upTime, server_load, server_ramTotal, server_ramFree, server_phpRamUsage, server_updateDate)'
            . ' VALUES (:server_login, :server_gamemode, :server_nbPlayers, :server_nbSpec, :server_mlRunTime, :server_upTime, :server_load, :server_ramTotal, :server_ramFree, :server_phpRamUsage, :server_updateDate)',
            array(
                'server_login' => (string)$serverLogin,
                'server_gamemode' => (int)isset($stats['gameMode']) ? $stats['gameMode'] : 0,
                'server_nbPlayers' => (int)isset($stats['nbPlayers']) ? $stats['nbPlayers'] : 0,
                'server_nbSpec' => (int)isset($stats['nbSpec']) ? $stats['nbSpec'] : 0,
                'server_mlRunTime' => (int)isset($stats['mlRunTime']) ? $stats['mlRunTime'] : 0,
                'server_upTime' => (int)isset($stats['upTime']) ? $stats['upTime'] : 0,
                'server_load' => round((float)isset($stats['load']) ? $stats['load'] : 0, 4),
                'server_ramTotal' => self::bigint(isset($stats['ramTotal']) ? $stats['ramTotal'] : 0),
                'server_ramFree' => self::bigint(isset($stats['ramFree']) ? $stats['ramFree'] : 0),
                'server_phpRamUsage' => self::bigint(isset($stats['phpRamUsage']) ? $stats['phpRamUsage'] : 0),
                'server_updateDate' => (int)$date)
        );
    }

    /** @param int $date */
    public function deleteStatsBefore($date)
    {
        $this->db->execute('DELETE FROM exp_server_stats WHERE server_updateDate < ?', array((int)$date));
    }

    /**
     * @param string $serverLogin
     * @param int $since
     *
     * @return array
     */
    public function getHistory($serverLogin, $since)
    {
        $rows = $this->db->fetchAll(
            'SELECT server_updateDate AS stat_date, server_nbPlayers AS players, server_nbSpec AS specs, server_load AS load_avg, server_ramTotal AS ram_total, server_ramFree AS ram_free, server_phpRamUsage AS php_ram'
            . ' FROM exp_server_stats WHERE server_login = :server AND server_updateDate > :since'
            . ' ORDER BY server_updateDate',
            array('server' => (string)$serverLogin, 'since' => (int)$since)
        );

        $history = array();
        foreach ($rows as $row) {
            $history[] = array(
                'date' => (int)$row['stat_date'],
                'players' => (int)$row['players'],
                'specs' => (int)$row['specs'],
                'load' => (float)$row['load_avg'],
                'ram_total' => self::bigint($row['ram_total']),
                'ram_free' => self::bigint($row['ram_free']),
                'php_ram' => self::bigint($row['php_ram'])
            );
        }

        return $history;
    }

    /**
     * @param string $serverLogin
     *
     * @return array
     */
    public function getAverages($serverLogin)
    {
        $row = $this->db->fetchRow(
            'SELECT AVG(server_nbPlayers) AS players, AVG(server_nbSpec) AS specs FROM exp_server_stats WHERE server_login = ?',
            array((string)$serverLogin)
        );

        return array(
            'players' => $row['players'] === null ? null : round((float)$row['players'], 2),
            'specs' => $row['specs'] === null ? null : round((float)$row['specs'], 2)
        );
    }

    /** @return array */
    public function getPlayerTotals()
    {
        $row = $this->db->fetchRow('SELECT COUNT(*) AS players, COUNT(DISTINCT player_nation) AS zones, SUM(player_timeplayed) AS time_played FROM exp_players');

        return array(
            'players' => (int)$row['players'],
            'zones' => (int)$row['zones'],
            'timePlayed' => self::bigint($row['time_played'])
        );
    }

    /**
     * @param mixed $value
     *
     * @return int|float
     */
    private static function bigint($value)
    {
        $value = round((float)$value);

        return $value <= PHP_INT_MAX ? (int)$value : $value;
    }
}
