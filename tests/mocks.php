<?php

namespace Kirby\Tests;

use Exception;

/**
 * Guard to ensure that the mocks are only used
 * within the test environment
 */
function ensureTesting(string $function): void
{
	if (defined('KIRBY_TESTING') !== true || KIRBY_TESTING !== true) {
		throw new Exception(
			'Mock ' . $function . '() function was loaded outside of the test environment. This should never happen.'
		);
	}
}

/**
 * Mock for the PHP error_log() function to ensure reliable testing
 */
function error_log(string $message): bool
{
	ensureTesting('error_log');
	ErrorLog::$log .= $message;

	return true;
}

class ErrorLog
{
	public static string $log = '';
}

/**
 * Mock for the PHP ini_get() function to ensure reliable testing
 */
function ini_get(string $option): string|false
{
	ensureTesting('ini_get');
	return IniStore::$data[$option] ?? \ini_get($option) ?? false;
}

class IniStore
{
	public static array $data = [];
}

/**
 * Mock for the PHP time() function to ensure reliable testing
 *
 * @return int A fake timestamp
 */
function time(): int
{
	ensureTesting('time');
	return MockTime::$time;
}

class MockTime
{
	public static int $time = 1337000000;

	public static function reset(): void
	{
		static::$time = 1337000000;
	}
}
