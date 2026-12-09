<?php
/**
 * @author       Oliver de Cramer (oliverde8 at gmail.com)
 * @copyright    GNU GENERAL PUBLIC LICENSE
 *                     Version 3, 29 June 2007
 *
 * PHP version 5.3 and above
 *
 * LICENSE: This program is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program.  If not, see {http://www.gnu.org/licenses/}.
 */

namespace ManiaLivePlugins\eXpansion\LocalRecords;

use Maniaplanet\DedicatedServer\Structures\GameInfos;

class LocalRecords extends LocalBase
{
    /**
     * onPlayerFinish()
     * Function called when a player finishes.
     *
     * @param int $playerUid
     * @param string $login
     * @param int $timeOrScore
     *
     * @return void
     */
    public function onPlayerFinish($playerUid, $login, $timeOrScore)
    {
        //Checking for valid time
        if ($timeOrScore > 0) {
            $time = microtime(true);
            //We add the record to the buffer
            $checkpoints = $this->storage->getPlayerCheckpoints($login);
            if (end($checkpoints) != $timeOrScore) {
                $this->console("Player $login has a finish time of $timeOrScore but his last checkpoint is " . end($checkpoints) . ". Ignoring.");
                return;
            }
            if ($timeOrScore < 8388608) {
                $this->addRecordOfLaps($login, $timeOrScore, $checkpoints);
            }

            $this->debug("#### NEW RANK IN : " . (microtime(true) - $time) . "s BAD?");
        }
        parent::onPlayerFinish($playerUid, $login, $timeOrScore);
    }

    /**
     * @param \ManiaLivePlugins\eXpansion\Helpers\PlayerStorage $player
     * @param                        $time
     * @param                        $checkpoints
     * @param int $nbLap
     */
    public function onPlayerFinishLap($player, $time, $checkpoints, $nbLap)
    {
        $continuousLaps = self::eXpGetCurrentCompatibilityGameMode() == GameInfos::GAMEMODE_LAPS && $this->getNbOfLaps() === -1;
        if (($continuousLaps || $this->storage->getCleanGamemodeName() == "endurocup") && $time > 0 && $time < 8388608) {

            // if normal map, don't trigger the event for first lap :)
            if ($this->storage->currentMap->nbLaps == 0) {
                //  $this->console("mapNbLaps: " . $this->storage->currentMap->nbLaps);
                return;
            }

            $this->addRecordOfLaps($player->login, $time, $checkpoints);
        }
        parent::onPlayerFinishLap($player, $time, $checkpoints, $nbLap);
    }

    public function eXpOnReady()
    {
        parent::eXpOnReady();

        $this->enableScriptEvents("Maniaplanet.StartRound_Start");
    }

    public function eXpOnModeScriptCallback($callback, $array)
    {
        // on pourrait le mettre dans LocalBase, mais les autres plugins ont tous des getLapsSetting() à -1, donc seulement utile ici
        if ($callback == "Maniaplanet.StartRound_Start") {
            $this->checkLapsSetting();
        }
    }

    /**
     * @param string $login
     * @param bool $isSpectator
     */
    public function onPlayerConnect($login, $isSpectator)
    {
        parent::onPlayerConnect($login, $isSpectator);
    }

    /**
     * @param string $login
     * @param null $reason
     */
    public function onPlayerDisconnect($login, $reason = null)
    {
        parent::onPlayerDisconnect($login, $reason);
    }

    /**
     * @return string
     */
    protected function getScoreType()
    {
        return self::SCORE_TYPE_TIME;
    }

    /**
     * @param $score
     *
     * @return float|int|number|string
     */
    public function formatScore($score)
    {
        if (!is_numeric($score)) {
            return $score;
        }
        $time = \ManiaLive\Utilities\Time::fromTM($score);
        if (substr($time, 0, 2) === "0:") {
            $time = substr($time, 2);
        }

        return $time;
    }

    /**
     * @param $newTime
     * @param $oldTime
     *
     * @return bool
     */
    protected function isBetterTime($newTime, $oldTime)
    {
        return $newTime <= $oldTime;
    }

    /**
     * @param $newTime
     * @param $oldTime
     *
     * @return float|int|number|string
     */
    protected function secureBy($newTime, $oldTime)
    {
        $securedBy = \ManiaLive\Utilities\Time::fromTM($newTime - $oldTime);
        if (substr($securedBy, 0, 3) === "0:0") {
            $securedBy = substr($securedBy, 3);
        } else {
            if (substr($securedBy, 0, 2) === "0:") {
                $securedBy = substr($securedBy, 2);
            }
        }

        return $securedBy;
    }

    /**
     * @return string
     */
    protected function getDbOrderCriteria()
    {
        return 'record_score ASC, record_date ASC';
    }

    /**
     * @return int
     */
    protected function getLapsSetting()
    {
        if ($this->storage->getCleanGamemodeName() == "endurocup") {
            return -1;
        }

        $scriptSettings = $this->connection->getModeScriptSettings();
        if (!isset($scriptSettings['S_ForceLapsNb'])) {
            return -1;
        }

        $gamemode = self::eXpGetCurrentCompatibilityGameMode();
        if ($gamemode == GameInfos::GAMEMODE_LAPS && $this->config->lapsModeCountAllLaps) {
            return -1;
        }

        $laps = (int)$scriptSettings['S_ForceLapsNb'];
        if ($laps == 0 && ($gamemode == GameInfos::GAMEMODE_TIMEATTACK || $gamemode == GameInfos::GAMEMODE_LAPS)) {
            return -1;
        }

        return max(0, $laps);
    }
}
