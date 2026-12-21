<?php

namespace Kirby\Cms;

use Kirby\Data\Data;
use Kirby\Exception\Exception as KirbyException;
use Kirby\Filesystem\F;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(User::class)]
class UserTest extends ModelTestCase
{
	public function testAvatar(): void
	{
		$user = new User([
			'email' => 'user@domain.com'
		]);

		$this->assertNull($user->avatar());
	}

	public function testBlueprintWithInvalidYaml(): void
	{
		$blueprint = $this->userWithBrokenBlueprint(debug: false)->blueprint();

		$this->assertSame('editor', $blueprint->name());
		$this->assertSame(['text'], array_keys($blueprint->fields()));
	}

	public function testBlueprintWithInvalidYamlInDebugMode(): void
	{
		$this->expectException(KirbyException::class);
		$this->expectExceptionMessage('The blueprint "tabs/broken" could not be loaded: ');

		$this->userWithBrokenBlueprint(debug: true)->blueprint();
	}

	public function testCloneReadsCredentialsAgain(): void
	{
		Data::write($file = static::tmp() . '/site/accounts/test/index.php', [
			'email'    => 'test@getkirby.com',
			'language' => 'en',
			'name'     => 'Old name',
			'role'     => 'admin'
		]);

		$user = $this->app->user('test');
		$user = $user->changeName('New name');
		$user->changeLanguage('de');

		$credentials = F::load($file);
		$this->assertSame('New name', $credentials['name']);
		$this->assertSame('de', $credentials['language']);
	}

	public function testCreateId(): void
	{
		$user = new User(['email' => 'user@domain.com']);
		$this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/i', $user->id());
	}

	public function testCreateIdWithoutApp(): void
	{
		$indexRoot = Core::$indexRoot;
		Core::$indexRoot = static::tmp() . '/default';
		App::destroy();

		F::write(
			static::tmp() . '/default/site/plugins/test/index.php',
			'<?php Kirby\Cms\App::plugin("test/default", []);'
		);

		try {
			$app = new App([
				'roots' => ['index' => static::tmp() . '/app'],
				'users' => [['email' => 'user@domain.com']]
			]);

			// creating the id must not boot an app in the default roots,
			// which would open a session and load the plugins there
			$this->assertDirectoryDoesNotExist(static::tmp() . '/default/site/sessions');
			$this->assertArrayNotHasKey('test/default', $app->plugins());
		} finally {
			Core::$indexRoot = $indexRoot;
		}
	}

	public function testCredentials(): void
	{
		$user = new User([
			'credentials' => $credentials = [
				'role' => 'editor'
			]
		]);

		$this->assertSame($credentials, $user->credentials());
	}

	public function testEnsure(): void
	{
		$this->app = $this->app->clone([
			'users' => [
				['email' => 'editor@getkirby.com', 'role' => 'editor']
			]
		]);

		$this->app->impersonate('editor@getkirby.com');

		$this->assertSame($this->app->user(), User::ensure());
	}

	public function testEnsureWithKirbyUser(): void
	{
		$this->app->impersonate('kirby');

		$user = User::ensure();

		$this->assertTrue($user->isKirby());
		$this->assertSame('kirby', $user->id());
	}

	public function testEnsureWithoutAuthenticatedUser(): void
	{
		$this->app->impersonate(null);

		$this->assertNull($this->app->user());

		$user = User::ensure();

		$this->assertTrue($user->isNobody());
		$this->assertSame('nobody', $user->id());
		$this->assertSame('nobody', $user->role()->id());
		$this->assertSame('nobody@getkirby.com', $user->email());
	}

	public function testEnsureWithoutAuthenticatedUserReturnsNewInstance(): void
	{
		$this->app->impersonate(null);

		// the virtual nobody user is not stored anywhere,
		// so every call has to create it from scratch
		$this->assertNotSame(User::ensure(), User::ensure());
	}

	public function testId(): void
	{
		$user = new User([
			'id'    => 'test',
			'email' => 'user@domain.com'
		]);
		$this->assertSame('test', $user->id());
	}

	public function testPlaceholder(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				['name' => 'editor']
			]
		]);

		$user = User::placeholder('editor');

		$this->assertSame('editor', $user->role()->id());
		$this->assertSame('test@getkirby.com', $user->email());
		$this->assertFalse($user->exists());
	}

	public function testPlaceholderNotInUsers(): void
	{
		$user = User::placeholder('admin');

		$this->assertNull($this->app->users()->find($user->id()));
		$this->assertNull($this->app->user('test@getkirby.com'));
	}

	public function testPlaceholderWithRole(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				['name' => 'editor']
			]
		]);

		$user = User::placeholder($this->app->role('editor'));

		$this->assertSame('editor', $user->role()->id());
	}

	public function testPlaceholderWithUnknownRole(): void
	{
		$user = User::placeholder('does-not-exist');

		$this->assertTrue($user->role()->isNobody());
	}

	public function testQuery(): void
	{
		$user = new User([
			'email' => 'test@getkirby.com',
			'name'  => 'Test User'
		]);

		$this->assertSame('Test User', $user->query('user.name')->value());
		$this->assertSame('test@getkirby.com', $user->query('user.email'));

		// also test with `model` key
		$this->assertSame('Test User', $user->query('model.name')->value());
		$this->assertSame('test@getkirby.com', $user->query('model.email'));
	}

	public function testSiblings(): void
	{
		$user = new User(['email' => 'user@domain.com']);
		$this->assertInstanceOf(Users::class, $user->siblings());
		$this->assertCount(0, $user->siblings());
	}

	public function testToString(): void
	{
		$user = new User([
			'email' => 'test@getkirby.com'
		]);

		$this->assertSame('test@getkirby.com', $user->toString());
	}

	public function testToStringWithTemplate(): void
	{
		$user = new User([
			'email' => 'test@getkirby.com'
		]);

		$this->assertSame(
			'Email: test@getkirby.com',
			$user->toString('Email: {{ user.email }}')
		);
	}

	protected function userWithBrokenBlueprint(bool $debug): User
	{
		F::write($file = static::tmp() . '/broken.yml', 'label: @broken');

		$this->app = $this->app->clone([
			'blueprints' => [
				'tabs/broken'  => $file,
				'users/editor' => [
					'name' => 'editor',
					'tabs' => [
						'main'   => ['fields' => ['text' => ['type' => 'text']]],
						'broken' => 'tabs/broken'
					]
				]
			],
			'options' => [
				'debug' => $debug
			],
			'users' => [
				['email' => 'editor@getkirby.com', 'role' => 'editor']
			]
		]);

		return $this->app->user('editor@getkirby.com');
	}
}
