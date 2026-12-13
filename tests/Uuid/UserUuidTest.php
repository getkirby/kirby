<?php

namespace Kirby\Uuid;

use Generator;
use Kirby\Cms\User;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UserUuid::class)]
class UserUuidTest extends TestCase
{
	public function testIndex(): void
	{
		$index = UserUuid::index();
		$this->assertInstanceOf(Generator::class, $index);
		$this->assertInstanceOf(User::class, $index->current());
		$this->assertSame(1, iterator_count($index));
	}

	public function testModel(): void
	{
		$user = $this->app->user('my-user');
		$this->assertSame($user, Uuid::from('user://my-user')->model());
	}

	public function testPopulate(): void
	{
		$uuid = $this->app->user('my-user')->uuid();
		$this->assertTrue($uuid->populate());
	}
}
