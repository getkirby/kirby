<?php

namespace Kirby\Http;

class HeadersSent
{
	public static bool $value = false;
}

class IniStore
{
	public static array $data = [];
}

/**
 * Mock for the PHP headers_sent() function (otherwise not available on CLI)
 */
function headers_sent(string|null &$file = null, int|null &$line = null): bool
{
	\Kirby\Tests\ensureTesting('headers_sent');

	if (HeadersSent::$value === true) {
		$file = 'file.php';
		$line = 123;
		return true;
	}

	return false;
}

/**
 * Mock for the PHP ini_get() function to ensure reliable testing
 */
function ini_get(string $option): string|false
{
	\Kirby\Tests\ensureTesting('ini_get');
	return IniStore::$data[$option] ?? \ini_get($option) ?? false;
}

/**
 * Mock for the PHP ini_set() function to ensure reliable testing
 */
function ini_set(string $option, string $value): void
{
	\Kirby\Tests\ensureTesting('ini_set');
	IniStore::$data[$option] = $value;
}

/**
 * Mock for the PHP ini_restore() function to ensure reliable testing
 */
function ini_restore(string $option): void
{
	\Kirby\Tests\ensureTesting('ini_restore');
	unset(IniStore::$data[$option]);
}
