<?php

namespace Kirby\Cms;

use Kirby\Data\Data;

class RolesTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures';
	public const string TMP      = KIRBY_TMP_DIR . '/Cms.Roles';

	public function testCanBeChanged(): void
	{
		$app = new App([
			'users' => [
				[
					'email' => 'admin@getkirby.com',
					'role'  => 'admin'
				],
				[
					'email' => 'editor@getkirby.com',
					'role'  => 'editor'
				]
			],
			'blueprints' => [
				'users/admin' => [
					'name'  => 'admin',
					'title' => 'Admin'
				],
				'users/editor' => [
					'name'  => 'editor',
					'title' => 'Editor'
				],
			]
		]);

		$roles = Roles::load();
		$this->assertInstanceOf(Roles::class, $roles);
		$this->assertCount(2, $roles);

		// no authenticated user
		$this->assertCount(0, $roles->canBeChanged());

		$app->impersonate('editor@getkirby.com');
		$canBeChanged = $roles->canBeChanged();
		$this->assertCount(1, $canBeChanged);

		$app->impersonate('admin@getkirby.com');
		$canBeChanged = $roles->canBeChanged();
		$this->assertCount(2, $canBeChanged);
	}

	public function testCanBeChangedWithInaccessibleRole(): void
	{
		$uuid = uuid();

		$app = new App([
			'roots' => ['index' => '/dev/null'],
			'users' => [
				[
					'email' => 'admin@getkirby.com',
					'role'  => 'admin'
				],
				[
					'email' => 'editor@getkirby.com',
					'role'  => 'editor-' . $uuid
				]
			],
			'roles' => [
				['name' => 'editor-' . $uuid],
				['name' => 'restricted-' . $uuid],
			],
			'blueprints' => [
				'users/restricted-' . $uuid => [
					'options' => ['access' => false]
				]
			]
		]);

		$roles = $app->roles();

		// editor cannot see the inaccessible role
		$app->impersonate('editor@getkirby.com');
		$canBeChanged = $roles->canBeChanged();
		$this->assertNull($canBeChanged->find('restricted-' . $uuid));

		// admin bypasses the accessibility filter and sees all roles
		$app->impersonate('admin@getkirby.com');
		$canBeChanged = $roles->canBeChanged();
		$this->assertNotNull($canBeChanged->find('restricted-' . $uuid));
	}

	public function testCanBeCreated(): void
	{
		$app = new App([
			'users' => [
				[
					'email' => 'admin@getkirby.com',
					'role'  => 'admin'
				],
				[
					'email' => 'editor@getkirby.com',
					'role'  => 'editor'
				]
			],
			'blueprints' => [
				'users/admin' => [
					'name'  => 'admin',
					'title' => 'Admin'
				],
				'users/editor' => [
					'name'  => 'editor',
					'title' => 'Editor'
				],
			]
		]);

		$roles = Roles::load();
		$this->assertInstanceOf(Roles::class, $roles);
		$this->assertCount(2, $roles);

		// no authenticated user
		$this->assertCount(0, $roles->canBeCreated());

		$app->impersonate('editor@getkirby.com');
		$canBeCreated = $roles->canBeCreated();
		$this->assertCount(1, $canBeCreated);

		$app->impersonate('admin@getkirby.com');
		$canBeCreated = $roles->canBeCreated();
		$this->assertCount(2, $canBeCreated);
	}

	public function testCanBeCreatedBy(): void
	{
		$app = new App([
			'roots' => ['index' => '/dev/null'],
			'users' => [
				[
					'email' => 'admin@getkirby.com',
					'role'  => 'admin'
				],
				[
					'email' => 'editor@getkirby.com',
					'role'  => 'editor'
				]
			],
			'roles' => [
				['name' => 'admin'],
				['name' => 'editor'],
			]
		]);

		$roles = $app->roles();

		// the given editor is checked, not the admin who is logged in
		$app->impersonate('admin@getkirby.com');
		$canBeCreated = $roles->canBeCreatedBy($app->user('editor@getkirby.com'));
		$this->assertSame(['editor'], $canBeCreated->keys());

		// the given admin is checked, not the editor who is logged in
		$app->impersonate('editor@getkirby.com');
		$canBeCreated = $roles->canBeCreatedBy($app->user('admin@getkirby.com'));
		$this->assertSame(['admin', 'editor'], $canBeCreated->keys());
	}

	public function testCanBeCreatedWithInaccessibleRole(): void
	{
		$uuid = uuid();

		$app = new App([
			'roots' => ['index' => '/dev/null'],
			'users' => [
				[
					'email' => 'admin@getkirby.com',
					'role'  => 'admin'
				],
				[
					'email' => 'editor@getkirby.com',
					'role'  => 'editor-' . $uuid
				]
			],
			'roles' => [
				['name' => 'editor-' . $uuid],
				['name' => 'restricted-' . $uuid],
			],
			'blueprints' => [
				'users/restricted-' . $uuid => [
					'options' => ['access' => false]
				]
			]
		]);

		$roles = $app->roles();

		// editor cannot see the inaccessible role
		$app->impersonate('editor@getkirby.com');
		$canBeCreated = $roles->canBeCreated();
		$this->assertNull($canBeCreated->find('restricted-' . $uuid));

		// admin bypasses the accessibility filter and sees all roles
		$app->impersonate('admin@getkirby.com');
		$canBeCreated = $roles->canBeCreated();
		$this->assertNotNull($canBeCreated->find('restricted-' . $uuid));
	}

	public function testFactory(): void
	{
		$roles = Roles::factory([
			[
				'name'  => 'editor',
				'title' => 'Editor'
			]
		]);

		$this->assertInstanceOf(Roles::class, $roles);

		// should contain the editor role from fixtures and the default admin role
		$this->assertCount(2, $roles);
		$this->assertSame('admin', $roles->first()->name());
		$this->assertSame('editor', $roles->last()->name());
	}

	public function testLoad(): void
	{
		$roles = Roles::load(static::FIXTURES . '/blueprints/users');

		$this->assertInstanceOf(Roles::class, $roles);

		// should contain the base and editor role from fixtures
		// and the default admin role
		$this->assertCount(3, $roles);
		$this->assertSame('admin', $roles->first()->name());
		$this->assertSame('editor', $roles->last()->name());
	}

	public function testLoadFromPlugins(): void
	{
		$app = new App([
			'blueprints' => [
				'users/admin' => [
					'name'  => 'admin',
					'title' => 'Admin'
				],
				'users/editor' => [
					'name'  => 'editor',
					'title' => 'Editor'
				],
			]
		]);

		$roles = Roles::load();

		$this->assertCount(2, $roles);
		$this->assertSame('admin', $roles->first()->name());
		$this->assertSame('editor', $roles->last()->name());
	}

	public function testLoadFromPluginsCallbackArray(): void
	{
		new App([
			'blueprints' => [
				'users/admin' => function () {
					return [
						'name' => 'admin',
						'title' => 'Admin'
					];
				},
				'users/editor' => function () {
					return [
						'name' => 'editor',
						'title' => 'Editor'
					];
				}
			]
		]);

		$roles = Roles::load();

		$this->assertCount(2, $roles);
		$this->assertSame('admin', $roles->first()->name());
		$this->assertSame('editor', $roles->last()->name());
	}

	public function testLoadFromPluginsCallbackString(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null',
				'blueprints' => static::TMP,
			],
			'blueprints' => [
				'users/admin' => function () {
					return static::TMP . '/custom/admin.yml';
				},
				'users/editor' => function () {
					return static::TMP . '/custom/editor.yml';
				}
			]
		]);

		Data::write(static::TMP . '/custom/admin.yml', [
			'name' => 'admin',
			'title' => 'Admin'
		]);

		Data::write(static::TMP . '/custom/editor.yml', [
			'name' => 'editor',
			'title' => 'Editor'
		]);

		$roles = Roles::load();

		$this->assertCount(2, $roles);
		$this->assertSame('admin', $roles->first()->name());
		$this->assertSame('editor', $roles->last()->name());
	}
}
