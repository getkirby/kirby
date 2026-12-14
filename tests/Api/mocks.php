<?php

namespace Kirby\Api;

function ini_get(string $option): string|false
{
	return \Kirby\Tests\ini_get($option);
}
