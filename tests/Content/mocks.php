<?php

namespace Kirby\Content;

function time(): int
{
	\Kirby\Tests\ensureTesting('time');
	return 1337;
}
