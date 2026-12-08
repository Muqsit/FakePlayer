<?php

declare(strict_types=1);

namespace muqsit\fakeplayer\test;

use Generator;
use Golem\TestCase;
use InvalidArgumentException;
use muqsit\fakeplayer\info\FakePlayerInfo;
use muqsit\fakeplayer\info\FakePlayerInfoBuilder;
use muqsit\fakeplayer\listener\ClosureFakePlayerListener;
use muqsit\fakeplayer\Loader;
use muqsit\fakeplayer\network\listener\ClosureFakePlayerPacketListener;
use pocketmine\block\inventory\ChestInventory;
use pocketmine\console\ConsoleCommandSender;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\form\Form;
use pocketmine\network\mcpe\handler\InGamePacketHandler;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\ContainerOpenPacket;
use pocketmine\player\Player;
use function assert;

final class FakePlayerTest extends TestCase{

	private Loader $fake_player;
	private FakePlayerInfo $info;

	protected function setUp() : void{
		$this->fake_player = $this->plugin();
		$this->info = FakePlayerInfoBuilder::create()->build();
	}

	protected function tearDown() : void{
		$this->server()->getPlayerByUUID($this->info->uuid)?->disconnect("Test cleanup");
	}

	public function testCancelledLoginRejectsAddPlayer() : Generator{
		$cancelled = false;
		$listener = $this->server()->getPluginManager()->registerEvent(PlayerLoginEvent::class, function(PlayerLoginEvent $event) use(&$cancelled) : void{
			if($event->getPlayer()->getUniqueId()->equals($this->info->uuid)){
				$event->cancel();
				$cancelled = true;
			}
		}, EventPriority::NORMAL, $this->fake_player);

		try{
			$this->assertFalse(yield from $this->login());
			$this->assertTrue($cancelled);
			$this->assertNull($this->server()->getPlayerByUUID($this->info->uuid));
		}finally{
			HandlerListManager::global()->unregisterAll($listener);
		}
	}

	public function testKickOnPlayerAddRejectsAddPlayer() : Generator{
		$kicked = null;
		$listener = new ClosureFakePlayerListener(function(Player $player) use(&$kicked) : void{
			if($player->getUniqueId()->equals($this->info->uuid)){
				$kicked = $player;
				$player->kick("Integration test");
			}
		}, static function(Player $player) : void{});

		$this->fake_player->registerListener($listener);
		try{
			$this->assertFalse(yield from $this->login());
			$this->assertInstanceOf(Player::class, $kicked);
			$this->assertDisconnected($kicked);
		}finally{
			$this->fake_player->unregisterListener($listener);
		}
	}

	public function testRemoveAndRejoin() : Generator{
		$old_player = yield from $this->addPlayer();
		$this->fake_player->removePlayer($old_player);
		$this->assertDisconnected($old_player);

		$player = yield from $this->addPlayer();
		$this->assertThrows(InvalidArgumentException::class, fn() => $this->fake_player->removePlayer($old_player));
		$this->assertSame($player, $this->fake_player->getFakePlayer($player)?->player);
		$this->assertSame($player, $this->server()->getPlayerByUUID($this->info->uuid));
		$this->assertTrue($player->isConnected());

		$player->getNetworkSession()->onClientDisconnect("Integration test");
		$this->assertDisconnected($player);
	}

	public function testChestReopensAfterCloseAcknowledgement() : Generator{
		$player = yield from $this->spawnPlayer();
		$session = $this->fake_player->getFakePlayer($player)->session;

		$inventory = new ChestInventory($player->getPosition());
		$this->assertTrue($player->setCurrentWindow($inventory));
		$player->removeCurrentWindow();

		$opened = null;
		$session->registerSpecificPacketListener(ContainerOpenPacket::class, new ClosureFakePlayerPacketListener(static function(ClientboundPacket $packet, NetworkSession $session) use(&$opened) : void{
			assert($packet instanceof ContainerOpenPacket);
			$opened = $packet;
		}));
		$this->assertTrue($player->setCurrentWindow($inventory));
		$this->assertNull($opened);

		$packet = yield $this->waitUntil(static function() use(&$opened) : ?ContainerOpenPacket{ return $opened; }, description: "chest reopen packet");
		$this->assertSame($packet->windowId, $session->getInvManager()->getWindowId($inventory));
	}

