<?php

namespace Kirby\Cms;

/**
 * Mock for the PHP error_log() function to ensure reliable testing
 */
function error_log(string $message): bool
{
	\Kirby\Tests\ensureTesting('error_log');
	ErrorLog::$log .= $message;

	return true;
}

class ErrorLog
{
	public static string $log = '';
}

/**
 * Mock for the PHP password_hash() function to reduce the cost
 * while testing
 */
function password_hash(
	string $password,
	string|int|null $algo,
	array $options = []
): string|false {
	\Kirby\Tests\ensureTesting('password_hash');
	$options['cost'] ??= 4;
	return \password_hash($password, $algo, $options);
}

function time(): int
{
	return \Kirby\Tests\time();
}
