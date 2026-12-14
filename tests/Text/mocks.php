<?php

namespace Kirby\Text;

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
