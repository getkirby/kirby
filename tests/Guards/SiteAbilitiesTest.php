<?php

namespace Kirby\Guards;

use Kirby\Cms\ModelTestCase;
use Kirby\Cms\User;
use Kirby\Exception\AbilityException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(SiteAbilities::class)]
class SiteAbilitiesTest extends ModelTestCase
{
	public function testError(): void
	{
		$abilities = new SiteAbilities(
			model: $this->app->site(),
			user: $this->user()
		);

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.site.test');

		$method = new ReflectionMethod($abilities, 'error');
		$method->invoke($abilities, 'test');
	}

	protected function user(): User
	{
		return new User(['id' => 'test']);
	}
}
