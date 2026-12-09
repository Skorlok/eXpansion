<?php

namespace ManiaLivePlugins\eXpansion\MapRatings;

use ManiaLivePlugins\eXpansion\Core\Database\Database;
use ManiaLivePlugins\eXpansion\Core\types\ExpPlugin;
use ManiaLivePlugins\eXpansion\AdminGroups\AdminGroups;
use ManiaLivePlugins\eXpansion\AdminGroups\Permission;
use ManiaLivePlugins\eXpansion\Helpers\ArrayOfObj;
use ManiaLivePlugins\eXpansion\Helpers\Formatting;
use ManiaLivePlugins\eXpansion\Gui\ManiaLink\Widget;
use ManiaLivePlugins\eXpansion\Gui\ManiaLink\Window;
use ManiaLivePlugins\eXpansion\Gui\Structures\Script;
use ManiaLivePlugins\eXpansion\MapRatings\Structures\PlayerVote;
use ManiaLivePlugins\eXpansion\MapRatings\Classes\Connection as mxConnection;
use ManiaLivePlugins\eXpansion\MapRatings\Events\MXKarmaEvent;
use ManiaLivePlugins\eXpansion\MapRatings\Structures\MXRating;
use ManiaLivePlugins\eXpansion\MapRatings\Structures\MXVote;

class MapRatings extends ExpPlugin
{

    private $rating = 0;

    private $ratingTotal = 0;

    /** @var Config */
    private $config;

    private $msg_rating;

    private $msg_noRating;

    private $pendingRatings = array();

    private $oldRatings = array();

    /** @var Connection */
    private $mxConnection;

    private $mxMapStart = -1;

    private $mxErrorCount = 0;

    /** @var MXRating */
    private $mxRatings = null;

    /** @var String[][] */
    private $mx_votes = array();

    /** @var MXVote[] */
    private $mx_votesTemp = array();

    private $mx_msg_error;
    private $mx_msg_connected;
    private $msg_rating_only_mx;
    private $msg_rating_mx;
    private $msg_rating_mx_no_votes;

    private $msg_not_enough_finishes;

    private $settingsChanged = array();

    private $widget;
    private $widgetEndMap;

    /** @var Window */
    private $ratingsManagerWindow;

    /** @var MapRatingsDao */
    private $dao;

    public function eXpOnInit()
    {
        $this->config = Config::getInstance();

        $this->setPublicMethod("getPlayersRatingsForAllMaps");

        $this->widget = new Widget("MapRatings\Gui\Widgets\RatingsWidget.xml");
        $this->widget->setName("Map Ratings Widget");
        $this->widget->setLayer("normal");
        $this->widget->setSize(34, 10);
        if ($this->storage->simpleEnviTitle == "TM") {
            $this->widget->registerScript(new Script("Gui/Scripts/EdgeWidget"));
        }

        $this->widgetEndMap = new Widget("MapRatings\Gui\Widgets\EndMapRatings.xml");
        $this->widgetEndMap->setName("Map ratings (endmap)");
        $this->widgetEndMap->setLayer("normal");
        $this->widgetEndMap->setSize(90, 25);

        $script = new Script("MapRatings\Gui\Script");
        $script->setParam("rate_0", 'exp:eXpansion.MapRatings:saveRating:0');
        $script->setParam("rate_1", 'exp:eXpansion.MapRatings:saveRating:1');
        $script->setParam("rate_2", 'exp:eXpansion.MapRatings:saveRating:2');
        $script->setParam("rate_3", 'exp:eXpansion.MapRatings:saveRating:3');
        $script->setParam("rate_4", 'exp:eXpansion.MapRatings:saveRating:4');
        $script->setParam("rate_5", 'exp:eXpansion.MapRatings:saveRating:5');
        $this->widgetEndMap->registerScript($script);
    }

