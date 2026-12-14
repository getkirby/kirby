<?php

namespace Kirby\Auth {
	function time(): int
	{
		return \Kirby\Tests\time();
	}

	/**
	 * Mock for the PHP usleep() function to skip over
	 * waiting times while testing
	 */
	function usleep(...$args): void
	{
		\Kirby\Tests\ensureTesting('usleep');
		// do nothing
	}
}
