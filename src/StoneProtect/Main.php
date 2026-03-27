<?php

namespace StoneProtect;

use pocketmine\plugin\PluginBase;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\Player;
use pocketmine\utils\Config;
use pocketmine\utils\TextFormat;
use pocketmine\math\Vector3;
use pocketmine\level\particle\FlameParticle;
use pocketmine\block\Block;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\inventory\ChestInventory;
use pocketmine\tile\Chest;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\inventory\InventoryOpenEvent;
use pocketmine\item\Item;
use pocketmine\level\Position;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\scheduler\Task;

class Main extends PluginBase implements Listener{

    private $config;
    private $mensajes;
    private $piedras;
    private $protecciones = [];
    private $visualizaciones = [];
    private $visualizacionTasks = [];
    private $jugadoresEnProteccion = [];
    private $homes = [];
    private $nextId = 1;

    public function onEnable(){
        $this->saveResource("config.yml");
        $this->saveResource("mensajes.yml");
        $this->saveResource("piedras.yml");
        
        $this->config = new Config($this->getDataFolder() . "config.yml", Config::YAML);
        $this->mensajes = new Config($this->getDataFolder() . "mensajes.yml", Config::YAML);
        $this->piedras = new Config($this->getDataFolder() . "piedras.yml", Config::YAML);
        
        $this->cargarProtecciones();
        $this->cargarHomes();
        
        if(!file_exists($this->getDataFolder() . "stones/")){
            mkdir($this->getDataFolder() . "stones/", 0777, true);
        }
        
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        
        $this->getServer()->getScheduler()->scheduleRepeatingTask(new VisualizacionTask($this), 10);
        
        $this->getLogger()->info(TextFormat::GREEN . $this->mensajes->get("plugin-habilitado"));
    }

    public function onDisable(){
        $this->guardarProtecciones();
        $this->guardarHomes();
        $this->guardarStonesUsuarios();
        
        foreach($this->visualizacionTasks as $task){
            $this->getServer()->getScheduler()->cancelTask($task->getTaskId());
        }
        
        $this->getLogger()->info(TextFormat::RED . $this->mensajes->get("plugin-deshabilitado"));
    }

    private function getArchivoUsuario($nombre){
        return $this->getDataFolder() . "stones/" . strtolower($nombre) . ".yml";
    }

    private function cargarDatosUsuario($nombre){
        $archivo = $this->getArchivoUsuario($nombre);
        if(file_exists($archivo)){
            return yaml_parse_file($archivo);
        }
        return ["protecciones" => [], "homes" => []];
    }

    private function guardarDatosUsuario($nombre, $datos){
        $archivo = $this->getArchivoUsuario($nombre);
        yaml_emit_file($archivo, $datos);
    }

    private function guardarStonesUsuarios(){
        foreach($this->protecciones as $proteccion){
            $datos = $this->cargarDatosUsuario($proteccion["owner"]);
            $datos["protecciones"][$proteccion["id"]] = $proteccion;
            $this->guardarDatosUsuario($proteccion["owner"], $datos);
        }
    }

    private function getMensaje($clave, $variables = []){
    $mensaje = $this->mensajes->get($clave, $clave);
    foreach ($variables as $key => $value){
        $mensaje = str_replace("{" . $key . "}", $value, $mensaje);
    }
    $mensaje = str_replace("{n}", "\n", $mensaje);
    
    $prefijo = $this->mensajes->get("prefijo");
    $prefijoLimpio = str_replace("{n}", "", $prefijo);
    
    if (strpos($mensaje, $prefijoLimpio) === 0) {
        return " \n" . $mensaje . " \n";
    }
    
    return " \n" . $prefijoLimpio . $mensaje . " \n";
}

    public function onCommand(CommandSender $sender, Command $command, $label, array $args){
        switch(strtolower($command->getName())){
            case "stone":
                return $this->comandoAdmin($sender, $args);
            case "stoneprotect":
                return $this->comandoUsuario($sender, $args);
        }
        return false;
    }