    public function eXpOnLoad()
    {
        $this->dao = new MapRatingsDao(Database::getConnection());
        $this->enableDedicatedEvents();
        $this->msg_rating_mx = eXpGetMessage('#rating#Map Approval Rating: #variable#%2$s#rating# (#variable#%3$s #rating#votes), MX: #variable#%4$s#rating# (#variable#%5$s #rating#votes).  Your Rating: #variable#%6$s#rating# / #variable#5');
        $this->msg_rating_only_mx = eXpGetMessage('#rating#Map Approval Rating: not been rated yet, MX: #variable#%2$s#rating# (#variable#%3$s #rating#votes)');
        $this->msg_rating_mx_no_votes = eXpGetMessage('#rating#Map Approval Rating: #variable#%2$s#rating# (#variable#%3$s #rating#votes), MX: not been rated yet.  Your Rating: #variable#%4$s#rating# / #variable#5');
        $this->msg_not_enough_finishes = eXpGetMessage('#admin_error#You need to finish this Map at least #variable#%s#admin_error# time before being able to vote!');
        
        
        $this->msg_rating = eXpGetMessage('#rating#Map Approval Rating: #variable#%2$s#rating# (#variable#%3$s #rating#votes).  Your Rating: #variable#%4$s#rating# / #variable#5');
        $this->msg_noRating = eXpGetMessage('#rating# $iMap has not been rated yet!');


        $this->dao->installSchema();

        $cmd = $this->registerChatCommand("---", "vote_moinsmoinsmoins", 0, true);
        $cmd->help = '/---';

        $cmd = $this->registerChatCommand("--", "vote_moinsmoins", 0, true);
        $cmd->help = '/--';

        $cmd = $this->registerChatCommand("-", "vote_moins", 0, true);
        $cmd->help = '/-';

        $cmd = $this->registerChatCommand("+", "vote_plus", 0, true);
        $cmd->help = '/+';

        $cmd = $this->registerChatCommand("++", "vote_plusplus", 0, true);
        $cmd->help = '/++';

        $cmd = $this->registerChatCommand("+++", "vote_plusplusplus", 0, true);
        $cmd->help = '/+++';

        $cmd = $this->registerChatCommand("rating", "chatRating", 0, true);
        $cmd->help = 'Show the rating message';

        $cmd = $this->registerChatCommand("karma", "chatRating", 0, true);
        $cmd->help = 'Show the rating message';

        $this->setPublicMethod("getRatings");
        $this->setPublicMethod("showRatingsManager");

        $this->mxConnection = new mxConnection();
        $this->mx_msg_error = eXpGetMessage('MXKarma error %1$s: %2$s');
        $this->mx_msg_connected = eXpGetMessage('MXKarma connection Success!');
    }

    public function eXpOnReady()
    {
        $this->registerManialinkCallback('saveRating', false, true);
        $this->registerManialinkCallback('showRatingsManager');
        $this->registerManialinkCallback('autoRemove');

        $this->ratingsManagerWindow = new Window("MapRatings\Gui\Windows\MapRatingsManager.xml");
        $this->ratingsManagerWindow->setName("MapRatingsManager");
        $this->ratingsManagerWindow->setSize(120, 90);

        $this->reload();

        $this->showWidget();

        $this->affectAllRatings();


        \ManiaLive\Event\Dispatcher::register(MXKarmaEvent::getClass(), $this);

        $this->mxMapStart = time();
        if ($this->config->mxKarmaEnabled) {
            $this->tryConnect();
        }
    }

    private function tryConnect()
    {
        $admins = AdminGroups::getInstance();
        $this->config = Config::getInstance();
        if (!$this->mxConnection->isConnected()) {
            if (empty($this->config->mxKarmaServerLogin) || empty($this->config->mxKarmaApiKey)) {
                $admins->announceToPermission(Permission::EXPANSION_PLUGIN_SETTINGS, "#admin_error#Server login or/and Server code is empty in MXKarma Configuration");
                $this->console("Server code or/and login is not configured for MXKarma plugin!");
                return;
            }
            $this->mxConnection->connect($this->config->mxKarmaServerLogin, $this->config->mxKarmaApiKey);
        } else {
            $admins->announceToPermission(Permission::EXPANSION_PLUGIN_SETTINGS, "#admin_error#Tried to connect to MXKarma, but connection is already made.");
            $this->console("Tried to connect to MXKarma, but connection is already made.");
        }
    }

