<?php

namespace Kirby\Cms;

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(User::class)]
class UserMethodsTest extends ModelTestCase
{
	public function testUserMethods(): void
	{
		User::$methods = [
			'test' => fn (): string => 'homer'
		];

		$user = new User([
			'email' => 'test@getkirby.com',
			'name'  => 'Test User'
		]);

		$this->assertSame('homer', $user->test());

		User::$methods = [];
	}
}
