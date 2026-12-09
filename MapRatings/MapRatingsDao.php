<?php

namespace ManiaLivePlugins\eXpansion\MapRatings;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;
use ManiaLivePlugins\eXpansion\Core\Database\Platform\Platform;

class MapRatingsDao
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
        $platform = $this->db->getPlatform();

        if (!$this->db->tableExists('exp_ratings')) {
            $this->db->execute(
                'CREATE TABLE exp_ratings ('
                . $platform->getAutoIncrementPrimaryKey('id') . ', '
                . 'uid VARCHAR(27) NOT NULL, '
                . 'login VARCHAR(255) NOT NULL, '
                . 'rating INT NOT NULL'
                . ')' . $platform->getTableOptions()
            );
            $this->db->execute('CREATE INDEX exp_ratings_uid ON exp_ratings (uid, rating)');

            return;
        }

        $name = $platform->getName();
        if ($name === Platform::MYSQL || $name === Platform::MARIADB) {
            $types = $this->db->getColumnTypes('exp_ratings');
            if (isset($types['uid']) && $types['uid'] === 'text') {
                $this->db->execute('ALTER TABLE exp_ratings MODIFY uid VARCHAR(27) NOT NULL');
                $this->db->execute('CREATE INDEX exp_ratings_uid ON exp_ratings (uid, rating)');
            }
        }
    }

    /**
     * @param string[]|null $uids
     *
     * @return array
     */
    public function getAverages($uids = null)
    {
        if ($uids === null) {
            $rows = $this->db->fetchAll('SELECT uid, AVG(rating) AS rating, COUNT(rating) AS total FROM exp_ratings GROUP BY uid');
        } elseif (empty($uids)) {
            return array();
        } else {
            $rows = $this->db->fetchAll(
                'SELECT uid, AVG(rating) AS rating, COUNT(rating) AS total FROM exp_ratings WHERE uid IN (:uids) GROUP BY uid',
                array('uids' => self::strings($uids))
            );
        }

        $averages = array();
        foreach ($rows as $row) {
            $averages[$row['uid']] = array('rating' => self::average($row['rating']), 'total' => (int)$row['total']);
        }

        return $averages;
    }

    /**
     * @param string $uid
     *
     * @return array
     */
    public function getMapAverage($uid)
    {
        $row = $this->db->fetchRow(
            'SELECT AVG(rating) AS rating, COUNT(rating) AS total FROM exp_ratings WHERE uid = ?',
            array((string)$uid)
        );

        return array('rating' => self::average($row['rating']), 'total' => (int)$row['total']);
    }

    /**
     * @param string $uid
     *
     * @return array
     */
    public function getMapVotes($uid)
    {
        $rows = $this->db->fetchAll('SELECT login, rating FROM exp_ratings WHERE uid = ?', array((string)$uid));
        foreach ($rows as $i => $row) {
            $rows[$i]['rating'] = (int)$row['rating'];
        }

        return $rows;
    }

    /**
     * @param string $uid
     * @param string $login
     *
     * @return int|null
     */
    public function getPlayerRating($uid, $login)
    {
        $rating = $this->db->fetchValue(
            'SELECT rating FROM exp_ratings WHERE uid = ? AND login = ?',
            array((string)$uid, (string)$login)
        );

        return $rating === null ? null : (int)$rating;
    }

    /**
     * @param string $login
     * @param string[] $uids
     *
     * @return int[]
     */
    public function getPlayerRatings($login, array $uids)
    {
        if (empty($uids)) {
            return array();
        }

        $rows = $this->db->fetchAll(
            'SELECT uid, rating FROM exp_ratings WHERE uid IN (:uids) AND login = :login',
            array('uids' => self::strings($uids), 'login' => (string)$login)
        );

        $ratings = array();
        foreach ($rows as $row) {
            $ratings[$row['uid']] = (int)$row['rating'];
        }

        return $ratings;
    }

    /**
     * @param string $uid
     * @param int[] $votes
     */
    public function saveVotes($uid, array $votes)
    {
        if (empty($votes)) {
            return;
        }

        $logins = self::strings(array_keys($votes));

        $this->db->execute('DELETE FROM exp_ratings WHERE uid = :uid AND login IN (:logins)', array('uid' => (string)$uid, 'logins' => $logins));
        foreach ($logins as $login) {
            $this->db->execute('INSERT INTO exp_ratings (uid, login, rating) VALUES (:uid, :login, :rating)', array('uid' => (string)$uid, 'login' => $login, 'rating' => (int)$votes[$login]));
        }
    }

    /**
     * @param string|null $value
     *
     * @return float|null
     */
    private static function average($value)
    {
        return $value === null ? null : round((float)$value, 4);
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
