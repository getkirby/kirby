<?php

namespace Kirby\Template;

use Kirby\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	protected function tearDown(): void
	{
		while (Snippet::$current !== null) {
			Snippet::$current->close();
		}
	}
}
