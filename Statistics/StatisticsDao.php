<?php

namespace ManiaLivePlugins\eXpansion\Statistics;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;

class StatisticsDao
{
    private static $LIMIT = 1000;

    /** @var Connection */
    private $db;

    /** @param Connection $db */
    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    /**
     * @param string $login
     *
     * @return array|null
     */
    public function findPlayer($login)
    {
        $row = $this->db->fetchRow(
            'SELECT player_login, player_nickname, player_wins, player_updated FROM exp_players WHERE player_login = ?',
            array((string)$login)
        );
        if ($row === null) {
            $row = $this->db->fetchRow(
                'SELECT player_login, player_nickname, player_wins, player_updated FROM exp_players WHERE LOWER(player_login) = LOWER(?) ORDER BY player_login LIMIT 1',
                array((string)$login)
            );
        }

        return $row;
    }

    /**
     * @param string $serverLogin
     *
     * @return array|null
     */
    public function getTopIncome($serverLogin)
    {
        if (!$this->db->tableExists('exp_planet_transaction')) {
            return null;
        }

        return $this->db->fetchAll(
            'SELECT transaction_plugin AS plugin, transaction_subject AS subject, SUM(transaction_amount) AS total_planets'
            . ' FROM exp_planet_transaction WHERE transaction_toLogin = :server'
            . ' GROUP BY transaction_plugin, transaction_subject'
            . ' ORDER BY total_planets DESC LIMIT ' . self::$LIMIT,
            array('server' => (string)$serverLogin)
        );
    }

    /**
     * @param string|null $serverLogin
     *
     * @return array|null
     */
    public function getTopDonatorsByAmount($serverLogin = null)
    {
        return $this->getTopDonators('SUM(t.transaction_amount) AS total_planets', 'total_planets', $serverLogin);
    }

    /**
     * @param string|null $serverLogin
     *
     * @return array[]|null
     */
    public function getTopDonatorsByCount($serverLogin = null)
    {
        return $this->getTopDonators('COUNT(*) AS nb', 'nb', $serverLogin);
    }

    /**
     * @param string $aggregate
     * @param string $alias
     * @param string|null $serverLogin
     *
     * @return array|null
     */
    private function getTopDonators($aggregate, $alias, $serverLogin)
    {
        if (!$this->db->tableExists('exp_planet_transaction')) {
            return null;
        }

        $params = array();
        $where = 't.transaction_subject = \'server_donation\'';
        if ($serverLogin !== null) {
            $where .= ' AND t.transaction_toLogin = :server';
            $params['server'] = (string)$serverLogin;
        }

        return $this->db->fetchAll(
            'SELECT t.transaction_fromLogin AS login, p.player_nickname AS nickname, ' . $aggregate
            . ' FROM exp_planet_transaction t JOIN exp_players p ON p.player_login = t.transaction_fromLogin'
            . ' WHERE ' . $where
            . ' GROUP BY t.transaction_fromLogin, p.player_nickname'
            . ' ORDER BY ' . $alias . ' DESC, login LIMIT ' . self::$LIMIT,
            $params
        );
    }

    /** @return array */
    public function getTopWinners()
    {
        return $this->db->fetchAll('SELECT player_login AS login, player_nickname AS nickname, player_wins AS wins FROM exp_players WHERE player_wins > 0 ORDER BY wins DESC, login LIMIT ' . self::$LIMIT);
    }

    /** @return array */
    public function getTopOnlineTime()
    {
        return $this->db->fetchAll('SELECT player_login AS login, player_nickname AS nickname, player_timeplayed AS total_time FROM exp_players ORDER BY total_time DESC, login LIMIT ' . self::$LIMIT);
    }

    /**
     * @param int|null $now
     *
     * @return array
     */
    public function getTopActive($now = null)
    {
        $rows = $this->db->fetchAll('SELECT player_login AS login, player_nickname AS nickname, player_updated FROM exp_players ORDER BY player_updated DESC, login LIMIT ' . self::$LIMIT);

        $now = $now === null ? time() : (int)$now;
        $today = mktime(0, 0, 0, (int)date('n', $now), (int)date('j', $now), (int)date('Y', $now));
        foreach ($rows as $i => $row) {
            $updated = (int)$row['player_updated'];
            $day = mktime(0, 0, 0, (int)date('n', $updated), (int)date('j', $updated), (int)date('Y', $updated));
            $rows[$i] = array(
                'login' => $row['login'],
                'nickname' => $row['nickname'],
                'days' => (int)round(($today - $day) / 86400)
            );
        }

        return $rows;
    }

