# FakePlayer

![CI](https://github.com/Muqsit/FakePlayer/actions/workflows/ci.yml/badge.svg?branch=master)
![Coverage](https://img.shields.io/endpoint?url=https://gist.githubusercontent.com/Muqsit/73db18108f8f74cb639a5d00a4e2f35c/raw/fakeplayer.json)

Like [Specter](https://github.com/falkirks/Specter), FakePlayer spawns in players to let you debug server mechanics. These players are indistinguishable
from otherwise "real" players, which means you can interact with them just as you would with any other player.

## Installation
Grab a phar file from [releases](https://github.com/Muqsit/FakePlayer/releases). Drop it in your server's `plugins`
folder. Restart your server and you will see two "fake" players join your server.

## Usage
**Who the heck is BoxierChimera37?**<br>My alt xbox live account.

When you run this plugin, BoxierChimera37 will join the server. You may edit the `players.json` file to add as many
players as you wish. Does this fake your server player count? Yes, but that's not the point of this plugin.<br>

`players.json` structure:
```jsonc
{
	"uuid-v4-string": {
		"xuid": "required",
		"gamertag": "required",
		"extra_data": {}, // this field is OPTIONAL
		"behaviours": []  // this field is OPTIONAL
	}
}
```

Once a fake player joins, you may chat or run commands on their behalf using:<br>
`/fp <player> chat hello world!`<br>
`/fp <player> chat /help 4`

## API Documentation
### Adding a fake player

```php
Loader::addPlayer(FakePlayerInfo $info) : Promise<Player>;
```
Fake players may be spawned during runtime using `Loader::addPlayer()`. `FakePlayerInfo` consists of player identity and
miscellaneous data and can be built easily using `FakePlayerInfoBuilder`.
```php
/** @var Loader $plugin */
$plugin = Server::getInstance()->getPluginManager()->getPlugin("FakePlayer");
$plugin->addPlayer(FakePlayerInfoBuilder::create()
	->setUsername("BlahCoast30765")
	->setXuid("2535431208141398")
	->setUuid("815e76d4-6248-3c27-9dc5-e49230a5dec4")
	->setSkin(/* some skin */) // optional ;), defaults to a white skin
	// ...
->build());

// To obtain a Player instance after adding a player
$plugin->addPlayer(...)->onCompletion(
	function(Player $player) : void{
		echo "Added player ", $player->getName(), " successfully";
	},
	function() : void{
		// adding player failed
	}
);
```

### Test for fake player
```php
Loader::isFakePlayer(Player $player) : bool;
```

### Removing a fake player
```php
Loader::removePlayer(Player $player) : void;
```

### Listeners
#### Registering/Unregistering a fake player listener
```php
Loader::registerListener(FakePlayerListener $listener) : void;
Loader::unregisterListener(FakePlayerListener $listener) : void;
```
Example:
```php
Loader::registerListener(new ClosureFakePlayerListener(
	function(Player $player) : void{
		Server::getInstance()->broadcastMessage("Fake player joined: " . $player->getName());
	},
	function(Player $player) : void{
		Server::getInstance()->broadcastMessage("Fake player is kil: " . $player->getName());
	}
));
```

#### Listening to packets sent
Each fake player holds a `FakePlayerNetworkSession` that you may register packet listeners to.
```php
/** @var Player $fake_player */
/** @var FakePlayerNetworkSession $session */
$session = $fake_player->getNetworkSession();
```

There are two kinds of packet listeners:
1. A catch-all packet listener that is notified for every packet sent.
2. A specific packet listener

##### Registering a catch-all packet listener
```php
$session->registerPacketListener(new ClosureFakePlayerPacketListener(
	function(ClientboundPacket $packet, NetworkSession $session) : void{
		// do something
	}
));
```

##### Registering a specific packet listener
```php
$session->registerSpecificPacketListener(TextPacket::class, new ClosureFakePlayerPacketListener(
	function(ClientboundPacket $packet, NetworkSession $session) : void{
		/** @var TextPacket $packet */
		Server::getInstance()->broadcastMessage($session->getPlayer()->getName() . " was sent text: " . $packet->message);
	}
));
```

### Fake Player Behaviours
Behaviours are basically a way you can do anything you like on a fake player every tick.
By default, there's a `fakeplayer:pvp` behaviour which makes the fake player fight all living entities except
non-survival mode players. You can add multiple behaviours to a fake player. Make sure to register your custom
behaviours during `PluginBase::onEnable()`.<br>
To register a fake player behaviour:
```php
FakePlayerBehaviourManager::register("myplugin:cool_ai", MyCoolAIThatImplementsFakePlayerBehaviour::class);
```
To add a behaviour to a player, pass it during `Loader::addPlayer()` OR specify it in the `players.json` file.

### Frequently Asked Questions
Q. Does this plugin work with xbox-live enabled?<br>
A. Yes