    private function comandoAdmin(CommandSender $sender, array $args){
        if(!$sender->hasPermission("stoneprotect.admin")){
            $sender->sendMessage($this->getMensaje("sin-permiso"));
            return true;
        }

        if(count($args) === 0){
            $sender->sendMessage($this->getMensaje("ayuda-stone-solo"));
            return true;
        }

        $subcomando = strtolower(array_shift($args));
        
        switch($subcomando){
            case "ayuda":
                $sender->sendMessage($this->getMensaje("ayuda-stone"));
                return true;

            case "addstone":
                if(count($args) < 5){
                    $sender->sendMessage($this->getMensaje("uso-addstone"));
                    return true;
                }
                $id = (int)$args[0];
                $rango = (int)$args[1];
                $precio = (int)$args[2];
                $name1 = $args[3];
                $name2 = implode(" ", array_slice($args, 4));
                
                $piedrasData = $this->piedras->getAll();
                $piedrasData[$id] = [
                    "range" => $rango,
                    "price" => $precio,
                    "name1" => $name1,
                    "name2" => $name2
                ];
                $this->piedras->setAll($piedrasData);
                $this->piedras->save();
                
                $sender->sendMessage($this->getMensaje("piedra-agregada", ["id" => $id, "name" => $name1]));
                return true;

            case "deletestone":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-deletestone"));
                    return true;
                }
                $id = (int)$args[0];
                $piedrasData = $this->piedras->getAll();
                if(!isset($piedrasData[$id])){
                    $sender->sendMessage($this->getMensaje("piedra-no-encontrada"));
                    return true;
                }
                unset($piedrasData[$id]);
                $this->piedras->setAll($piedrasData);
                $this->piedras->save();
                $sender->sendMessage($this->getMensaje("piedra-eliminada", ["id" => $id]));
                return true;

            case "stones":
                $piedrasData = $this->piedras->getAll();
                $sender->sendMessage($this->mensajes->get("lista-piedras"));
                foreach($piedrasData as $id => $data){
                    $sender->sendMessage(str_replace(
                        ["{id}", "{name}", "{price}", "{range}"],
                        [$id, $data["name1"], $data["price"], $data["range"]],
                        $this->mensajes->get("piedra-item")
                    ));
                }
                return true;

            case "remover":
                if(count($args) < 2){
                    $sender->sendMessage($this->getMensaje("uso-remover"));
                    return true;
                }
                $jugador = $args[0];
                $id = (int)$args[1];
                
                foreach($this->protecciones as $key => $proteccion){
                    if($proteccion["owner"] === strtolower($jugador) && $proteccion["id"] === $id){
                        unset($this->protecciones[$key]);
                        
                        $datos = $this->cargarDatosUsuario($jugador);
                        unset($datos["protecciones"][$id]);
                        $this->guardarDatosUsuario($jugador, $datos);
                        
                        $sender->sendMessage($this->getMensaje("proteccion-eliminada", ["name" => $proteccion["name"]]));
                        return true;
                    }
                }
                $sender->sendMessage($this->getMensaje("proteccion-no-encontrada"));
                return true;

            case "edit":
                if(count($args) < 3){
                    $sender->sendMessage($this->getMensaje("uso-edit"));
                    return true;
                }
                $jugador = $args[0];
                $id = (int)$args[1];
                $nuevoRango = (int)$args[2];
                
                foreach($this->protecciones as $key => $proteccion){
                    if($proteccion["owner"] === strtolower($jugador) && $proteccion["id"] === $id){
                        $this->protecciones[$key]["range"] = $nuevoRango;
                        
                        $datos = $this->cargarDatosUsuario($jugador);
                        if(isset($datos["protecciones"][$id])){
                            $datos["protecciones"][$id]["range"] = $nuevoRango;
                            $this->guardarDatosUsuario($jugador, $datos);
                        }
                        
                        $sender->sendMessage($this->getMensaje("rango-editado", ["id" => $id, "rango" => $nuevoRango]));
                        return true;
                    }
                }
                $sender->sendMessage($this->getMensaje("proteccion-no-encontrada"));
                return true;

            default:
                $sender->sendMessage($this->getMensaje("comando-invalido"));
                return true;
        }
    }

    private function comandoUsuario(CommandSender $sender, array $args){
        if(!$sender instanceof Player){
            $sender->sendMessage($this->getMensaje("consola-no-permitido"));
            return true;
        }

        if(count($args) === 0){
            $sender->sendMessage($this->getMensaje("ayuda-stoneprotect-solo"));
            return true;
        }

        $subcomando = strtolower(array_shift($args));
        $playerName = strtolower($sender->getName());
        $playerDisplayName = $sender->getName();
        $datosUsuario = $this->cargarDatosUsuario($playerName);
        
        switch($subcomando){
            case "ayuda":
                $sender->sendMessage($this->getMensaje("ayuda-stoneprotect"));
                return true;

            case "comprar":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-comprar"));
                    return true;
                }
                $id = (int)$args[0];
                $piedrasData = $this->piedras->getAll();
                if(!isset($piedrasData[$id])){
                    $sender->sendMessage($this->getMensaje("piedra-no-encontrada"));
                    return true;
                }
                $piedra = $piedrasData[$id];
                $economy = $this->getServer()->getPluginManager()->getPlugin($this->config->get("economy-plugin"));
                if($economy === null){
                    $sender->sendMessage($this->getMensaje("economy-no-encontrado"));
                    return true;
                }
                
                $dineroActual = $economy->myMoney($sender);
                if($dineroActual < $piedra["price"]){
                    $sender->sendMessage($this->getMensaje("dinero-insuficiente", [
                        "price" => $piedra["price"],
                        "dinero" => $dineroActual
                    ]));
                    return true;
                }
                $economy->reduceMoney($sender, $piedra["price"]);
                
                $item = Item::get($id, 0, 1);
                $item->setCustomName($piedra["name2"]);
                $sender->getInventory()->addItem($item);
                
                $sender->sendMessage($this->getMensaje("piedra-comprada", ["name" => $piedra["name1"]]));
                return true;

            case "lista":
                $piedrasData = $this->piedras->getAll();
                $sender->sendMessage($this->mensajes->get("lista-piedras"));
                foreach($piedrasData as $id => $data){
                    $sender->sendMessage(str_replace(
                        ["{id}", "{name}", "{price}", "{range}"],
                        [$id, $data["name1"], $data["price"], $data["range"]],
                        $this->mensajes->get("piedra-item")
                    ));
                }
                return true;

            case "homes":
                if(empty($datosUsuario["homes"])){
                    $sender->sendMessage($this->getMensaje("no-homes"));
                    return true;
                }
                
                $sender->sendMessage($this->getMensaje("lista-homes-titulo"));
                foreach($datosUsuario["homes"] as $homeName => $homeData){
                    $sender->sendMessage($this->getMensaje("home-item", [
                        "name" => $homeName,
                        "x" => round($homeData["x"], 1),
                        "y" => round($homeData["y"], 1),
                        "z" => round($homeData["z"], 1),
                        "world" => $homeData["world"]
                    ]));
                }
                return true;

            case "sethome":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-sethome"));
                    return true;
                }
                $homeName = $args[0];
                $proteccion = $this->getProteccionEnPosicion($sender->x, $sender->y, $sender->z, $sender->getLevel());
                if($proteccion === null || $proteccion["owner"] !== $playerName){
                    $sender->sendMessage($this->getMensaje("fuera-de-proteccion"));
                    return true;
                }
                if(isset($datosUsuario["homes"][$homeName])){
                    $sender->sendMessage($this->getMensaje("home-ya-existe"));
                    return true;
                }
                $datosUsuario["homes"][$homeName] = [
                    "x" => $sender->getX(),
                    "y" => $sender->getY(),
                    "z" => $sender->getZ(),
                    "world" => $sender->getLevel()->getName(),
                    "proteccion_id" => $proteccion["id"]
                ];
                $this->homes[$playerName][$homeName] = $datosUsuario["homes"][$homeName];
                $this->guardarDatosUsuario($playerName, $datosUsuario);
                $sender->sendMessage($this->getMensaje("home-establecido", ["name" => $homeName]));
                return true;

            case "delhome":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-delhome"));
                    return true;
                }
                $homeName = $args[0];
                if(!isset($datosUsuario["homes"][$homeName])){
                    $sender->sendMessage($this->getMensaje("home-no-existe"));
                    return true;
                }
                unset($datosUsuario["homes"][$homeName]);
                unset($this->homes[$playerName][$homeName]);
                $this->guardarDatosUsuario($playerName, $datosUsuario);
                $sender->sendMessage($this->getMensaje("home-eliminado", ["name" => $homeName]));
                return true;

            case "home":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-home"));
                    return true;
                }
                $homeName = $args[0];
                if(!isset($datosUsuario["homes"][$homeName])){
                    $sender->sendMessage($this->getMensaje("home-no-existe"));
                    return true;
                }
                $home = $datosUsuario["homes"][$homeName];
                $level = $this->getServer()->getLevelByName($home["world"]);
                if($level === null){
                    $sender->sendMessage($this->getMensaje("mundo-no-encontrado"));
                    return true;
                }
                $sender->teleport(new Position($home["x"], $home["y"], $home["z"], $level));
                $sender->sendMessage($this->getMensaje("home-teletransportado", ["name" => $homeName]));
                return true;

            case "agregar":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-agregar"));
                    return true;
                }
                $ayudante = strtolower($args[0]);
                $proteccion = $this->getProteccionEnPosicion($sender->x, $sender->y, $sender->z, $sender->getLevel());
                if($proteccion === null || $proteccion["owner"] !== $playerName){
                    $sender->sendMessage($this->getMensaje("no-en-proteccion"));
                    return true;
                }
                if(in_array($ayudante, $proteccion["helpers"])){
                    $sender->sendMessage($this->getMensaje("ya-ayudante"));
                    return true;
                }
                $this->protecciones[array_search($proteccion, $this->protecciones)]["helpers"][] = $ayudante;
                
                $datos = $this->cargarDatosUsuario($playerName);
                if(isset($datos["protecciones"][$proteccion["id"]])){
                    $datos["protecciones"][$proteccion["id"]]["helpers"][] = $ayudante;
                    $this->guardarDatosUsuario($playerName, $datos);
                }
                
                $sender->sendMessage($this->getMensaje("ayudante-agregado", ["player" => $this->getServer()->getPlayerExact($ayudante) ? $this->getServer()->getPlayerExact($ayudante)->getName() : $ayudante]));
                return true;

            case "remover":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-remover-user"));
                    return true;
                }
                $ayudante = strtolower($args[0]);
                $proteccion = $this->getProteccionEnPosicion($sender->x, $sender->y, $sender->z, $sender->getLevel());
                if($proteccion === null || $proteccion["owner"] !== $playerName){
                    $sender->sendMessage($this->getMensaje("no-en-proteccion"));
                    return true;
                }
                if(!in_array($ayudante, $proteccion["helpers"])){
                    $sender->sendMessage($this->getMensaje("no-ayudante"));
                    return true;
                }
                $key = array_search($ayudante, $this->protecciones[array_search($proteccion, $this->protecciones)]["helpers"]);
                unset($this->protecciones[array_search($proteccion, $this->protecciones)]["helpers"][$key]);
                
                $datos = $this->cargarDatosUsuario($playerName);
                if(isset($datos["protecciones"][$proteccion["id"]])){
                    $key = array_search($ayudante, $datos["protecciones"][$proteccion["id"]]["helpers"]);
                    unset($datos["protecciones"][$proteccion["id"]]["helpers"][$key]);
                    $this->guardarDatosUsuario($playerName, $datos);
                }
                
                $sender->sendMessage($this->getMensaje("ayudante-eliminado", ["player" => $this->getServer()->getPlayerExact($ayudante) ? $this->getServer()->getPlayerExact($ayudante)->getName() : $ayudante]));
                return true;

            case "transferir":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-transferir"));
                    return true;
                }
                $nuevoDueño = strtolower($args[0]);
                $proteccion = $this->getProteccionEnPosicion($sender->x, $sender->y, $sender->z, $sender->getLevel());
                if($proteccion === null || $proteccion["owner"] !== $playerName){
                    $sender->sendMessage($this->getMensaje("no-en-proteccion"));
                    return true;
                }
                
                $datosNuevoDueño = $this->cargarDatosUsuario($nuevoDueño);
                $proteccionesCount = count($datosNuevoDueño["protecciones"] ?? []);
                if($proteccionesCount >= $this->config->get("max-protections")){
                    $sender->sendMessage($this->getMensaje("no-puede-transferir"));
                    return true;
                }
                
                $this->protecciones[array_search($proteccion, $this->protecciones)]["owner"] = $nuevoDueño;
                
                $datosActual = $this->cargarDatosUsuario($playerName);
                if(isset($datosActual["protecciones"][$proteccion["id"]])){
                    $datosNuevoDueño["protecciones"][$proteccion["id"]] = $datosActual["protecciones"][$proteccion["id"]];
                    $datosNuevoDueño["protecciones"][$proteccion["id"]]["owner"] = $nuevoDueño;
                    unset($datosActual["protecciones"][$proteccion["id"]]);
                    
                    $this->guardarDatosUsuario($playerName, $datosActual);
                    $this->guardarDatosUsuario($nuevoDueño, $datosNuevoDueño);
                }
                
                $sender->sendMessage($this->getMensaje("proteccion-transferida", ["player" => $this->getServer()->getPlayerExact($nuevoDueño) ? $this->getServer()->getPlayerExact($nuevoDueño)->getName() : $nuevoDueño]));
                $nuevoJugador = $this->getServer()->getPlayerExact($nuevoDueño);
                if($nuevoJugador !== null){
                    $nuevoJugador->sendMessage($this->getMensaje("transferencia-recibida", ["player" => $playerDisplayName]));
                }
                return true;

            case "ver":
                if(count($args) < 1){
                    $sender->sendMessage($this->getMensaje("uso-ver"));
                    return true;
                }
                $estado = strtolower($args[0]);
                if($estado === "on"){
                    $this->activarVisualizacion($sender);
                } elseif($estado === "off"){
                    $this->desactivarVisualizacion($playerName);
                    $sender->sendMessage($this->getMensaje("visualizacion-desactivada"));
                } else{
                    $sender->sendMessage($this->getMensaje("uso-ver"));
                }
                return true;

            case "informacion":
                $proteccion = $this->getProteccionEnPosicion($sender->x, $sender->y, $sender->z, $sender->getLevel());
                if($proteccion === null){
                    $sender->sendMessage($this->getMensaje("no-en-proteccion"));
                    return true;
                }
                
                $datosOwner = $this->cargarDatosUsuario($proteccion["owner"]);
                $helpers = empty($proteccion["helpers"]) ? "Ninguno" : implode(", ", array_map(function($helper){
                    return $this->getServer()->getPlayerExact($helper) ? $this->getServer()->getPlayerExact($helper)->getName() : $helper;
                }, $proteccion["helpers"]));
                $homesCount = count($datosOwner["homes"] ?? []);
                
                $sender->sendMessage($this->getMensaje("info-proteccion", [
                    "owner" => $this->getServer()->getPlayerExact($proteccion["owner"]) ? $this->getServer()->getPlayerExact($proteccion["owner"])->getName() : $proteccion["owner"],
                    "id" => $proteccion["id"],
                    "stone" => $proteccion["stone_name"],
                    "range" => $proteccion["range"],
                    "helpers" => $helpers,
                    "homes" => $homesCount
                ]));
                return true;

            default:
                $sender->sendMessage($this->getMensaje("comando-invalido"));
                return true;
        }
    }

    private function activarVisualizacion(Player $player){
        $playerName = strtolower($player->getName());
        
        if(isset($this->visualizacionTasks[$playerName])){
            $this->getServer()->getScheduler()->cancelTask($this->visualizacionTasks[$playerName]->getTaskId());
            unset($this->visualizacionTasks[$playerName]);
        }
        
        $this->visualizaciones[$playerName] = true;
        $player->sendMessage($this->getMensaje("visualizacion-activada"));
        
        $proteccion = $this->getProteccionEnPosicion($player->x, $player->y, $player->z, $player->getLevel());
        if($proteccion !== null){
            $this->mostrarParticulas($player, $proteccion);
        }
        
        $task = new VisualizacionDelayTask($this, $playerName);
        $taskId = $this->getServer()->getScheduler()->scheduleDelayedTask($task, 120 * 20)->getTaskId();
        $this->visualizacionTasks[$playerName] = $task;
    }

    private function desactivarVisualizacion($playerName){
        unset($this->visualizaciones[$playerName]);
        
        if(isset($this->visualizacionTasks[$playerName])){
            $this->getServer()->getScheduler()->cancelTask($this->visualizacionTasks[$playerName]->getTaskId());
            unset($this->visualizacionTasks[$playerName]);
        }
    }

    private function cargarProtecciones(){
    $path = $this->getDataFolder() . "protecciones.yml";
    if(file_exists($path)){
        $todasProtecciones = yaml_parse_file($path);
        if(!is_array($todasProtecciones)){
            $todasProtecciones = [];
        }
        
        $this->protecciones = [];
        foreach($todasProtecciones as $proteccion){
            if($this->isMundoPermitido($proteccion["world"])){
                $this->protecciones[] = $proteccion;
            }
        }
    }
    
    $maxId = 0;
    foreach($this->protecciones as $proteccion){
        if($proteccion["id"] > $maxId){
            $maxId = $proteccion["id"];
        }
    }
    $this->nextId = $maxId + 1;
}

    private function guardarProtecciones(){
        yaml_emit_file($this->getDataFolder() . "protecciones.yml", $this->protecciones);
    }

    private function cargarHomes(){
        $path = $this->getDataFolder() . "homes.yml";
        if(file_exists($path)){
            $this->homes = yaml_parse_file($path);
            if(!is_array($this->homes)){
                $this->homes = [];
            }
        }
    }

    private function guardarHomes(){
        yaml_emit_file($this->getDataFolder() . "homes.yml", $this->homes);
    }

    private function getProteccionEnPosicion($x, $y, $z, $level){
        foreach($this->protecciones as $proteccion){
            $minX = $proteccion["x"] - $proteccion["range"];
            $maxX = $proteccion["x"] + $proteccion["range"];
            $minZ = $proteccion["z"] - $proteccion["range"];
            $maxZ = $proteccion["z"] + $proteccion["range"];
            
            if($x >= $minX && $x <= $maxX &&
               $z >= $minZ && $z <= $maxZ &&
               $level->getName() === $proteccion["world"]){
                return $proteccion;
            }
        }
        return null;
    }

    private function puedeEditar($player, $proteccion){
        if($proteccion === null) return true;
        $playerName = strtolower($player->getName());
        return $playerName === $proteccion["owner"] || in_array($playerName, $proteccion["helpers"]);
    }

    private function estaCercaDeOtraProteccionOtroJugador($x, $z, $levelName, $rangoNuevo, $miNombre){
        foreach($this->protecciones as $proteccion){
            if($proteccion["world"] !== $levelName) continue;
            
            if($proteccion["owner"] === $miNombre) continue;
            
            $distancia = sqrt(pow($x - $proteccion["x"], 2) + pow($z - $proteccion["z"], 2));
            $rangoMinimo = $proteccion["range"] + $rangoNuevo + $this->config->get("min-distance", 10);
            
            if($distancia < $rangoMinimo){
                return true;
            }
        }
        return false;
    }

    private function isMundoPermitido($levelName){
    $mundosPermitidos = $this->config->get("mundos-permitidos", ["world"]);
    return in_array($levelName, $mundosPermitidos);
    }
    
    private function getNextAvailableId(){
    $idsExistentes = [];
    foreach($this->protecciones as $proteccion){
        if($this->isMundoPermitido($proteccion["world"])){
            $idsExistentes[] = $proteccion["id"];
        }
    }
    
    $nuevoId = 1;
    while(in_array($nuevoId, $idsExistentes)){
        $nuevoId++;
    }
    
    return $nuevoId;
}

