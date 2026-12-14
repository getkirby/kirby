<?php

namespace Kirby\Http;

class HeadersSent
{
	public static bool $value = false;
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

function ini_get(string $option): string|false
{
	return \Kirby\Tests\ini_get($option);
}
