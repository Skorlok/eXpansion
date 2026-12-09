<?php

namespace ManiaLivePlugins\eXpansion\Statistics;

use ManiaLivePlugins\eXpansion\Core\Database\Database;
use ManiaLivePlugins\eXpansion\Gui\Formaters\Country;
use ManiaLivePlugins\eXpansion\Gui\Formaters\DaysDiff;
use ManiaLivePlugins\eXpansion\Gui\Formaters\LongDate;
use ManiaLivePlugins\eXpansion\Gui\ManiaLink\Window;
use ManiaLivePlugins\eXpansion\Menu\Menu;

class Statistics extends \ManiaLivePlugins\eXpansion\Core\types\ExpPlugin
{

    /** @var Window */
    protected $statsWindow = null;

    /** @var StatisticsDao */
    protected $dao;

    public function eXpOnLoad()
    {
        $this->dao = new StatisticsDao(Database::getConnection());
        $this->enableDedicatedEvents(\ManiaLive\DedicatedApi\Callback\Event::ON_PLAYER_MANIALINK_PAGE_ANSWER);

        Menu::addMenuItem("Statistics", array("Statistics" => array(null, "exp:eXpansion.Statistics:showTopWinners")));
    }

    public function eXpOnReady()
    {
        $this->registerManialinkCallback('showTopIncome');
        $this->registerManialinkCallback('showTopDonators');
        $this->registerManialinkCallback('showQTopDonators');
        $this->registerManialinkCallback('showTopDonatorsTotal');
        $this->registerManialinkCallback('showTopQDonatorsTotal');
        $this->registerManialinkCallback('showTopWinners');
        $this->registerManialinkCallback('showTopOnline');
        $this->registerManialinkCallback('showTopPlayTime');
        $this->registerManialinkCallback('showTopFinish');
        $this->registerManialinkCallback('showTopTrackPlay');
        $this->registerManialinkCallback('showTopVoter');
        $this->registerManialinkCallback('showTopActive');
        $this->registerManialinkCallback('showTopFinishCountry');
        $this->registerManialinkCallback('showTopOnlineCountry');
        $this->registerManialinkCallback('showTopWinnerCountry');
        $this->registerManialinkCallback('showTopCountry');

        $this->statsWindow = new Window("Statistics\Gui\Windows\StatsWindow.xml");
        $this->statsWindow->setName("Statistics");
        $this->statsWindow->setSize(140, 110);

        $this->setPublicMethod("showTopWinners");
        $this->registerChatCommand("stats", "showTopWinners", 0, true);
        $this->registerChatCommand("wins", "chat_wins", 0, true);
        $this->registerChatCommand("laston", "chat_laston", 0, true);
        $this->registerChatCommand("laston", "chat_laston", 1, true);
    }

    public function chat_wins($login)
    {
        $player = $this->dao->findPlayer($login);

        $message = '#player#You have #variable#%1$s#player# wins!';
        $this->eXpChatSendServerMessage($message, $login, array($player === null ? 0 : $player['player_wins']));
    }

    public function chat_laston($login, $params = null)
    {
        if ($params == null) {
            $params = $login;
        }

        $player = $this->dao->findPlayer($params);

        if ($player === null) {
            $message = '#admin_error#There are no player with login #variable#%1$s#admin_error# on this server!';
            $this->eXpChatSendServerMessage($message, $login, array($params));
            return;
        }

        $time = date('d/m/Y H:i:s', (int)$player['player_updated']);

        $message = '#player#Player #variable#%s$s#player# was last online on: #variable#%s';
        $this->eXpChatSendServerMessage($message, $login, array($player['player_nickname'], $time));
    }

