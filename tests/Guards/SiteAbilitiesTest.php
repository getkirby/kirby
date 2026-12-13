<?php

namespace Kirby\Guards;

use Kirby\Exception\AbilityException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(SiteAbilities::class)]
class SiteAbilitiesTest extends TestCase
{
	public function testError(): void
	{
		$abilities = new SiteAbilities(
			model: $this->app->site(),
			user: $this->createUser()
		);

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.site.test');

		$method = new ReflectionMethod($abilities, 'error');
		$method->invoke($abilities, 'test');
	}
}
