<?php

namespace ManiaLivePlugins\eXpansion\Quiz;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;
use ManiaLivePlugins\eXpansion\Core\Database\Platform\MySQLPlatform;

class QuizDao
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

        if (!$this->db->tableExists('quiz_questions')) {
            $this->db->execute(
                'CREATE TABLE quiz_questions ('
                . $platform->getAutoIncrementPrimaryKey('id') . ', '
                . 'question TEXT NOT NULL, '
                . 'answers TEXT NOT NULL, '
                . 'asker VARCHAR(50) NOT NULL'
                . ')' . $platform->getTableOptions()
            );
        }

        if (!$this->db->tableExists('quiz_points')) {
            $this->db->execute(
                'CREATE TABLE quiz_points ('
                . $platform->getAutoIncrementPrimaryKey('id') . ', '
                . 'score INT NOT NULL DEFAULT 0, '
                . 'login VARCHAR(50) NOT NULL, '
                . 'nickName VARCHAR(100) NOT NULL DEFAULT \'\''
                . ')' . $platform->getTableOptions()
            );
            $this->db->execute('CREATE UNIQUE INDEX quiz_points_login ON quiz_points (login)');
        }

        if ($platform instanceof MySQLPlatform && $platform->supportsUtf8mb4()) {
            foreach (array('quiz_questions', 'quiz_points') as $table) {
                $collation = $this->db->fetchValue(
                    'SELECT table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                    array($table)
                );
                if ($collation !== null && stripos($collation, 'utf8mb4') !== 0) {
                    $this->db->execute('ALTER TABLE ' . $table . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                }
            }
        }
    }

    /** @return array */
    public function getPoints()
    {
        $rows = $this->db->fetchAll('SELECT login, nickName AS nickname, score FROM quiz_points ORDER BY score DESC, login');

        $points = array();
        foreach ($rows as $row) {
            $points[] = array('login' => $row['login'], 'nickname' => $row['nickname'], 'points' => (int)$row['score']);
        }

        return $points;
    }

    /**
     * @param string $login
     * @param string $nickname
     * @param int $points
     */
    public function savePoints($login, $nickname, $points)
    {
        $login = (string)$login;
        $points = (int)$points;
        $nickname = self::fit($nickname, 100);

        if ($this->db->fetchValue('SELECT 1 FROM quiz_points WHERE login = ?', array($login)) !== null) {
            $this->db->execute('UPDATE quiz_points SET score = ? WHERE login = ?', array($points, $login));
        } else {
            $this->db->execute('INSERT INTO quiz_points (login, nickName, score) VALUES (:login, :nickname, :score)', array('login' => $login, 'nickname' => $nickname, 'score' => $points));
        }
    }

    public function resetPoints()
    {
        $this->db->truncate('quiz_points');
    }

    /**
     * @param string $question
     * @param string $answers
     * @param string $asker
     */
    public function addQuestion($question, $answers, $asker)
    {
        $this->db->execute(
            'INSERT INTO quiz_questions (question, answers, asker) VALUES (:question, :answers, :asker)',
            array('question' => (string)$question, 'answers' => (string)$answers, 'asker' => (string)$asker)
        );
    }

    /**
     * @param string $value
     * @param int $length
     *
     * @return string
     */
    private static function fit($value, $length)
    {
        $value = (string)$value;

        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    }
}
