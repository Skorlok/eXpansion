<?php

namespace ManiaLivePlugins\eXpansion\Widgets_EndRankings;

use ManiaLive\PluginHandler\Dependency;
use ManiaLivePlugins\eXpansion\Core\Database\Database;
use ManiaLivePlugins\eXpansion\Core\types\ExpPlugin;
use ManiaLivePlugins\eXpansion\Gui\Formaters\LongDate;
use ManiaLivePlugins\eXpansion\Gui\ManiaLink\Widget;

class Widgets_EndRankings extends ExpPlugin
{
    private $config;
    private $widget1;
    private $widget2;
    private $widget3;

    /** @var Widgets_EndRankingsDao */
    private $dao;

    public function eXpOnInit()
    {
        $this->addDependency(new Dependency('\ManiaLivePlugins\eXpansion\\LocalRecords\\LocalRecords'));
    }

    public function eXpOnReady()
    {
        $this->enableDedicatedEvents();
        $this->dao = new Widgets_EndRankingsDao(Database::getConnection());
        $this->config = Config::getInstance();

        $this->widget1 = new Widget("Widgets_EndRankings\Gui\Widgets\Panel.xml");
        $this->widget1->setName("Server Ranks");
        $this->widget1->setLayer("normal");
        $this->widget1->setParam("title", "Server Ranks");

        $this->widget2 = new Widget("Widgets_EndRankings\Gui\Widgets\Panel.xml");
        $this->widget2->setName("Top Playtime");
        $this->widget2->setLayer("normal");
        $this->widget2->setParam("title", "Top Playtime");

        $this->widget3 = new Widget("Widgets_EndRankings\Gui\Widgets\Panel.xml");
        $this->widget3->setName("Top Donators");
        $this->widget3->setLayer("normal");
        $this->widget3->setParam("title", "Top Donators");
    }

    public function displayWidgets()
    {
        /** @var Config */
        $this->config = Config::getInstance();

        $this->widget1->setSize(40, (3 * $this->config->rankPanel_nbFields) + 4.5);
        $this->widget1->setPosition($this->config->rankPanel_PosX, $this->config->rankPanel_PosY, 0);
        $this->setPanelParams($this->widget1, $this->callPublicMethod("\\ManiaLivePlugins\\eXpansion\\LocalRecords\\LocalRecords", "getRanks"), $this->config->rankPanel_nbFields, 'ranks');
        $this->widget1->show(null, true);


        $this->widget2->setSize(40, (3 * $this->config->playtimePanel_nbFields) + 4.5);
        $this->widget2->setPosition($this->config->playtimePanel_PosX, $this->config->playtimePanel_PosY, 0);
        $this->setPanelParams($this->widget2, $this->dao->getTopOnlineTime($this->config->playtimePanel_nbFields), $this->config->playtimePanel_nbFields, 'playtime');
        $this->widget2->show(null, true);


        $this->widget3->setSize(40, (3 * $this->config->donatorPanel_nbFields) + 4.5);
        $this->widget3->setPosition($this->config->donatorPanel_PosX, $this->config->donatorPanel_PosY, 0);
        $this->setPanelParams($this->widget3, $this->dao->getTopDonators($this->storage->serverLogin, $this->config->donatorPanel_nbFields), $this->config->donatorPanel_nbFields, 'donators');
        $this->widget3->show(null, true);
    }

    /**
     * Fill the params of the Gui\Widgets\Panel.xml template.
     * The items are either server ranks (tscore), playtimes (longDate) or donations (data).
     */
    private function setPanelParams(Widget $widget, $items, $nbFields, $type)
    {
        /** @var LongDate $formatter */
        $formatter = LongDate::getInstance();

        $rows = array();
        foreach ((array)$items as $item) {
            if (count($rows) >= $nbFields) {
                break;
            }

            if ($type === 'ranks') {
                $nickname = $item->player_nickname;
                $value = number_format($item->tscore + 1, 2);
            } elseif ($type === 'playtime') {
                $nickname = $item['nickname'];
                $value = $formatter->format($item['total_time']);
            } elseif ($type === 'donators') {
                $nickname = $item['nickname'];
                $value = strval($item['total_planets']);
            } else {
                $nickname = '';
                $value = '';
            }

            $rows[] = array(
                'posY' => -3 * count($rows),
                'rank' => count($rows) + 1,
                'isPlaytime' => $type === 'playtime',
                'isRank' => $type === 'ranks',
                'nickname' => $widget->handleSpecialChars($nickname),
                'value' => $widget->handleSpecialChars($value),
            );
        }

        $widget->setParam("bgSizeY", (3 * $nbFields) + 4.5);
        $widget->setParam("rows",    $rows);
    }

    public function onBeginMap($map, $warmUp, $matchContinuation)
    {
        $this->hide();
    }

    public function onBeginMatch()
    {
        $this->hide();
    }

    public function onEndMatch($rankings, $winnerTeamOrMap)
    {
        if ($this->storage->getCleanGamemodeName() == "endurocup" && \ManiaLivePlugins\eXpansion\Endurance\Endurance::$last_round == false) {
            return;
        }
        $this->displayWidgets();
    }

    public function hide()
    {
        if ($this->widget1 instanceof Widget) {
            $this->widget1->erase();
        }
        if ($this->widget2 instanceof Widget) {
            $this->widget2->erase();
        }
        if ($this->widget3 instanceof Widget) {
            $this->widget3->erase();
        }
    }

    public function eXpOnUnload()
    {
        $this->hide();
        $this->widget1 = null;
        $this->widget2 = null;
        $this->widget3 = null;
        $this->config = null;
        $this->dao = null;
        parent::eXpOnUnload();
    }
}