    public function showTopIncome($login)
    {
        $rows = $this->dao->getTopIncome($this->storage->serverLogin);
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Planet Incomes',
            array('source', 'Amount of Planets'),
            array(null, 'subject', 'total_planets'),
            array(),
            $rows
        );
    }

    public function showTopDonatorsTotal($login)
    {
        $rows = $this->dao->getTopDonatorsByAmount();
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Donators(Amount)',
            array('NickName', 'Amount of Planets'),
            array(null, 'nickname', 'total_planets'),
            array(),
            $rows
        );
    }

    public function showTopDonators($login)
    {
        $rows = $this->dao->getTopDonatorsByAmount($this->storage->serverLogin);
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Server Donators(Amount)',
            array('NickName', 'Amount of Planets'),
            array(null, 'nickname', 'total_planets'),
            array(),
            $rows
        );
    }

    public function showTopQDonatorsTotal($login)
    {
        $rows = $this->dao->getTopDonatorsByCount();
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Donators(Amount)',
            array('NickName', 'nbDonation'),
            array(null, 'nickname', 'nb'),
            array(),
            $rows
        );
    }

    public function showQTopDonators($login)
    {
        $rows = $this->dao->getTopDonatorsByCount($this->storage->serverLogin);
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Server Donators(Amount)',
            array('NickName', 'nbDonation'),
            array(null, 'nickname', 'nb'),
            array(),
            $rows
        );
    }

    public function showTopWinners($login)
    {
        $this->showStats(
            $login,
            'Top Server Winners',
            array('NickName', 'nb Wins'),
            array(null, 'nickname', 'wins'),
            array(),
            $this->dao->getTopWinners()
        );
    }

    public function showTopOnline($login)
    {
        $this->showStats(
            $login,
            'Top Online Time',
            array('NickName', 'Time Online'),
            array(null, 'nickname', 'total_time'),
            array(null, null, LongDate::getInstance()),
            $this->dao->getTopOnlineTime()
        );
    }

    public function showTopPlayTime($login)
    {
        $rows = $this->dao->getTopPlayTime();
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Play Time',
            array('NickName', 'Time Online'),
            array(null, 'nickname', 'total_time'),
            array(null, null, LongDate::getInstance()),
            $rows
        );
    }

    public function showTopTrackPlay($login)
    {
        $rows = $this->dao->getTopRecordCount();
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Number tracks played',
            array('NickName', 'nb Maps'),
            array(null, 'nickname', 'nb'),
            array(),
            $rows
        );
    }

    public function showTopVoter($login)
    {
        $rows = $this->dao->getTopVoters();
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Karma Voter',
            array('NickName', 'nb Votes'),
            array(null, 'nickname', 'nb'),
            array(),
            $rows
        );
    }

    public function showTopActive($login)
    {
        $this->showStats(
            $login,
            'Top Active Players',
            array('NickName', 'Last connection'),
            array(null, 'nickname', 'days'),
            array(null, null, DaysDiff::getInstance()),
            $this->dao->getTopActive()
        );
    }

    public function showTopFinish($login)
    {
        $rows = $this->dao->getTopFinishes();
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Top Finish',
            array('NickName', 'nb Finish'),
            array(null, 'nickname', 'nb'),
            array(),
            $rows
        );
    }

    public function showTopFinishCountry($login)
    {
        $rows = $this->dao->getFinishesByNation();
        if ($rows === null) {
            return;
        }

        $this->showStats(
            $login,
            'Country with top Finish',
            array('Country', 'nb Finish'),
            array(null, 'nation', 'nb'),
            array(null, Country::getInstance(), null),
            $this->groupByCountry($rows, 'nb')
        );
    }

    public function showTopOnlineCountry($login)
    {
        $this->showStats(
            $login,
            'Country with top Online Time',
            array('Country', 'Time Online'),
            array(null, 'nation', 'total_time'),
            array(null, Country::getInstance(), LongDate::getInstance()),
            $this->groupByCountry($this->dao->getOnlineTimeByNation(), 'total_time')
        );
    }

    public function showTopWinnerCountry($login)
    {
        $this->showStats(
            $login,
            'Most winning country',
            array('Country', 'nb Players'),
            array(null, 'nation', 'nb'),
            array(null, Country::getInstance(), null),
            $this->groupByCountry($this->dao->getWinsByNation(), 'nb')
        );
    }

    public function showTopCountry($login)
    {
        $this->showStats(
            $login,
            'Country with most players',
            array('Country', 'nb Players'),
            array(null, 'nation', 'nb'),
            array(null, Country::getInstance(), null),
            $this->groupByCountry($this->dao->getPlayersByNation(), 'nb')
        );
    }

    private function showStats($login, $title, $labels, $keys, $formatters, $datas)
    {
        if (!isset($labels[0]) || !isset($labels[1])) {
            return;
        }
        $this->statsWindow->setParam("h0", $this->statsWindow->addLang($labels[0]));
        $this->statsWindow->setParam("h1", $this->statsWindow->addLang($labels[1]));

        $items = array();
        $data  = array();
        $x     = 0;
        foreach ($datas as $row) {
            $cells = array();
            for ($c = 0; $c < 3; $c++) {
                if (!array_key_exists($c, $keys)) {
                    $cells[] = "";
                    continue;
                }
                if ($keys[$c] === null) {
                    $cells[] = $x + 1;
                    continue;
                }
                $value = "";
                if (isset($row[$keys[$c]])) {
                    $value = $row[$keys[$c]];
                    if (isset($formatters[$c]) && $formatters[$c] !== null) {
                        $value = $formatters[$c]->format($value);
                    }
                }
                $cells[] = $value;
            }
            $items[$x] = $cells;
            $data[$x]  = array(-1, -1, -1, -1);
            $x++;
        }

        $this->statsWindow->setTitle($title);
        $this->statsWindow->setParam("statsItems", $items);
        $this->statsWindow->setParam("statsData", $data);
        $this->statsWindow->show($login);
    }

    private function groupByCountry($datas, $sumKey)
    {
        /** @var Country $formatter */
        $formatter = Country::getInstance();

        $newData = array();
        foreach ($datas as $row) {
            if (!isset($row['nation'])) {
                continue;
            }
            $country = $formatter->format($row['nation']);
            if ($country == "") {
                continue;
            }
            if (isset($newData[$country])) {
                $newData[$country][$sumKey] += $row[$sumKey];
            } else {
                $newData[$country] = $row;
            }
        }

        $sums = array();
        foreach ($newData as $country => $row) {
            $sums[$country] = isset($row[$sumKey]) ? $row[$sumKey] : 0;
        }
        arsort($sums);

        $sorted = array();
        foreach ($sums as $country => $sum) {
            $sorted[] = $newData[$country];
        }

        return $sorted;
    }

    public function eXpOnUnload()
    {
        if ($this->statsWindow instanceof Window) {
            $this->statsWindow->erase();
        }
        $this->statsWindow = null;
    }
}
