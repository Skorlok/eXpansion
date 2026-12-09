<?php

namespace ManiaLivePlugins\eXpansion\Endurance;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;

class EnduranceDao
{
    /** @var Connection */
    private $db;

    /** @param Connection $db */
    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public function installSchema()
    {
        if (!$this->db->columnExists('exp_players', 'EnduroPoints')) {
            $this->db->execute('ALTER TABLE exp_players ADD COLUMN EnduroPoints INT NOT NULL DEFAULT 0');
        }
    }

    /** @return array */
    public function getScores()
    {
        $rows = $this->db->fetchAll('SELECT player_login AS login, player_nickname AS nickname, EnduroPoints AS points FROM exp_players WHERE EnduroPoints > 0 ORDER BY points DESC, login');
        foreach ($rows as $i => $row) {
            $rows[$i]['points'] = (int)$row['points'];
        }

        return $rows;
    }

    /**
     * @param string[] $logins
     *
     * @return string[]
     */
    public function getNicknames(array $logins)
    {
        if (empty($logins)) {
            return array();
        }

        $rows = $this->db->fetchAll(
            'SELECT player_login AS login, player_nickname AS nickname FROM exp_players WHERE player_login IN (:logins)',
            array('logins' => self::strings($logins))
        );

        $nicknames = array();
        foreach ($rows as $row) {
            $nicknames[$row['login']] = $row['nickname'];
        }

        return $nicknames;
    }

    /** @param int[] $points */
    public function addPoints(array $points)
    {
        if (empty($points)) {
            return;
        }

        foreach ($points as $login => $amount) {
            $this->db->execute(
                'UPDATE exp_players SET EnduroPoints = EnduroPoints + :points WHERE player_login = :login',
                array('points' => (int)$amount, 'login' => (string)$login)
            );
        }
    }

    public function resetPoints()
    {
        $this->db->execute('UPDATE exp_players SET EnduroPoints = 0 WHERE EnduroPoints <> 0');
    }

    /**
     * @param array $values
     *
     * @return string[]
     */
    private static function strings(array $values)
    {
        return array_map('strval', array_values($values));
    }
}