    public function onSettingsChanged(\ManiaLivePlugins\eXpansion\Core\types\config\Variable $var)
    {
        $this->config = Config::getInstance();
        $this->mxErrorCount = 0;
        if ($this->config->mxKarmaEnabled) {
            $this->settingsChanged[$var->getName()] = true;
            if (array_key_exists("mxKarmaApiKey", $this->settingsChanged) && array_key_exists("mxKarmaServerLogin", $this->settingsChanged)) {
                $this->tryConnect();
                $this->settingsChanged = array();

                $this->mxRatings = null;
                $this->mx_votes = array();
                $this->mx_votesTemp = array();
                $this->mxMapStart = time();
                if ($this->mxConnection->isConnected()) {
                    $this->mxConnection->getRatings($this->getPlayers(), false);
                }
            }
        } else {
            $this->showWidget();
        }
    }

    public function showWidget($votes = null, $nbVotes = null)
    {
        if ($this->storage->simpleEnviTitle == "SM") {
            $this->widget->setPosition($this->config->mapRating_PosX_Shootmania, $this->config->mapRating_PosY_Shootmania, 0);
        } else {
            $this->widget->setPosition($this->config->mapRating_PosX, $this->config->mapRating_PosY, 0);
        }
        
        if ($votes === null) {
            $votes = $this->rating * 20;
            $nbVotes = $this->ratingTotal;
            if ($this->config->mxKarmaEnabled && $this->mxRatings != null) {
                if ($this->mxRatings->votecount > 0) {
                    $votes = $this->mxRatings->voteaverage;
                    $nbVotes = $this->mxRatings->votecount;
                }
            }
        }

        $color = "fff";
        if ($votes < 30) {
            $color = str_replace("$", "", $this->config->colorUnder30);
        }
        if ($votes >= 30) {
            $color = str_replace("$", "", $this->config->colorAbove30);
        }
        if ($votes > 60) {
            $color = str_replace("$", "", $this->config->colorAbove60);
        }

        $this->widget->setParam("ratingRatio", ($votes/100));
        $this->widget->setParam("rating", round($votes));
        $this->widget->setParam("color", $color);
        $this->widget->setParam("nbVotes", $nbVotes);
        
        $this->widget->show(null, true);
    }

    public function showEndMapWidget($logins)
    {
        $this->widgetEndMap->setPosition($this->config->endMapRating_PosX, $this->config->endMapRating_PosY, 0);
        $this->widgetEndMap->setParam("mapName", $this->widgetEndMap->handleSpecialChars(Formatting::stripCodes($this->storage->currentMap->name, "wosn")));
        $this->widgetEndMap->show($logins);
    }

    public function MXKarma_onConnected()
    {
        $this->mxConnection->getRatings($this->getPlayers(), false);
    }

    public function MXKarma_onDisconnected()
    {

    }

    public function MXKarma_onError($state, $number, $reason)
    {
        $this->mxErrorCount++;

        if ($reason == "invalid session" || $this->mxErrorCount < 2) {
            $this->mxConnection->connect($this->config->mxKarmaServerLogin, $this->config->mxKarmaApiKey);
            return;
        }
        $this->eXpChatSendServerMessage($this->mx_msg_error, null, array($state, $reason));
        $this->console("MXKarma error  " . $state . ": " . $reason);
    }

    public function MXKarma_onVotesRecieved(MXRating $votes)
    {
        if ($this->mxRatings == null) {

            $this->mxRatings = $votes;
            $this->mx_votes = array();
            foreach ($votes->votes as $vote) {
                $this->mx_votes[] = $vote;
            }

            $this->showWidget();

            //send msg
            if ($this->config->sendBeginMapNotices) {
                if ($this->ratingTotal == 0 && $this->mxRatings->votecount == 0) {
                    $this->eXpChatSendServerMessage($this->msg_noRating, null, array(Formatting::stripCodes($this->storage->currentMap->name, 'wosnm')));
                } else {
                    foreach ($this->storage->players as $login => $player) {
                        $this->sendRatingMsg($login, null);
                    }
                    foreach ($this->storage->spectators as $login => $player) {
                        $this->sendRatingMsg($login, null);
                    }
                }
            }

        } else {
            foreach ($votes->votes as $vote) {
                $this->mx_votes[] = $vote;
                $this->mxRatings->votes[] = $vote;
            }
        }
    }

