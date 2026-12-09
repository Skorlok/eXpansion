<?php

namespace ManiaLivePlugins\eXpansion\Widgets_EndRankings;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;

class Widgets_EndRankingsDao
{
    /** @var Connection */
    private $db;

    /** @param Connection $db */
    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    /**
     * @param int $limit
     *
     * @return array
     */
    public function getTopOnlineTime($limit)
    {
        $rows = $this->db->fetchAll('SELECT player_login AS login, player_nickname AS nickname, player_timeplayed AS total_time FROM exp_players ORDER BY total_time DESC, login LIMIT ' . max(0, (int)$limit));
        foreach ($rows as $i => $row) {
            $rows[$i]['total_time'] = (int)$row['total_time'];
        }

        return $rows;
    }

    /**
     * @param string $serverLogin
     * @param int $limit
     *
     * @return array
     */
    public function getTopDonators($serverLogin, $limit)
    {
        $rows = $this->db->fetchAll(
            'SELECT t.transaction_fromLogin AS login, p.player_nickname AS nickname, SUM(t.transaction_amount) AS total_planets'
            . ' FROM exp_planet_transaction t JOIN exp_players p ON p.player_login = t.transaction_fromLogin'
            . ' WHERE t.transaction_toLogin = :server AND t.transaction_subject = \'server_donation\''
            . ' GROUP BY t.transaction_fromLogin, p.player_nickname'
            . ' ORDER BY total_planets DESC, login LIMIT ' . max(0, (int)$limit),
            array('server' => (string)$serverLogin)
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['total_planets'] = (int)$row['total_planets'];
        }

        return $rows;
    }
}
