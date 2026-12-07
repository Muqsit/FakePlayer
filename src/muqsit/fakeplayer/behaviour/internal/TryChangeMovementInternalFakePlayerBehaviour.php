<?php

declare(strict_types=1);

namespace muqsit\fakeplayer\behaviour\internal;

use Closure;
use muqsit\fakeplayer\behaviour\FakePlayerBehaviour;
use muqsit\fakeplayer\FakePlayer;
use muqsit\fakeplayer\Loader;
use muqsit\fakeplayer\network\listener\ClosureFakePlayerPacketListener;
use muqsit\fakeplayer\network\listener\FakePlayerPacketListener;
use pocketmine\entity\Human;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\SetActorMotionPacket;
use pocketmine\player\Player;
use RuntimeException;

final class TryChangeMovementInternalFakePlayerBehaviour implements FakePlayerBehaviour{
	use InternalFakePlayerBehaviourTrait;

	public static function init(Loader $plugin) : void{
	}

	/** @var (Closure(Vector3) : void)|null */
	private ?Closure $apply_motion = null;

	private ?FakePlayerPacketListener $motion_packet_listener = null;

	public function __construct(
		private FakePlayerMovementData $data
	){}

	public function onAddToPlayer(FakePlayer $player) : void{
		if($this->motion_packet_listener !== null){
			throw new RuntimeException("Listener was already added");
		}

		$player_instance = $player->player;
		$player_instance->keepMovement = false;
		static $change_drag = Closure::bind(static function(Player $player) : void{
			$player->drag *= 8;
		}, null, Human::class);
		$change_drag($player_instance);
		$this->apply_motion = Closure::bind(function(Vector3 $motion) : void{
			$this->motion = $motion->asVector3();
			// Player implements this method as a no-op.
			Human::tryChangeMovement();
		}, $player_instance, Human::class);

		$player_id = $player_instance->getId();
		$this->motion_packet_listener = new ClosureFakePlayerPacketListener(function(ClientboundPacket $packet, NetworkSession $session) use($player_id) : void{
			/** @var SetActorMotionPacket $packet */
			if($packet->actorRuntimeId === $player_id){
				$this->data->motion = $packet->motion->asVector3();
			}
		});
		$player->session->registerSpecificPacketListener(SetActorMotionPacket::class, $this->motion_packet_listener);
	}

	public function onRemoveFromPlayer(FakePlayer $player) : void{
		$player->session->unregisterSpecificPacketListener(
			SetActorMotionPacket::class,
			$this->motion_packet_listener ?? throw new RuntimeException("Listener was already removed")
		);
		$this->motion_packet_listener = null;
		$this->apply_motion = null;
	}

	public function tick(FakePlayer $player) : void{
		($this->apply_motion)($this->data->motion);
	}

	public function onRespawn(FakePlayer $player) : void{
	}
}