    public function MXKarma_onVotesSave($isSuccess)
    {
        if ($isSuccess) {
            $this->console("MXKarma saved successfully!");
        } else {
            $this->console("Failed to save MXKarma!");
        }
    }

    public function getPlayers()
    {
        $players = array();

        $players = array_keys($this->storage->players);
        array_merge($players, array_keys($this->storage->players));

        $spectators = array_keys($this->storage->spectators);
        array_merge($spectators, array_keys($this->storage->spectators));

        $total = array_merge($spectators, $players);
        return $total;
    }

    public function getRatings()
    {
        $out = array();
        foreach ($this->dao->getAverages() as $uid => $average) {
            $out[$uid] = new Structures\Rating($average['rating'], $average['total'], $uid);
        }

        return $out;
    }

    /**
     * Will affect the rating to all the maps in the storage
     */
    public function affectAllRatings()
    {
        $mapsByUid = array();
        foreach ($this->storage->maps as $map) {
            $mapsByUid[$map->uId] = $map;
        }

        foreach ($this->dao->getAverages(array_keys($mapsByUid)) as $uid => $average) {
            if (isset($mapsByUid[$uid])) {
                $mapsByUid[$uid]->mapRating = new Structures\Rating($average['rating'], $average['total'], $uid);
            }
        }
    }

    public function getPlayersRatingsForAllMaps($login)
    {
        $mapsByUid = array();
        foreach ($this->storage->maps as $map) {
            $mapsByUid[$map->uId] = $map;
        }

        foreach ($this->dao->getPlayerRatings($login, array_keys($mapsByUid)) as $uid => $rating) {
            if (isset($mapsByUid[$uid]->mapRating)) {
                $mapsByUid[$uid]->mapRating->playerVotes[$login] = $rating;
            }
        }
    }

    /**
     *
     * @param null|string|\Maniaplanet\DedicatedServer\Structures\Map $uId
     *
     * @return PlayerVote[]
     */
    public function getVotesForMap($uId = null)
    {
        if ($uId == null) {
            $uId = $this->storage->currentMap->uId;
        } else {
            if ($uId instanceof \Maniaplanet\DedicatedServer\Structures\Map) {
                $uId = $uId->uId;
            }
        }

        $out = array();
        foreach ($this->dao->getMapVotes($uId) as $data) {
            $vote = PlayerVote::fromArray($data);
            $out[$vote->login] = $vote;
        }

        return $out;
    }

    public function reload()
    {
        $average = $this->dao->getMapAverage($this->storage->currentMap->uId);

        $this->rating = $average['rating'];
        $this->ratingTotal = $average['total'];
        $this->oldRatings = $this->getVotesForMap($this->storage->currentMap->uId);
    }

    public function saveRatings()
    {
        try {

            if (empty($this->pendingRatings)) {
                return;
            }

            $this->dao->saveVotes($this->storage->currentMap->uId, $this->pendingRatings);
            $this->pendingRatings = array();

            $average = $this->dao->getMapAverage($this->storage->currentMap->uId);
            foreach ($this->storage->maps as $map) {
                if ($map->uId == $this->storage->currentMap->uId) {
                    $map->mapRating = new Structures\Rating($average['rating'], $average['total'], $this->storage->currentMap->uId);
                    break;
                }
            }

        } catch (\Exception $e) {
            $this->pendingRatings = array();
            $this->console("Error in MapRating: " . $e->getMessage());
        }
    }

