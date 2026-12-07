<?php

declare(strict_types=1);

namespace muqsit\fakeplayer\behaviour\internal;

use Closure;
use muqsit\fakeplayer\behaviour\FakePlayerBehaviour;
use muqsit\fakeplayer\FakePlayer;
use muqsit\fakeplayer\Loader;
use pocketmine\entity\Entity;
use pocketmine\entity\Human;
use pocketmine\math\Vector3;

final class UpdateMovementInternalFakePlayerBehaviour implements FakePlayerBehaviour{
	use InternalFakePlayerBehaviourTrait;

	public static function init(Loader $plugin) : void{
	}

	/** @var (Closure(Vector3) : void)|null */
	private ?Closure $move = null;

	public function __construct(
		private FakePlayerMovementData $data
	){}

	public function onAddToPlayer(FakePlayer $player) : void{
		$this->move = Closure::bind(function(Vector3 $motion) : void{
			$old_location = $this->getLocation();
			Human::move($motion->x, $motion->y, $motion->z);
			$new_location = $this->getLocation();
			$this->location = $old_location;
			$this->handleMovement($new_location);
		}, $player->player, Human::class);
	}

	public function onRemoveFromPlayer(FakePlayer $player) : void{
		$this->move = null;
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
				($this->move)($this->data->motion);
			}

			$this->data->motion = $player_instance->getMotion();
		}
	}

	public function onRespawn(FakePlayer $player) : void{
	}
}