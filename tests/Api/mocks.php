<?php

namespace Kirby\Api;

class IniStore
{
	public static array $data = [];
}

/**
 * Mock for the PHP ini_get() function to ensure reliable testing
 */
function ini_get(string $option): string|false
{
	\Kirby\Tests\ensureTesting('ini_get');
	return IniStore::$data[$option] ?? \ini_get($option) ?? false;
}
