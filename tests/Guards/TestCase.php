<?php

namespace Kirby\Guards;

use Kirby\Cms\ModelTestCase;
use Kirby\Cms\User;

abstract class TestCase extends ModelTestCase
{
	protected function createUser(): User
	{
		return new User(['id' => 'test']);
	}
}