public function onBlockBreak(BlockBreakEvent $event){
    $player = $event->getPlayer();
    if(!$this->isMundoPermitido($player->getLevel()->getName())){
        return;
    }
    
    $block = $event->getBlock();
    $proteccion = $this->getProteccionEnPosicion($block->x, $block->y, $block->z, $block->getLevel());
    
    if($proteccion !== null && !$this->puedeEditar($player, $proteccion)){
        $event->setCancelled();
        $player->sendMessage($this->getMensaje("zona-protegida"));
        return;
    }
    
    $piedrasData = $this->piedras->getAll();
    $blockId = $block->getID();
    
    if(isset($piedrasData[$blockId])){
        $proteccion = $this->getProteccionEnPosicion($block->x, $block->y, $block->z, $block->getLevel());
        
        if($proteccion !== null && $proteccion["owner"] === strtolower($player->getName())){
            $piedra = $piedrasData[$blockId];
            $itemProteccion = Item::get($blockId, 0, 1);
            $itemProteccion->setCustomName($piedra["name2"]);
            
            $inventory = $player->getInventory();
            $encontrado = false;
            
            foreach($inventory->getContents() as $slot => $item){
                if($item->getId() === $blockId && $item->getCustomName() === $piedra["name2"]){
                    $nuevaCantidad = $item->getCount() + 1;
                    $item->setCount($nuevaCantidad);
                    $inventory->setItem($slot, $item);
                    $encontrado = true;
                    break;
                }
            }
            
            if(!$encontrado){
                if($inventory->canAddItem($itemProteccion)){
                    $inventory->addItem($itemProteccion);
                } else{
                    $player->getLevel()->dropItem($player->getPosition(), $itemProteccion);
                }
            }
            
            foreach($this->protecciones as $key => $prot){
                if($prot["id"] === $proteccion["id"]){
                    unset($this->protecciones[$key]);
                    
                    $datos = $this->cargarDatosUsuario($player->getName());
                    if(isset($datos["protecciones"][$prot["id"]])){
                        unset($datos["protecciones"][$prot["id"]]);
                        $this->guardarDatosUsuario($player->getName(), $datos);
                    }
                    
                    $player->sendMessage($this->getMensaje("proteccion-eliminada", [
                        "name" => $prot["name"],
                        "id" => $prot["id"]
                    ]));
                    break;
                }
            }
            
            $event->setDrops([]);
        }
    }
}