    /** @return array|null */
    public function getTopPlayTime()
    {
        if (!$this->db->tableExists('exp_records')) {
            return null;
        }

        // "* 1.0": corrige un bug de Postgre avec un overflow sur le int 32 bits
        $rows = $this->db->fetchAll(
            'SELECT p.player_login AS login, p.player_nickname AS nickname,'
            . ' SUM(r.record_nbFinish * 1.0 * r.record_avgScore) / 1000 AS total_time'
            . ' FROM exp_records r JOIN exp_players p ON p.player_login = r.record_playerlogin'
            . ' WHERE r.record_nbFinish > 0'
            . ' GROUP BY p.player_login, p.player_nickname'
            . ' ORDER BY total_time DESC, login LIMIT ' . self::$LIMIT
        );

        foreach ($rows as $i => $row) {
            $rows[$i]['total_time'] = (int)floor((float)$row['total_time']);
        }

        return $rows;
    }

    /** @return array|null */
    public function getTopRecordCount()
    {
        if (!$this->db->tableExists('exp_records')) {
            return null;
        }

        $valid = $this->db->columnExists('exp_records', 'record_valid') ? ' WHERE r.record_valid = 1' : '';

        return $this->db->fetchAll(
            'SELECT p.player_login AS login, p.player_nickname AS nickname, COUNT(DISTINCT r.record_challengeuid) AS nb FROM exp_records r JOIN exp_players p ON p.player_login = r.record_playerlogin'
            . $valid
            . ' GROUP BY p.player_login, p.player_nickname ORDER BY nb DESC, login LIMIT ' . self::$LIMIT);
    }

    /** @return array|null */
    public function getTopFinishes()
    {
        if (!$this->db->tableExists('exp_records')) {
            return null;
        }

        return $this->db->fetchAll(
            'SELECT p.player_login AS login, p.player_nickname AS nickname, SUM(r.record_nbFinish) AS nb'
            . ' FROM exp_records r JOIN exp_players p ON p.player_login = r.record_playerlogin'
            . ' GROUP BY p.player_login, p.player_nickname'
            . ' HAVING SUM(r.record_nbFinish) > 0'
            . ' ORDER BY nb DESC, login LIMIT ' . self::$LIMIT
        );
    }

    /** @return array|null */
    public function getTopVoters()
    {
        if (!$this->db->tableExists('exp_ratings')) {
            return null;
        }

        return $this->db->fetchAll(
            'SELECT p.player_login AS login, p.player_nickname AS nickname, COUNT(*) AS nb'
            . ' FROM exp_ratings r JOIN exp_players p ON p.player_login = r.login'
            . ' GROUP BY p.player_login, p.player_nickname'
            . ' ORDER BY nb DESC, login LIMIT ' . self::$LIMIT
        );
    }

    /** @return array|null */
    public function getFinishesByNation()
    {
        if (!$this->db->tableExists('exp_records')) {
            return null;
        }

        return $this->db->fetchAll(
            'SELECT p.player_nation AS nation, SUM(r.record_nbFinish) AS nb'
            . ' FROM exp_records r JOIN exp_players p ON p.player_login = r.record_playerlogin'
            . ' GROUP BY p.player_nation'
            . ' HAVING SUM(r.record_nbFinish) > 0'
            . ' ORDER BY nb DESC LIMIT ' . self::$LIMIT
        );
    }

    /** @return array */
    public function getOnlineTimeByNation()
    {
        return $this->db->fetchAll('SELECT player_nation AS nation, SUM(player_timeplayed) AS total_time FROM exp_players GROUP BY player_nation ORDER BY total_time DESC LIMIT ' . self::$LIMIT);
    }

    /** @return array */
    public function getWinsByNation()
    {
        return $this->db->fetchAll('SELECT player_nation AS nation, SUM(player_wins) AS nb FROM exp_players GROUP BY player_nation HAVING SUM(player_wins) > 0 ORDER BY nb DESC LIMIT ' . self::$LIMIT);
    }

    /** @return array */
    public function getPlayersByNation()
    {
        return $this->db->fetchAll('SELECT player_nation AS nation, COUNT(*) AS nb FROM exp_players GROUP BY player_nation ORDER BY nb DESC LIMIT ' . self::$LIMIT);
    }
}
