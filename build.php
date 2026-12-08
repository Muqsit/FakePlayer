<?php

declare(strict_types=1);

$root = __DIR__;
$phar = new Phar("$root/FakePlayer.phar");
$phar->buildFromDirectory($root, '~^' . preg_quote($root, '~') . '/(?:plugin\.yml$|src/|resources/)~');
$phar->setStub('<?php __HALT_COMPILER();');
