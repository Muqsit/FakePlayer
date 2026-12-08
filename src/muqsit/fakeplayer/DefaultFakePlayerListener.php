<?php

declare(strict_types=1);

namespace muqsit\fakeplayer;

use muqsit\fakeplayer\listener\FakePlayerListener;
use muqsit\fakeplayer\network\FakePlayerNetworkSession;
use muqsit\fakeplayer\network\listener\ClosureFakePlayerPacketListener;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\ChangeDimensionPacket;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\ContainerClosePacket;
use pocketmine\network\mcpe\protocol\PlayerActionPacket;
use pocketmine\network\mcpe\protocol\PlayStatusPacket;
use pocketmine\network\mcpe\protocol\RespawnPacket;
use pocketmine\network\mcpe\protocol\SetLocalPlayerAsInitializedPacket;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\PlayerAction;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use WeakReference;
use function assert;

final class DefaultFakePlayerListener implements FakePlayerListener{

	public function __construct(
		private Loader $plugin
	){}

	public function onPlayerAdd(Player $player) : void{
		/** @var WeakReference<FakePlayerNetworkSession> $weak_session */
		$weak_session = WeakReference::create($player->getNetworkSession());
		$entity_runtime_id = $player->getId();
		$task = static function() use($weak_session, $entity_runtime_id) : void{
			$session = $weak_session->get();
			if($session?->isConnected() ?? false){
				$packet = SetLocalPlayerAsInitializedPacket::create($entity_runtime_id);
				$serializer = new ByteBufferWriter();
				$packet->encode($serializer);
				$session->handleDataPacket($packet, $serializer->getData());
			}
		};
		$weak_session->get()->registerSpecificPacketListener(PlayStatusPacket::class, new ClosureFakePlayerPacketListener(function(ClientboundPacket $packet, NetworkSession $session) use($task) : void{
			assert($packet instanceof PlayStatusPacket);
			if($packet->status === PlayStatusPacket::PLAYER_SPAWN){
				$this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask($task), 40);
			}
		}));

		$task = function() use($weak_session) : void{
			$session = $weak_session->get();
			if($session?->isConnected() ?? false){
				/** @var Player $player */
				$player = $session->getPlayer();
				$player->respawn();
				$fake_player = $this->plugin->getFakePlayer($player);
				foreach($fake_player->getBehaviours() as $behaviour){
					$behaviour->onRespawn($fake_player);
				}
			}
		};
		$weak_session->get()->registerSpecificPacketListener(RespawnPacket::class, new ClosureFakePlayerPacketListener(function(ClientboundPacket $packet, NetworkSession $session) use($task) : void{
			$this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask($task), 40);
		}));

		$task = static function() use($weak_session) : void{
			$session = $weak_session->get();
			if($session?->isConnected() ?? false){
				$player = $session->getPlayer();
				if($player !== null){
					$packet = PlayerActionPacket::create(
						$player->getId(),
						PlayerAction::DIMENSION_CHANGE_ACK,
						BlockPosition::fromVector3($player->getPosition()->floor()),
						BlockPosition::fromVector3($player->getPosition()->floor()),
						0
					);

					$serializer = new ByteBufferWriter();
					$packet->encode($serializer);
					$session->handleDataPacket($packet, $serializer->getData());
				}
			}
		};
		$weak_session->get()->registerSpecificPacketListener(ChangeDimensionPacket::class, new ClosureFakePlayerPacketListener(function(ClientboundPacket $packet, NetworkSession $session) use($task) : void{
			$this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask($task), 40);
		}));

		$weak_session->get()->registerSpecificPacketListener(ContainerClosePacket::class, new ClosureFakePlayerPacketListener(function(ClientboundPacket $packet, NetworkSession $session) use($weak_session) : void{
			assert($packet instanceof ContainerClosePacket);
			if(!$packet->server){
				return;
			}
			$packet = ContainerClosePacket::create($packet->windowId, $packet->windowType, false);
			$this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(static function() use($weak_session, $packet) : void{
				$session = $weak_session->get();
				if($session?->isConnected() ?? false){
					$session->getHandler()?->handleContainerClose($packet);
				}
			}), 1);
		}));
	}

	public function onPlayerRemove(Player $player) : void{
		// not necessary to unregister listeners because they'll automatically
		// be gc-d as nothing holds ref to player object?
	}
}