public function onBlockPlace(BlockPlaceEvent $event){
    $player = $event->getPlayer();
    if(!$this->isMundoPermitido($player->getLevel()->getName())){
        return;
    }
    
    $block = $event->getBlock();
    
    $proteccion = $this->getProteccionEnPosicion($block->x, $block->y, $block->z, $block->getLevel());
    
    if($proteccion !== null && !$this->puedeEditar($player, $proteccion)){
        $event->setCancelled();
        $player->sendMessage($this->getMensaje("zona-protegida"));
        return;
    }
    
    $item = $event->getItem();
    $itemId = $item->getId();
    $itemName = $item->getCustomName();
    
    $piedrasData = $this->piedras->getAll();
    
    if(isset($piedrasData[$itemId]) && $itemName === $piedrasData[$itemId]["name2"]){
        $playerName = strtolower($player->getName());
        $datosUsuario = $this->cargarDatosUsuario($playerName);
        $proteccionesCount = count($datosUsuario["protecciones"] ?? []);
        
        if($proteccionesCount >= $this->config->get("max-protections")){
            $event->setCancelled();
            $player->sendMessage($this->getMensaje("maximo-protecciones", ["max" => $this->config->get("max-protections")]));
            return;
        }
        
        if($this->estaCercaDeOtraProteccionOtroJugador($block->x, $block->z, $block->getLevel()->getName(), $piedrasData[$itemId]["range"], $playerName)){
            $event->setCancelled();
            $player->sendMessage($this->getMensaje("muy-cerca"));
            return;
        }
        
        $piedra = $piedrasData[$itemId];
        $proteccionId = $this->getNextAvailableId();
        
        $nuevaProteccion = [
            "id" => $proteccionId,
            "owner" => $playerName,
            "name" => "Protección_" . $proteccionId,
            "stone_name" => $piedra["name1"],
            "range" => $piedra["range"],
            "x" => $block->x,
            "y" => $block->y,
            "z" => $block->z,
            "world" => $block->getLevel()->getName(),
            "helpers" => []
        ];
        
        $this->protecciones[] = $nuevaProteccion;
        $datosUsuario["protecciones"][$proteccionId] = $nuevaProteccion;
        $this->guardarDatosUsuario($playerName, $datosUsuario);
        
        $player->sendMessage($this->getMensaje("proteccion-creada-detalle", [
            "id" => $proteccionId,
            "range" => $piedra["range"]
        ]));
        
        $block->getLevel()->setBlock(new Vector3($block->x, $block->y, $block->z), Block::get($itemId, 1), true);
        
        $item->setCount($item->getCount() - 1);
        $player->getInventory()->setItemInHand($item->getCount() > 0 ? $item : Item::get(Item::AIR));
    }
}