    public function saveRating($login, $rating)
    {
        $this->widgetEndMap->erase($login);

        if ($this->config->karmaRequireFinishes > 0) {
            if ($this->isPluginLoaded('\ManiaLivePlugins\\eXpansion\\LocalRecords\\LocalRecords')) {
                $localrecs = $this->callPublicMethod("\\ManiaLivePlugins\\eXpansion\\LocalRecords\\LocalRecords", "getRecords");

                $player_localrec = ArrayOfObj::getObjbyPropValue($localrecs, "login", $login);

                if ($player_localrec) {
                    if ($player_localrec->nbFinish < $this->config->karmaRequireFinishes) {
                        $this->eXpChatSendServerMessage($this->msg_not_enough_finishes, $login, array($this->config->karmaRequireFinishes));
                        return;
                    }
                } else {
                    $this->eXpChatSendServerMessage($this->msg_not_enough_finishes, $login, array($this->config->karmaRequireFinishes));
                    return;
                }
            }
        }

        if ($this->config->mxKarmaEnabled) {
            $player = $this->storage->getPlayerObject($login);
            $this->vote($player, $rating*20);
        }

        $oldRating = 0;
        $sum = $this->rating * $this->ratingTotal;

        if (isset($this->pendingRatings[$login])) {
            $oldRating = $this->pendingRatings[$login];
        } else {
            if (isset($this->oldRatings[$login])) {
                $oldRating = $this->oldRatings[$login]->rating;
            } else {
                $this->ratingTotal++;
            }
        }

        if ($this->ratingTotal == 0) {
            $this->rating = $rating;
        } else {
            $this->rating = ($sum - $oldRating + $rating) / $this->ratingTotal;
        }

        $this->pendingRatings[$login] = $rating;

        if (!$this->config->mxKarmaEnabled) {
            $this->showWidget();
        }

        $this->sendRatingMsg($login, $rating);
    }

    public function vote($player, $vote)
    {
        if ($this->mxRatings == null) {
            return;
        }
        $oldVote = $this->getObjbyPropValue($this->mxRatings->votes, "login", $player->login);

        if ($oldVote) {
            if ($oldVote[0]->vote == $vote) {
                $this->eXpChatSendServerMessage("Vote registered for MXKarma", $player->login);
                return;
            } else {
                if ($this->mxRatings->votecount != 1) {

                    $reAverage = ($this->mxRatings->voteaverage) - (($oldVote[0]->vote - $this->mxRatings->voteaverage) / ($this->mxRatings->votecount-1));
                    $this->mxRatings->votecount -= 1;
                    $this->mxRatings->voteaverage = $reAverage;
                    unset($this->mxRatings->votes[$oldVote[1]]);
                    $this->mxRatings->votes = array_values($this->mxRatings->votes);

                } else {

                    $this->mxRatings->votecount = 0;
                    $this->mxRatings->voteaverage = 50;
                    unset($this->mxRatings->votes[$oldVote[1]]);
                    $this->mxRatings->votes = array_values($this->mxRatings->votes);

                }
            }
        }
        
        $this->mx_votesTemp[$player->login] = new MXVote($player, $vote);
        $this->eXpChatSendServerMessage("Vote registered for MXKarma", $player->login);

        $x = 0;
        $avgTempVotes = 0;
        foreach ($this->mx_votesTemp as $vote) {
            $avgTempVotes += $vote->vote;
            $x++;
        }
        if ($x > 0) {
            $avgTempVotes = $avgTempVotes / $x;
        }
        $newAverage = (($this->mxRatings->voteaverage * $this->mxRatings->votecount) + ($avgTempVotes*$x)) / ($this->mxRatings->votecount+$x);

        $this->showWidget($newAverage, ($this->mxRatings->votecount+$x));
    }

    public function getObjbyPropValue(&$array, $prop, $value)
    {
        if (!is_array($array)) {
            return false;
        }

        $index = 0;
        foreach ($array as $class) {
            if (!property_exists($class, $prop)) {
                throw new \Exception("Property $prop doesn't exists!");
            }

            if ($class->$prop == $value) {
                return array($class, $index);
            }
            $index++;
        }
        return false;
    }

