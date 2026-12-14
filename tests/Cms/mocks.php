<?php

namespace Kirby\Cms;

function error_log(string $message): bool
{
	return \Kirby\Tests\error_log($message);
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
