<?php

namespace Kirby\Guards;

use Kirby\Cms\ModelTestCase;
use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UserGuards::class)]
class UserGuardsTest extends ModelTestCase
{
	public const TMP = KIRBY_TMP_DIR . '/Guards.UserGuards';

	public function testChangeRoleForOtherUser(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				['name' => 'admin'],
				[
					// may change roles, but has no roles to assign
					'name'        => 'editor',
					'permissions' => [
						'users' => ['changeRole' => true, 'create' => false]
					]
				],
				['name' => 'guest'],
				['name' => 'manager']
			],
			'users' => [
				['email' => 'admin@getkirby.com', 'role' => 'admin'],
				['email' => 'editor@getkirby.com', 'role' => 'editor'],
				['email' => 'guest@getkirby.com', 'role' => 'guest']
			]
		]);

		$admin  = $this->app->user('admin@getkirby.com');
		$editor = $this->app->user('editor@getkirby.com');
		$guest  = $this->app->user('guest@getkirby.com');

		// the editor who is logged in may not assign the role,
		// but the admin of the guards may
		$this->app->impersonate('editor@getkirby.com');

		$guards = $guest->guards()->withUser($admin);

		$this->assertNull($guards->ensureExecutable('changeRole', 'manager'));

		// the admin who is logged in may assign the role,
		// but the editor of the guards may not
		$this->app->impersonate('admin@getkirby.com');

		$guards = $guest->guards()->withUser($editor);

		// the editor is only stopped by the role, not by the permission
		$this->assertTrue($guards->isAvailable('changeRole'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.user.role.invalid');

		$guards->ensureExecutable('changeRole', 'manager');
	}
}