    public function sendRatingMsg($login, $playerRating)
    {
        if ($login != null) {
            if ($this->config->mxKarmaEnabled && $this->mxRatings != null) {

                if ($this->ratingTotal == 0 && $this->mxRatings->votecount == 0) {
                    $this->eXpChatSendServerMessage($this->msg_noRating, $login, array(Formatting::stripCodes($this->storage->currentMap->name, 'wosnm')));
                    return;
                }
                if ($playerRating === null) {
                    $playerRating = $this->dao->getPlayerRating($this->storage->currentMap->uId, $login);
                    if ($playerRating === null) {
                        $playerRating = '-';
                    }
                }

                $rating = ($this->rating / 5) * 100;
                $rating = round($rating) . "%";

                $x = 0;
                $avgTempVotes = 0;
                foreach ($this->mx_votesTemp as $vote) {
                    $avgTempVotes += $vote->vote;
                    $x++;
                }
                if ($x > 0) {
                    $avgTempVotes = $avgTempVotes / $x;
                }

                if ($this->mxRatings->votecount + $x == 0) {
                    $mxAverage = 0;
                } else {
                    $mxAverage = (($this->mxRatings->voteaverage * $this->mxRatings->votecount) + ($avgTempVotes*$x)) / ($this->mxRatings->votecount+$x);
                    $mxAverage = round($mxAverage) . "%";
                }

                if ($this->ratingTotal == 0) {
                    $this->eXpChatSendServerMessage($this->msg_rating_only_mx, $login, array(Formatting::stripCodes($this->storage->currentMap->name, 'wosnm'), $mxAverage, $this->mxRatings->votecount+$x, $playerRating));
                } else {
                    if ($this->mxRatings->votecount + $x == 0) {
                        $this->eXpChatSendServerMessage($this->msg_rating_mx_no_votes, $login, array(Formatting::stripCodes($this->storage->currentMap->name, 'wosnm'), $rating, $this->ratingTotal, $playerRating));
                    } else {
                        $this->eXpChatSendServerMessage($this->msg_rating_mx, $login, array(Formatting::stripCodes($this->storage->currentMap->name, 'wosnm'), $rating, $this->ratingTotal, $mxAverage, $this->mxRatings->votecount+$x, $playerRating));
                    }
                }

            } else {

                if ($this->ratingTotal == 0) {
                    $this->eXpChatSendServerMessage($this->msg_noRating, $login, array(Formatting::stripCodes($this->storage->currentMap->name, 'wosnm')));
                    return;
                }
                if ($playerRating === null) {
                    $playerRating = $this->dao->getPlayerRating($this->storage->currentMap->uId, $login);
                    if ($playerRating === null) {
                        $playerRating = '-';
                    }
                }

                $rating = ($this->rating / 5) * 100;
                $rating = round($rating) . "%";
                $this->eXpChatSendServerMessage($this->msg_rating, $login, array(Formatting::stripCodes($this->storage->currentMap->name, 'wosnm'), $rating, $this->ratingTotal, $playerRating));

            }
        }
    }

    public function autoRemove($login)
    {
        if (\ManiaLivePlugins\eXpansion\AdminGroups\AdminGroups::hasPermission($login, Permission::MAP_REMOVE_MAP)) {

            $filenames = array();
            foreach ($this->autoMapManager_getMaps() as $rating) {
                $filenames[] = $rating->map->fileName;
            }

            try {
                $this->connection->removeMapList($filenames);
                $this->eXpChatSendServerMessage(eXpGetMessage("Maps with bad rating removed successfully."));
                $this->ratingsManagerWindow->erase($login);
            } catch (\Exception $e) {
                $this->eXpChatSendServerMessage("#error#Error: %s", $login, array($e->getMessage()));
            }
        }
    }

    /**
     *
     * @return \ManiaLivePlugins\eXpansion\MapRatings\MapRating[]
     */
    public function autoMapManager_getMaps()
    {
        $items = array();
        foreach ($this->getRatings() as $uid => $rating) {
            $value = round(($rating->rating / 5) * 100);
            if ($rating->totalvotes >= $this->config->minVotes && $value <= $this->config->removeTresholdPercentage) {
                $map = \ManiaLivePlugins\eXpansion\Helpers\ArrayOfObj::getObjbyPropValue($this->storage->maps, "uId", $uid);
                if ($map) {
                    $items[] = new Structures\MapRating($rating, $map);
                }
            }
        }
        return $items;
    }

