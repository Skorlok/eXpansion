<?php

namespace ManiaLivePlugins\eXpansion\Core;

use ManiaLivePlugins\eXpansion\Core\Database\Connection;

class BillManagerDao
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
        if ($this->db->tableExists('exp_planet_transaction')) {
            return;
        }

        $platform = $this->db->getPlatform();
        $this->db->execute(
            'CREATE TABLE exp_planet_transaction ('
            . $platform->getAutoIncrementPrimaryKey('transaction_id') . ', '
            . 'transaction_fromLogin VARCHAR(200) NOT NULL, '
            . 'transaction_toLogin VARCHAR(200) NOT NULL, '
            . 'transaction_plugin VARCHAR(200) NOT NULL DEFAULT \'unknown\', '
            . 'transaction_subject VARCHAR(200) NOT NULL DEFAULT \'unknown\', '
            . 'transaction_amount INT NOT NULL DEFAULT 0'
            . ')' . $platform->getTableOptions()
        );
    }

    /**
     * @param string $fromLogin
     * @param string $toLogin
     * @param string $plugin
     * @param string $subject
     * @param int $amount
     */
    public function addTransaction($fromLogin, $toLogin, $plugin, $subject, $amount)
    {
        $this->db->execute('INSERT INTO exp_planet_transaction (transaction_fromLogin, transaction_toLogin, transaction_plugin, transaction_subject, transaction_amount)'
        . ' VALUES (:fromLogin, :toLogin, :plugin, :subject, :amount)',
        array(':fromLogin' => self::fit($fromLogin), ':toLogin' => self::fit($toLogin), ':plugin' => self::fit($plugin), ':subject' => self::fit($subject), ':amount' => (int)$amount));
    }

    /**
     * @param string $value
     *
     * @return string
     */
    private static function fit($value)
    {
        $value = (string)$value;

        return function_exists('mb_substr') ? mb_substr($value, 0, 200, 'UTF-8') : substr($value, 0, 200);
    }
}
