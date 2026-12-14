<?php

namespace Kirby\Cache;

function time(): int
{
	\Kirby\Tests\ensureTesting('time');
	return 1337;
}
