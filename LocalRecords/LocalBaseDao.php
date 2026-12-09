<?php

namespace ManiaLivePlugins\eXpansion\LocalRecords;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;
use ManiaLivePlugins\eXpansion\Core\Database\DatabaseException;
use ManiaLivePlugins\eXpansion\LocalRecords\Structures\Record;

class LocalBaseDao
{
    /** @var Connection */
    private $db;

    /** @var string */
    private $scoreType;

    /** @var string */
    private $orderBy;

    /**
     * @param Connection $db
     * @param string $scoreType
     * @param string $orderBy
     */
    public function __construct(Connection $db, $scoreType, $orderBy)
    {
        $orderBy = trim(str_replace('`', '', $orderBy));
        if (!preg_match('/^[A-Za-z0-9_.,\s]+$/', $orderBy)) {
            throw new DatabaseException('Invalid ORDER BY for the local records: ' . $orderBy);
        }

        $this->db = $db;
        $this->scoreType = (string)$scoreType;
        $this->orderBy = $orderBy;
    }

    public function installSchema()
    {
        if (!$this->db->tableExists('exp_records')) {
            $platform = $this->db->getPlatform();
            $this->db->execute(
                'CREATE TABLE exp_records ('
                . $platform->getAutoIncrementPrimaryKey('record_id') . ', '
                . 'record_challengeuid VARCHAR(27) NOT NULL DEFAULT \'0\', '
                . 'record_playerlogin VARCHAR(30) NOT NULL DEFAULT \'0\', '
                . 'record_nbLaps INT NOT NULL, '
                . 'record_score INT DEFAULT 0, '
                . 'record_nbFinish INT DEFAULT 0, '
                . 'record_avgScore INT DEFAULT 0, '
                . 'record_checkpoints TEXT, '
                . 'record_date INT NOT NULL, '
                . 'score_type VARCHAR(10) DEFAULT \'time\', '
                . 'record_valid INT NOT NULL DEFAULT 0'
                . ')' . $platform->getTableOptions()
            );
            $this->db->execute(
                'CREATE INDEX exp_records_map_player ON exp_records (record_challengeuid, record_playerlogin, record_nbLaps)'
            );
        } else {
            if (!$this->db->columnExists('exp_records', 'score_type')) {
                $this->db->execute('ALTER TABLE exp_records ADD COLUMN score_type VARCHAR(10) DEFAULT \'time\'');
            }
            // records saved before the current numbering of the laps, see migrateRecords()
            if (!$this->db->columnExists('exp_records', 'record_valid')) {
                $this->db->execute('ALTER TABLE exp_records ADD COLUMN record_valid INT NOT NULL DEFAULT 0');
            }
        }

        if ($this->db->tableExists('exp_ranks')) {
            $this->db->execute('DROP TABLE exp_ranks');
        }
    }

    /**
     * @param string $uid
     * @param int $nbLaps
     * @param int $limit
     *
     * @return array[]
     */
    public function getMapRecords($uid, $nbLaps, $limit)
    {
        return $this->db->fetchAll(
            'SELECT r.record_id, r.record_playerlogin, r.record_score, r.record_nbFinish, r.record_avgScore, r.record_checkpoints, r.record_date, p.player_nickname, p.player_nation'
            . ' FROM exp_records r JOIN exp_players p ON p.player_login = r.record_playerlogin'
            . ' WHERE r.record_challengeuid = :uid AND r.record_nbLaps = :laps AND r.score_type = :type AND r.record_valid = 1'
            . ' ORDER BY ' . $this->orderBy . ', r.record_id'
            . ' LIMIT ' . max(0, (int)$limit),
            array('uid' => (string)$uid, 'laps' => (int)$nbLaps, 'type' => $this->scoreType)
        );
    }

    /**
     * @param string $uid
     * @param string $login
     * @param int $nbLaps
     *
     * @return array|null
     */
    public function getPlayerRecord($uid, $login, $nbLaps)
    {
        return $this->db->fetchRow(
            'SELECT r.record_id, r.record_playerlogin, r.record_score, r.record_nbFinish, r.record_avgScore, r.record_checkpoints, r.record_date, p.player_nickname, p.player_nation'
            . ' FROM exp_records r JOIN exp_players p ON p.player_login = r.record_playerlogin'
            . ' WHERE r.record_challengeuid = :uid AND r.record_playerlogin = :login'
            . ' AND r.record_nbLaps = :laps AND r.score_type = :type AND r.record_valid = 1'
            . ' ORDER BY ' . $this->orderBy . ', r.record_id'
            . ' LIMIT 1',
            array('uid' => (string)$uid, 'login' => (string)$login, 'laps' => (int)$nbLaps, 'type' => $this->scoreType)
        );
    }