    public function showRatingsManager($login)
    {
        if (!\ManiaLivePlugins\eXpansion\AdminGroups\AdminGroups::hasPermission($login, Permission::MAP_REMOVE_MAP)) {
            return;
        }

        $items = array();
        $data  = array();
        $i     = 0;
        foreach ($this->autoMapManager_getMaps() as $rating) {
            $items[$i] = array(
                $rating->map->environnement,
                Formatting::stripColors(Formatting::stripStyles($rating->map->name)),
                '$000' . $rating->map->author,
                \ManiaLive\Utilities\Time::fromTM($rating->map->goldTime),
                $rating->rating,
                $rating->totalvotes,
            );
            $data[$i] = array(-1, -1, -1, -1, -1, -1);
            $i++;
        }

        $this->ratingsManagerWindow->setTitle("Ratings Manager");
        $this->ratingsManagerWindow->setParam("ratingItems", $items);
        $this->ratingsManagerWindow->setParam("ratingData",  $data);
        $this->ratingsManagerWindow->setParam("actionRemove",  \ManiaLivePlugins\eXpansion\Gui\Gui::createConfirm("exp:eXpansion.MapRatings:autoRemove"));
        $this->ratingsManagerWindow->show($login);
    }

    public function chatRating($login = null)
    {
        if ($login !== null) {
            $this->sendRatingMsg($login, null);
        }
    }

    public function onPlayerConnect($login, $isSpectator)
    {
        if ($this->config->mxKarmaEnabled) {
            if ($this->mxConnection->isConnected()) {
                $playerVote = false;
                if ($this->mxRatings != null) {
                    $playerVote = ArrayOfObj::getObjbyPropValue($this->mxRatings->votes, "login", $login);
                }
                if (!$playerVote) {
                    if (!array_key_exists($login, $this->mx_votesTemp)) {
                        $this->mxConnection->getRatings(array($login), true);
                    }
                }
            }
        }

        if ($this->config->sendBeginMapNotices) {
            $this->sendRatingMsg($login, null);
        }
    }

    public function onBeginMap($var, $var2, $var3)
    {
        $this->mxRatings = null;
        $this->mx_votes = array();
        $this->mx_votesTemp = array();
        $this->mxMapStart = time();
        if ($this->config->mxKarmaEnabled) {
            if ($this->mxConnection->isConnected()) {
                $this->mxConnection->getRatings($this->getPlayers(), false);
            } else {
                $this->tryConnect();
            }
        }

        $this->reload();

        $this->widgetEndMap->erase();

        $this->showWidget();

        //send msg
        if ($this->config->sendBeginMapNotices && !$this->config->mxKarmaEnabled) {
            if ($this->ratingTotal == 0) {
                $this->eXpChatSendServerMessage($this->msg_noRating, null, array(Formatting::stripCodes($this->storage->currentMap->name, 'wosnm')));
            } else {
                foreach ($this->storage->players as $login => $player) {
                    $this->sendRatingMsg($login, null);
                }
                foreach ($this->storage->spectators as $login => $player) {
                    $this->sendRatingMsg($login, null);
                }
            }
        }
    }

    public function onEndMap($rankings, $map, $wasWarmUp, $matchContinuesOnNextMap, $restartMap)
    {
        $this->saveRatings();

        //Updating ratings in map object
        if (!isset($this->storage->currentMap->mapRating)) {
            $this->storage->currentMap->mapRating = new Structures\Rating($this->rating, $this->ratingTotal, $this->storage->currentMap->uId);
        } else {
            $this->storage->currentMap->mapRating->rating = $this->rating;
            $this->storage->currentMap->mapRating->totalvotes = $this->ratingTotal;
        }

        $this->widget->erase();
        $this->widgetEndMap->erase();

        // MXKarma
        if ($this->config->mxKarmaEnabled) {
            $newVotes = array();

            foreach ($this->mx_votesTemp as $login => $vote) {
                $newVotes[] = $vote;
            }

            if (count($newVotes) > 0) {
                $outArray = array();
                foreach ($newVotes as $login => $vote) {
                    $outArray[] = $vote;
                }

                $this->mxConnection->saveVotes($this->storage->currentMap, time() - $this->mxMapStart, $outArray);
            }
        }
    }

