<?php

declare(strict_types=1);

namespace muqsit\fakeplayer\network;

use Closure;
use muqsit\fakeplayer\network\listener\FakePlayerPacketListener;
use muqsit\fakeplayer\network\listener\FakePlayerSpecificPacketListener;
use pmmp\encoding\ByteBufferReader;
use pocketmine\form\Form;
use pocketmine\network\mcpe\compression\Compressor;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\EntityEventBroadcaster;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\PacketBroadcaster;
use pocketmine\network\mcpe\PacketSender;
use pocketmine\network\mcpe\protocol\PacketPool;
use pocketmine\network\NetworkSessionManager;
use pocketmine\player\Player;
use pocketmine\player\PlayerInfo;
use pocketmine\promise\PromiseResolver;
use pocketmine\Server;

class FakePlayerNetworkSession extends NetworkSession{

	/** @var array<int, FakePlayerPacketListener> */
	private array $packet_listeners = [];

	/** @var PromiseResolver<Player>|null */
	private ?PromiseResolver $player_add_resolver;

	private ?FakePlayerSpecificPacketListener $specific_packet_listener = null;
	readonly private PacketPool $fake_packet_pool;
	private ?int $last_form_id = null;

	/**
	 * @param Server $server
	 * @param NetworkSessionManager $manager
	 * @param PacketPool $packetPool
	 * @param PacketSender $sender
	 * @param PacketBroadcaster $broadcaster
	 * @param EntityEventBroadcaster $entityEventBroadcaster
	 * @param Compressor $compressor
	 * @param TypeConverter $typeConverter
	 * @param string $ip
	 * @param int $port
	 * @param PromiseResolver<Player> $player_add_resolver
	 */
	public function __construct(
		Server $server,
		NetworkSessionManager $manager,
		PacketPool $packetPool,
		PacketSender $sender,
		PacketBroadcaster $broadcaster,
		EntityEventBroadcaster $entityEventBroadcaster,
		Compressor $compressor,
		TypeConverter $typeConverter,
		string $ip,
		int $port,
		PromiseResolver $player_add_resolver
	){
		parent::__construct($server, $manager, $packetPool, $sender, $broadcaster, $entityEventBroadcaster, $compressor, $typeConverter, $ip, $port);
		$this->fake_packet_pool = $packetPool;
		$this->player_add_resolver = $player_add_resolver;

		// do not store the resolver eternally
		$this->player_add_resolver->getPromise()->onCompletion(function(Player $_) : void{
			$this->player_add_resolver = null;
		}, function() : void{ $this->player_add_resolver = null; });
	}

	public function registerPacketListener(FakePlayerPacketListener $listener) : void{
		$this->packet_listeners[spl_object_id($listener)] = $listener;
	}

	public function unregisterPacketListener(FakePlayerPacketListener $listener) : void{
		unset($this->packet_listeners[spl_object_id($listener)]);
	}

	public function registerSpecificPacketListener(string $packet, FakePlayerPacketListener $listener) : void{
		if($this->specific_packet_listener === null){
			$this->specific_packet_listener = new FakePlayerSpecificPacketListener();
			$this->registerPacketListener($this->specific_packet_listener);
		}
		$this->specific_packet_listener->register($packet, $listener);
	}

	public function unregisterSpecificPacketListener(string $packet, FakePlayerPacketListener $listener) : void{
		if($this->specific_packet_listener !== null){
			$this->specific_packet_listener->unregister($packet, $listener);
			if($this->specific_packet_listener->isEmpty()){
				$this->unregisterPacketListener($this->specific_packet_listener);
				$this->specific_packet_listener = null;
			}
		}
	}

	public function addToSendBuffer(string $buffer) : void{
		parent::addToSendBuffer($buffer);
		if($this->packet_listeners === []){
			return;
		}
		$packet = $this->fake_packet_pool->getPacket($buffer);
		$packet->decode(new ByteBufferReader($buffer));
		foreach($this->packet_listeners as $listener){
			$listener->onPacketSend($packet, $this);
		}
	}

	public function startUsingChunk(int $chunkX, int $chunkZ, Closure $onCompletion) : void{
		$onCompletion(); // FakePacketSender discards the chunk payload.
	}

	public function onFormSent(int $id, Form $form) : bool{
		if(!parent::onFormSent($id, $form)){
			return false;
		}
		$this->last_form_id = $id;
		return true;
	}

	public function getLastFormId() : ?int{
		return $this->last_form_id;
	}

	public function startFakeLogin(PlayerInfo $info) : void{
		static $start = Closure::bind(static function(NetworkSession $session, PlayerInfo $info) : void{
			$session->info = $info;
			$session->manager->markLoginReceived($session);
			$session->onServerLoginSuccess();
		}, null, NetworkSession::class);
		$start($this, $info);
	}

	protected function createPlayer() : void{
		static $create = Closure::bind(static function(NetworkSession $session, PromiseResolver $resolver) : void{
			$session->server->createPlayer($session, $session->info, $session->authenticated, $session->cachedOfflinePlayerData)->onCompletion(
				static function(Player $player) use($session, $resolver) : void{
					$session->onPlayerCreated($player);
					if($session->getInvManager() === null){
						$resolver->reject();
					}else{
						$resolver->resolve($player);
					}
				},
				static function() use($session, $resolver) : void{
					$session->disconnect("Player creation failed");
					$resolver->reject();
				}
			);
		}, null, NetworkSession::class);
		$create($this, $this->player_add_resolver);
	}
}