	public function testDisconnectWithPendingChestClose() : Generator{
		$player = yield from $this->spawnPlayer();
		$world = $player->getWorld();
		$entity_id = $player->getId();
		$session = $player->getNetworkSession();
		$sessions = $this->server()->getNetwork()->getSessionManager();
		$this->assertTrue(isset($sessions->getSessions()[spl_object_id($session)]));

		$this->assertTrue($player->setCurrentWindow(new ChestInventory($player->getPosition())));
		$player->removeCurrentWindow();
		$session->onClientDisconnect("Integration test");
		$this->assertDisconnected($player);

		$session_id = spl_object_id($session);
		yield $this->waitUntil(static fn() => !isset($sessions->getSessions()[$session_id]) && $world->getEntity($entity_id) === null, description: "disconnected player and session removal");
		$this->assertTrue($player->isClosed());
	}

	public function testRespawnsAutomatically() : Generator{
		$player = yield from $this->spawnPlayer();
		$session = $player->getNetworkSession();

		$player->kill();
		$this->assertFalse($player->isAlive());
		yield $this->waitUntil(static fn() => $player->isAlive() && $session->getHandler() instanceof InGamePacketHandler, description: "fake player respawn");
		$this->assertSame($player, $this->server()->getPlayerByUUID($this->info->uuid));
	}

	public function testOpensChestAfterWorldChange() : Generator{
		$player = yield from $this->spawnPlayer();
		$world = $this->freshWorld();
		$this->assertTrue($player->teleport($world->getSpawnLocation()));
		$this->assertSame($world, $player->getWorld());

		$inventory = new ChestInventory($player->getPosition());
		$this->assertTrue($player->setCurrentWindow($inventory));
		$this->assertTrue($player->getNetworkSession()->getInvManager()->getWindowId($inventory) !== null);
	}

	public function testConfiguredPlayersJoinTogether() : Generator{
		[$first, $second] = array_values($this->fake_player->readConfiguredPlayers());
		$server = $this->server();
		yield $this->waitUntil(static fn() => $server->getPlayerByUUID($first->uuid) !== null && $server->getPlayerByUUID($second->uuid) !== null, timeoutTicks: 200, description: "configured players");
		$first_player = $server->getPlayerByUUID($first->uuid);
		$second_player = $server->getPlayerByUUID($second->uuid);
		$this->assertTrue($this->fake_player->isFakePlayer($first_player));
		$this->assertTrue($this->fake_player->isFakePlayer($second_player));

		$this->fake_player->removePlayer($first_player);
		$this->assertDisconnected($first_player);
		$this->assertSame($second_player, $server->getPlayerByUUID($second->uuid));
	}

	public function testFormCommandSubmitsButton() : Generator{
		$player = yield from $this->spawnPlayer();
		$form = new class implements Form{
			public array $responses = [];

			public function jsonSerialize() : array{
				return ["type" => "form", "title" => "Test", "content" => "", "buttons" => [["text" => "First"], ["text" => "Second"]]];
			}

			public function handleResponse(Player $player, mixed $data) : void{
				$this->responses[] = $data;
			}
		};
		$player->sendForm($form);

		$server = $this->server();
		$this->assertTrue($server->dispatchCommand(new ConsoleCommandSender($server, $server->getLanguage()), "fp {$player->getName()} form button 1"));
		$this->assertSame([1], $form->responses);
	}

	private function spawnPlayer() : Generator{
		$player = yield from $this->addPlayer();
		$session = $player->getNetworkSession();
		yield $this->waitUntil(static fn() => $session->getHandler() instanceof InGamePacketHandler, timeoutTicks: 200, description: "fake player spawn");
		return $player;
	}

	private function addPlayer() : Generator{
		$player = yield from $this->login();
		$this->assertInstanceOf(Player::class, $player);
		$this->assertSame($player, $this->fake_player->getFakePlayer($player)?->player);
		return $player;
	}

	private function login() : Generator{
		$result = null;
		$this->fake_player->addPlayer($this->info)->onCompletion(
			static function(Player $player) use(&$result) : void{
				$player->setViewDistance(2);
				$result = $player;
			},
			static function() use(&$result) : void{ $result = false; }
		);
		yield $this->waitUntil(static function() use(&$result) : bool{ return $result !== null; }, description: "addPlayer result");
		return $result;
	}

	private function assertDisconnected(Player $player) : void{
		$this->assertFalse($player->isConnected());
		$this->assertNull($this->fake_player->getFakePlayer($player));
		$this->assertNull($this->server()->getPlayerByUUID($player->getUniqueId()));
	}
}
