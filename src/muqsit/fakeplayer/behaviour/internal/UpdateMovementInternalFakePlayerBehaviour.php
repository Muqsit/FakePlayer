<?php

declare(strict_types=1);

namespace muqsit\fakeplayer\behaviour\internal;

use muqsit\fakeplayer\behaviour\FakePlayerBehaviour;
use muqsit\fakeplayer\FakePlayer;
use muqsit\fakeplayer\Loader;
use pocketmine\entity\Entity;

final class UpdateMovementInternalFakePlayerBehaviour implements FakePlayerBehaviour{
	use InternalFakePlayerBehaviourTrait;

	public static function init(Loader $plugin) : void{
	}

	public function __construct(
		private FakePlayerMovementData $data
	){}

	public function onAddToPlayer(FakePlayer $player) : void{
	}

	public function onRemoveFromPlayer(FakePlayer $player) : void{
	}

	public function tick(FakePlayer $player) : void{
		$player_instance = $player->player;
		$this->data->motion = $player_instance->getMotion();
		if($player_instance->hasMovementUpdate()){
			$this->data->motion = $this->data->motion->withComponents(
				abs($this->data->motion->x) <= Entity::MOTION_THRESHOLD ? 0 : null,
				abs($this->data->motion->y) <= Entity::MOTION_THRESHOLD ? 0 : null,
				abs($this->data->motion->z) <= Entity::MOTION_THRESHOLD ? 0 : null
			);

			if($this->data->motion->x != 0 || $this->data->motion->y != 0 || $this->data->motion->z != 0){
				$player_instance->handleMovement($player_instance->getPosition()->addVector($this->data->motion));
			}

			$this->data->motion = $player_instance->getMotion();
		}
	}

	public function onRespawn(FakePlayer $player) : void{
	}
}