    public function onBeginMatch()
    {
        $this->widgetEndMap->erase();

        if (!$this->config->mxKarmaEnabled) {
            $this->showWidget();
        }
    }

    public function onEndMatch($rankings = "", $winnerTeamOrMap = "")
    {
        if ($this->config->showPodiumWindow) {
            $ratings = $this->getVotesForMap(null);

            $logins = array();
            foreach ($this->storage->players + $this->storage->spectators as $login => $player) {
                if (array_key_exists($login, $ratings) == false) {
                    $logins[$login] = $login;
                }
                if ($this->config->karmaRequireFinishes > 0) {
                    if ($this->isPluginLoaded('\ManiaLivePlugins\\eXpansion\\LocalRecords\\LocalRecords')) {
                        $localrecs = $this->callPublicMethod("\\ManiaLivePlugins\\eXpansion\\LocalRecords\\LocalRecords", "getRecords");

                        $player_localrec = ArrayOfObj::getObjbyPropValue($localrecs, "login", $login);

                        if ($player_localrec) {
                            if ($player_localrec->nbFinish < $this->config->karmaRequireFinishes) {
                                unset($logins[$login]);
                            }
                        } else {
                            unset($logins[$login]);
                        }
                    }
                }
                if (array_key_exists($login, $this->pendingRatings)) {
                    unset($logins[$login]);
                }
            }

            if (sizeof($logins) > 0) {
                $this->showEndMapWidget($logins);
            }
        }
    }

    public function vote_moinsmoinsmoins($fromLogin)
    {
        $this->saveRating($fromLogin, 0);
    }

    public function vote_moinsmoins($fromLogin)
    {
        $this->saveRating($fromLogin, 1);
    }

    public function vote_moins($fromLogin)
    {
        $this->saveRating($fromLogin, 2);
    }

    public function vote_plus($fromLogin)
    {
        $this->saveRating($fromLogin, 3);
    }

    public function vote_plusplus($fromLogin)
    {
        $this->saveRating($fromLogin, 4);
    }

    public function vote_plusplusplus($fromLogin)
    {
        $this->saveRating($fromLogin, 5);
    }

    public function onPlayerChat($playerUid, $login, $text, $isRegistredCmd)
    {
        if ($playerUid == 0) {
            return;
        }
        if ($text == "0/5") {
            $this->saveRating($login, 0);
        }
        if ($text == "1/5") {
            $this->saveRating($login, 1);
        }
        if ($text == "2/5") {
            $this->saveRating($login, 2);
        }
        if ($text == "3/5") {
            $this->saveRating($login, 3);
        }
        if ($text == "4/5") {
            $this->saveRating($login, 4);
        }
        if ($text == "5/5") {
            $this->saveRating($login, 5);
        }

        if ($text == "---") {
            $this->saveRating($login, 0);
        }
        if ($text == "--") {
            $this->saveRating($login, 1);
        }
        if ($text == "-") {
            $this->saveRating($login, 2);
        }
        if ($text == "+") {
            $this->saveRating($login, 3);
        }
        if ($text == "++") {
            $this->saveRating($login, 4);
        }
        if ($text == "+++") {
            $this->saveRating($login, 5);
        }
    }

    public function eXpOnUnload()
    {
        $this->widgetEndMap->erase();
        $this->widgetEndMap = null;
        $this->widget->erase();
        $this->widget = null;
        if ($this->ratingsManagerWindow instanceof Window) {
            $this->ratingsManagerWindow->erase();
        }
        $this->ratingsManagerWindow = null;

        \ManiaLive\Event\Dispatcher::unregister(MXKarmaEvent::getClass(), $this);
        unset($this->mxConnection);
    }
}