public function onPlayerInteract(PlayerInteractEvent $event){
    $player = $event->getPlayer();
    if(!$this->isMundoPermitido($player->getLevel()->getName())){
        return;
    }
    
    $block = $event->getBlock();
    $proteccion = $this->getProteccionEnPosicion($block->x, $block->y, $block->z, $block->getLevel());
    
    if($proteccion !== null && !$this->puedeEditar($player, $proteccion)){
        $event->setCancelled();
        $player->sendMessage($this->getMensaje("zona-protegida"));
    }
}

public function onInventoryOpen(InventoryOpenEvent $event){
    $player = $event->getPlayer();
    if(!$this->isMundoPermitido($player->getLevel()->getName())){
        return;
    }
    
    $inventory = $event->getInventory();
    
    if($inventory instanceof ChestInventory){
        $tile = $inventory->getHolder();
        if($tile instanceof Chest){
            $proteccion = $this->getProteccionEnPosicion($tile->x, $tile->y, $tile->z, $tile->getLevel());
            if($proteccion !== null && !$this->puedeEditar($player, $proteccion)){
                $event->setCancelled();
                $player->sendMessage($this->getMensaje("zona-protegida"));
            }
        }
    }
}

public function onEntityDamage(EntityDamageEvent $event){
    if(!$this->config->get("pvp-zone")){
        if($event instanceof EntityDamageByEntityEvent){
            $entity = $event->getEntity();
            $damager = $event->getDamager();
            
            if($entity instanceof Player && $damager instanceof Player){
                $levelNameEntity = $entity->getLevel()->getName();
                $levelNameDamager = $damager->getLevel()->getName();
                
                if(!$this->isMundoPermitido($levelNameEntity) || !$this->isMundoPermitido($levelNameDamager)){
                    return;
                }
                
                $proteccionEntity = $this->getProteccionEnPosicion($entity->x, $entity->y, $entity->z, $entity->getLevel());
                $proteccionDamager = $this->getProteccionEnPosicion($damager->x, $damager->y, $damager->z, $damager->getLevel());
                
                if($proteccionEntity !== null || $proteccionDamager !== null){
                    $event->setCancelled();
                    $damager->sendMessage($this->getMensaje("zona-protegida"));
                }
            }
        }
    }
}

