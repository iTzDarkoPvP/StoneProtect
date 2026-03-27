<?php

namespace StoneProtect;

use pocketmine\scheduler\Task;

class VisualizacionTask extends Task{
    private $plugin;
    
    public function __construct(Main $plugin){
        $this->plugin = $plugin;
    }
    
    public function onRun($currentTick){
        $visualizaciones = $this->plugin->getVisualizaciones();
        foreach($visualizaciones as $playerName => $active){
            $player = $this->plugin->getServerPublic()->getPlayerExact($playerName);
            if($player !== null && $player->isOnline()){
                $proteccion = $this->plugin->getProteccionEnPosicionPublic($player->x, $player->y, $player->z, $player->getLevel());
                if($proteccion !== null){
                    $this->plugin->mostrarParticulasPublic($player, $proteccion);
                }
            } else{
                $this->plugin->desactivarVisualizacionPublic($playerName);
            }
        }
    }
}

class VisualizacionDelayTask extends Task{
    private $plugin;
    private $playerName;
    
    public function __construct(Main $plugin, $playerName){
        $this->plugin = $plugin;
        $this->playerName = $playerName;
    }
    
    public function onRun($currentTick){
        $visualizaciones = $this->plugin->getVisualizaciones();
        if(isset($visualizaciones[$this->playerName])){
            $this->plugin->desactivarVisualizacionPublic($this->playerName);
            $player = $this->plugin->getServerPublic()->getPlayerExact($this->playerName);
            if($player !== null && $player->isOnline()){
                $player->sendMessage($this->plugin->getMensajePublic("visualizacion-auto-desactivada"));
            }
        }
    }
}