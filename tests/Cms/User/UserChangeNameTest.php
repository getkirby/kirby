<?php

namespace Kirby\Cms;

use Kirby\Data\Data;
use Kirby\Filesystem\F;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(User::class)]
class UserChangeNameTest extends ModelTestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Cms.UserChangeName';

	public function testChangeName(): void
	{
		$user = new User(['email' => 'editor@domain.com']);
		$user = $user->changeName('Edith Thor');

		$this->assertSame('Edith Thor', $user->name()->value());
	}

	public function testChangeNameHooks(): void
	{
		$calls = 0;
		$phpunit = $this;

		$this->app = $this->app->clone([
			'hooks' => [
				'user.changeName:before' => function (User $user, $name) use ($phpunit, &$calls) {
					$phpunit->assertNull($user->name()->value());
					$phpunit->assertSame('Edith Thor', $name);
					$calls++;
				},
				'user.changeName:after' => function (User $newUser, User $oldUser) use ($phpunit, &$calls) {
					$phpunit->assertSame('Edith Thor', $newUser->name()->value());
					$phpunit->assertNull($oldUser->name()->value());
					$calls++;
				}
			]
		]);

		$this->app->impersonate('kirby');

		$user = new User(['email' => 'editor@domain.com']);
		$user->changeName('Edith Thor');

		$this->assertSame(2, $calls);
	}

	public function testChangeNameOfOutdatedUser(): void
	{
		$id = User::create([
			'email'    => 'editor@domain.com',
			'password' => 'topsecret2018',
			'role'     => 'admin'
		])->id();

		$file = static::TMP . '/site/accounts/' . $id . '/user.txt';

		Data::write($file, ['text' => 'Old']);

		// load the user from disk
		$this->app = $this->app->clone();
		$this->app->impersonate('kirby');

		$user = $this->app->user($id);
		$user->update(['text' => 'New']);
		$user->changeName('Edith Thor');

		$this->assertFileExists($file);
		$this->assertSame('New', Data::read($file)['text']);
	}

	public function testChangeNameSanitized(): void
	{
		$user = new User(['email' => 'editor@domain.com']);
		$user = $user->changeName('<strong>Edith</strong> Thor');

		$this->assertSame('Edith Thor', $user->name()->value());

		// the stored credentials must be clean as well
		$credentials = F::load($user->root() . '/index.php');
		$this->assertSame('Edith Thor', $credentials['name']);
	}
}