public function onPlayerMove(PlayerMoveEvent $event){
    $player = $event->getPlayer();
    if(!$this->isMundoPermitido($player->getLevel()->getName())){
        return;
    }
    
    $playerName = strtolower($player->getName());
    $to = $event->getTo();
    $from = $event->getFrom();
    
    $proteccionTo = $this->getProteccionEnPosicion($to->x, $to->y, $to->z, $to->getLevel());
    $proteccionFrom = $this->getProteccionEnPosicion($from->x, $from->y, $from->z, $from->getLevel());
    
    if($proteccionTo !== $proteccionFrom){
        if($proteccionFrom !== null){
            $ownerName = $this->getServer()->getPlayerExact($proteccionFrom["owner"]) ? $this->getServer()->getPlayerExact($proteccionFrom["owner"])->getName() : $proteccionFrom["owner"];
            if($proteccionFrom["owner"] === $playerName){
                $player->sendMessage($this->getMensaje("saliendo-tu-proteccion"));
            } else{
                $player->sendMessage($this->getMensaje("saliendo-proteccion", ["player" => $ownerName]));
            }
        }
        
        if($proteccionTo !== null){
            $ownerName = $this->getServer()->getPlayerExact($proteccionTo["owner"]) ? $this->getServer()->getPlayerExact($proteccionTo["owner"])->getName() : $proteccionTo["owner"];
            if($proteccionTo["owner"] === $playerName){
                $player->sendMessage($this->getMensaje("entrando-tu-proteccion"));
            } else{
                $player->sendMessage($this->getMensaje("entrando-proteccion", ["player" => $ownerName]));
            }
            
            if(isset($this->visualizaciones[$playerName])){
                $this->mostrarParticulas($player, $proteccionTo);
            }
        }
    }
}

    private function mostrarParticulas($player, $proteccion){
        $level = $player->getLevel();
        $center = new Vector3($proteccion["x"], $proteccion["y"] + 1, $proteccion["z"]);
        $range = $proteccion["range"];
        
        for($i = -$range; $i <= $range; $i++){
            for($j = -$range; $j <= $range; $j++){
                if(abs($i) === $range || abs($j) === $range){
                    $pos = new Vector3($center->x + $i, $center->y, $center->z + $j);
                    $level->addParticle(new FlameParticle($pos));
                }
            }
        }
    }

    public function onPlayerJoin(PlayerJoinEvent $event){
        $player = $event->getPlayer();
        $playerName = strtolower($player->getName());
        
        if(!file_exists($this->getArchivoUsuario($playerName))){
            $this->guardarDatosUsuario($playerName, ["protecciones" => [], "homes" => []]);
        }
    }

    public function onPlayerQuit(PlayerQuitEvent $event){
        $playerName = strtolower($event->getPlayer()->getName());
        $this->desactivarVisualizacion($playerName);
    }

    public function getVisualizaciones(){
        return $this->visualizaciones;
    }
    
    public function getProteccionEnPosicionPublic($x, $y, $z, $level){
        return $this->getProteccionEnPosicion($x, $y, $z, $level);
    }
    
    public function mostrarParticulasPublic($player, $proteccion){
        $this->mostrarParticulas($player, $proteccion);
    }
    
    public function desactivarVisualizacionPublic($playerName){
        $this->desactivarVisualizacion($playerName);
    }
    
    public function getServerPublic(){
        return $this->getServer();
    }
    
    public function getMensajePublic($clave, $variables = []){
        return $this->getMensaje($clave, $variables);
    }
}