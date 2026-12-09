<?php

namespace ManiaLivePlugins\eXpansion\Maps;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;

class MapsDao
{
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
     * @return bool
     */
    public function playerExists($login)
    {
        return $this->db->fetchRow('SELECT player_login FROM exp_players WHERE player_login = ?', array((string)$login)) !== null;
    }

    /**
     * @param string $login
     *
     * @return int
     */
    public function countPlayerRecords($login)
    {
        return (int)$this->db->fetchValue(
            'SELECT COUNT(*) FROM exp_records WHERE record_playerlogin = ? AND record_valid = 1',
            array((string)$login)
        );
    }

    /**
     * @param string $login
     *
     * @return bool[]
     */
    public function getRatedMaps($login)
    {
        $uids = $this->db->fetchColumn('SELECT uid FROM exp_ratings WHERE login = ?', array((string)$login));

        $rated = array();
        foreach ($uids as $uid) {
            $rated[$uid] = true;
        }

        return $rated;
    }

    /**
     * @param string[] $uids
     *
     * @return array
     */
    public function getMapsInfo(array $uids)
    {
        if (empty($uids)) {
            return array();
        }

        $rows = $this->db->fetchAll(
            'SELECT challenge_uid, challenge_authorTime, challenge_silverTime, challenge_bronzeTime, challenge_lapRace, challenge_mood FROM exp_maps WHERE challenge_uid IN (:uids)',
            array('uids' => array_map('strval', array_values($uids)))
        );

        $maps = array();
        foreach ($rows as $row) {
            $maps[$row['challenge_uid']] = array(
                'authorTime' => (int)$row['challenge_authortime'],
                'silverTime' => (int)$row['challenge_silvertime'],
                'bronzeTime' => (int)$row['challenge_bronzetime'],
                'lapRace' => (bool)$row['challenge_laprace'],
                'mood' => (string)$row['challenge_mood'],
            );
        }

        return $maps;
    }
}