    /**
     * @param Record $record
     * @param int $nbLaps
     */
    public function insertRecord(Record $record, $nbLaps)
    {
        $this->db->execute('INSERT INTO exp_records (record_challengeuid, record_playerlogin, record_nbLaps, record_score, record_nbFinish, record_avgScore, record_checkpoints, record_date, score_type, record_valid)'
            . ' VALUES (:uid, :login, :laps, :score, :nbFinish, :avgScore, :checkpoints, :date, :type, 1)',
            array(
                ':uid' => (string)$record->uId,
                ':login' => (string)$record->login,
                ':laps' => (int)$nbLaps,
                ':score' => (int)$record->time,
                ':nbFinish' => (int)$record->nbFinish,
                ':avgScore' => (int)round($record->avgScore),
                ':checkpoints' => implode(',', (array)$record->ScoreCheckpoints),
                ':date' => (int)$record->date,
                ':type' => $this->scoreType,
            )
        );
    }

    /**
     * @param Record $record
     * @param int $nbLaps
     *
     * @return int
     */
    public function updateRecord(Record $record, $nbLaps)
    {
        return $this->db->execute('UPDATE exp_records SET record_score = :score, record_nbFinish = :nbFinish, record_avgScore = :avgScore, record_checkpoints = :checkpoints, record_date = :date'
            . ' WHERE record_challengeuid = :uid AND record_playerlogin = :login AND record_nbLaps = :laps AND score_type = :type AND record_valid = 1',
            array(
                ':score' => (int)$record->time,
                ':nbFinish' => (int)$record->nbFinish,
                ':avgScore' => (int)round($record->avgScore),
                ':checkpoints' => implode(',', (array)$record->ScoreCheckpoints),
                ':date' => (int)$record->date,
                ':uid' => (string)$record->uId,
                ':login' => (string)$record->login,
                ':laps' => (int)$nbLaps,
                ':type' => $this->scoreType
            )
        );
    }

    /**
     * @param string $uid
     * @param string $login
     * @param int $nbLaps
     *
     * @return int
     */
    public function deleteRecord($uid, $login, $nbLaps)
    {
        return $this->db->execute('DELETE FROM exp_records WHERE record_challengeuid = :uid AND record_playerlogin = :login AND record_nbLaps = :laps AND score_type = :type AND record_valid = 1',
            array(':uid' => (string)$uid, ':login' => (string)$login, ':laps' => (int)$nbLaps, ':type' => $this->scoreType)
        );
    }

    /**
     * @param string $login
     *
     * @return bool
     */
    public function hasPlayerRecords($login)
    {
        return $this->db->fetchRow('SELECT record_id FROM exp_records WHERE record_playerlogin = ? LIMIT 1', array((string)$login)) !== null;
    }

    /**
     * @param string $login
     *
     * @return int
     */
    public function deletePlayerRecords($login)
    {
        return $this->db->execute('DELETE FROM exp_records WHERE record_playerlogin = ?', array((string)$login));
    }

    /**
     * @param string[] $logins
     *
     * @return array
     */
    public function getFinishStats(array $logins)
    {
        if (empty($logins)) {
            return array();
        }

        return $this->db->fetchAll(
            'SELECT record_playerlogin AS login, SUM(record_nbFinish) AS nb_finish, MAX(record_date) AS last_rec FROM exp_records WHERE record_playerlogin IN (:logins) GROUP BY record_playerlogin',
            array('logins' => self::strings($logins))
        );
    }

    /**
     * @param string[] $logins
     *
     * @return array
     */
    public function getPlayers(array $logins)
    {
        if (empty($logins)) {
            return array();
        }

        return $this->db->fetchAll(
            'SELECT player_login AS login, player_nickname, player_updated, player_wins, player_timeplayed, player_nation FROM exp_players WHERE player_login IN (:logins)',
            array('logins' => self::strings($logins))
        );
    }

    /**
     * @param string $login
     * @param array $laps
     *
     * @return int[]
     */
    public function getPlayerScores($login, array $laps)
    {
        if (empty($laps)) {
            return array();
        }

        $params = array('login' => (string)$login, 'type' => $this->scoreType);
        $rows = $this->db->fetchAll(
            'SELECT record_challengeuid AS uid, record_score AS score FROM exp_records WHERE record_playerlogin = :login AND score_type = :type AND record_valid = 1 AND ' . self::lapsCondition($laps, $params),
            $params
        );

        $scores = array();
        foreach ($rows as $row) {
            $scores[$row['uid']] = (int)$row['score'];
        }

        return $scores;
    }

    /**
     * @param string $login
     * @param array $laps
     *
     * @return array uid => array(position, score)
     */
    public function getPlayerPositions($login, array $laps)
    {
        $login = (string)$login;

        $playerLaps = array();
        foreach ($this->getPlayerScores($login, $laps) as $uid => $score) {
            $playerLaps[$uid] = $laps[$uid];
        }
        if (empty($playerLaps)) {
            return array();
        }

        $positions = array();
        $this->eachRankedRecord($playerLaps, function ($uid, $recordLogin, $score, $position) use ($login, &$positions) {
            if ($recordLogin === $login) {
                $positions[$uid] = array($position, $score);
            }
        });

        return $positions;
    }

    /**
     * @param array $laps
     * @param int $missingPosition
     *
     * @return array
     */
    public function getServerRankSums(array $laps, $missingPosition)
    {
        if (empty($laps)) {
            return array();
        }

        $sums = array();
        $this->eachRankedRecord($laps, function ($uid, $login, $score, $position) use (&$sums) {
            if (!isset($sums[$login])) {
                $sums[$login] = array(0, 0);
            }
            $sums[$login][0] += $position;
            $sums[$login][1]++;
        });

        $maps = count($laps);
        $rows = array();
        $keys = array();
        $logins = array();
        foreach ($sums as $login => $sum) {
            $rows[] = array('login' => (string)$login, 'pos_sum' => $sum[0], 'nb_records' => $sum[1]);
            $keys[] = $sum[0] - $sum[1] + ($maps - $sum[1]) * (int)$missingPosition;
            $logins[] = (string)$login;
        }
        array_multisort($keys, SORT_ASC, SORT_NUMERIC, $logins, SORT_ASC, SORT_STRING, $rows);

        return $rows;
    }

    /**
     * @param array $laps
     *
     * @return array[]
     */
    public function getRankedRecords(array $laps)
    {
        if (empty($laps)) {
            return array();
        }

        $records = array();
        $this->eachRankedRecord($laps, function ($uid, $login, $score, $position) use (&$records) {
            $records[] = array($uid, $login, (int)$score, $position);
        });

        return $records;
    }

    /**
     * @param array $laps
     *
     * @return array
     */
    public function getTopThreeByMap(array $laps)
    {
        if (empty($laps)) {
            return array();
        }

        $top = array();
        $this->eachRankedRecord($laps, function ($uid, $login, $score, $position) use (&$top) {
            if ($position <= 3) {
                $top[$uid][] = $login;
            }
        });

        return $top;
    }

    /**
     * @param string[] $uids
     *
     * @return array
     */
    public function getMapsLaps(array $uids)
    {
        if (empty($uids)) {
            return array();
        }

        $rows = $this->db->fetchAll(
            'SELECT challenge_uid, challenge_lapRace, challenge_nbLaps, challenge_nbCheckpoints FROM exp_maps WHERE challenge_uid IN (:uids)',
            array('uids' => self::strings($uids))
        );

        $maps = array();
        foreach ($rows as $row) {
            $maps[$row['challenge_uid']] = array((bool)$row['challenge_laprace'], (int)$row['challenge_nblaps'], (int)$row['challenge_nbcheckpoints']);
        }

        return $maps;
    }

    /**
     * @return string[]
     */
    public function getMapsWithInvalidRecords()
    {
        return $this->db->fetchColumn(
            'SELECT DISTINCT record_challengeuid FROM exp_records WHERE record_valid = 0 AND score_type = :type',
            array('type' => $this->scoreType)
        );
    }

    /**
     * @param array $maps
     * @param bool $useCheckpoints
     *
     * @return int
     */
    public function migrateRecords(array $maps, $useCheckpoints)
    {
        $uidsByLaps = array();
        $idsByLaps = array();
        foreach ($maps as $uid => $map) {
            if (!$map[0]) {
                $uidsByLaps[0][] = (string)$uid;
            } elseif (!$useCheckpoints) {
                $uidsByLaps[-1][] = (string)$uid;
            } elseif ($map[1] > 0) {
                $result = $this->db->query(
                    'SELECT record_id, record_checkpoints FROM exp_records WHERE record_challengeuid = :uid AND record_valid = 0 AND score_type = :type',
                    array('uid' => (string)$uid, 'type' => $this->scoreType)
                );
                while (($row = $result->fetch()) !== false) {
                    $checkpoints = trim((string)$row['record_checkpoints']);
                    $nbLaps = self::countLaps($checkpoints === '' ? 0 : count(explode(',', $checkpoints)), $map[1]);
                    if ($nbLaps !== null) {
                        $idsByLaps[$nbLaps == 1 ? -1 : $nbLaps][] = (int)$row['record_id'];
                    }
                }
                $result->free();
            }
        }

        $migrated = 0;
        foreach ($uidsByLaps as $nbLaps => $uids) {
            $migrated += $this->db->execute(
                'UPDATE exp_records SET record_nbLaps = :laps, record_valid = 1 WHERE record_valid = 0 AND score_type = :type AND record_challengeuid IN (:uids)',
                array('laps' => (int)$nbLaps, 'type' => $this->scoreType, 'uids' => $uids)
            );
        }
        foreach ($idsByLaps as $nbLaps => $ids) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                $migrated += $this->db->execute(
                    'UPDATE exp_records SET record_nbLaps = :laps, record_valid = 1 WHERE record_id IN (:ids)',
                    array('laps' => (int)$nbLaps, 'ids' => $chunk)
                );
            }
        }

        if ($migrated > 0) {
            $this->deleteDuplicates(array_keys($maps));
        }

        return $migrated;
    }

    /**
     * @param int $nbRecordCheckpoints
     * @param int $nbCheckpoints
     *
     * @return int|null
     */
    public static function countLaps($nbRecordCheckpoints, $nbCheckpoints)
    {
        if ($nbCheckpoints <= 0 || $nbRecordCheckpoints <= 0 || $nbRecordCheckpoints % $nbCheckpoints != 0) {
            return null;
        }

        return (int)($nbRecordCheckpoints / $nbCheckpoints);
    }

    /** @param string[] $uids */
    private function deleteDuplicates(array $uids)
    {
        $duplicates = $this->db->fetchAll(
            'SELECT record_challengeuid AS uid, record_playerlogin AS login, record_nbLaps AS laps FROM exp_records WHERE record_valid = 1 AND score_type = :type AND record_challengeuid IN (:uids) GROUP BY record_challengeuid, record_playerlogin, record_nbLaps HAVING COUNT(*) > 1',
            array('type' => $this->scoreType, 'uids' => self::strings($uids))
        );

        foreach ($duplicates as $duplicate) {
            $rows = $this->db->fetchAll(
                'SELECT record_id, record_nbFinish, record_avgScore FROM exp_records WHERE record_challengeuid = :uid AND record_playerlogin = :login AND record_nbLaps = :laps AND score_type = :type AND record_valid = 1 ORDER BY ' . $this->orderBy . ', record_id',
                array('uid' => $duplicate['uid'], 'login' => $duplicate['login'], 'laps' => (int)$duplicate['laps'], 'type' => $this->scoreType)
            );

            $best = array_shift($rows);
            $nbFinish = (int)$best['record_nbfinish'];
            $scoreSum = $nbFinish * (int)$best['record_avgscore'];
            $ids = array();
            foreach ($rows as $row) {
                $nbFinish += (int)$row['record_nbfinish'];
                $scoreSum += (int)$row['record_nbfinish'] * (int)$row['record_avgscore'];
                $ids[] = (int)$row['record_id'];
            }

            $this->db->execute('DELETE FROM exp_records WHERE record_id IN (:ids)', array('ids' => $ids));
            if ($nbFinish > 0) {
                $this->db->execute(
                    'UPDATE exp_records SET record_nbFinish = :nbFinish, record_avgScore = :avgScore WHERE record_id = :id',
                    array('nbFinish' => $nbFinish, 'avgScore' => (int)round($scoreSum / $nbFinish), 'id' => (int)$best['record_id'])
                );
            }
        }
    }

    /**
     * @param array $laps
     * @param callable $callback
     */
    private function eachRankedRecord(array $laps, $callback)
    {
        $params = array('type' => $this->scoreType);
        $result = $this->db->query(
            'SELECT record_challengeuid AS uid, record_playerlogin AS login, record_score AS score FROM exp_records WHERE score_type = :type AND record_valid = 1 AND ' . self::lapsCondition($laps, $params)
            . ' ORDER BY record_challengeuid, ' . $this->orderBy . ', record_id',
            $params
        );

        $currentUid = null;
        $position = 0;
        while (($row = $result->fetch()) !== false) {
            if ($row['uid'] !== $currentUid) {
                $currentUid = $row['uid'];
                $position = 0;
            }
            $position++;
            call_user_func($callback, $row['uid'], $row['login'], $row['score'], $position);
        }
        $result->free();
    }

    /**
     * @param array $laps
     * @param array $params
     *
     * @return string
     */
    private static function lapsCondition(array $laps, array &$params)
    {
        $uidsByLaps = array();
        foreach ($laps as $uid => $nbLaps) {
            $uidsByLaps[(int)$nbLaps][] = (string)$uid;
        }

        $conditions = array();
        foreach ($uidsByLaps as $nbLaps => $uids) {
            $name = 'uids' . count($conditions);
            $conditions[] = '(record_challengeuid IN (:' . $name . ') AND record_nbLaps = ' . (int)$nbLaps . ')';
            $params[$name] = $uids;
        }

        return '(' . implode(' OR ', $conditions) . ')';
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
