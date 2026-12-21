<?php

namespace Kirby\Form;

use Kirby\Cms\User;
use Kirby\Exception\InvalidArgumentException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(FieldPermissions::class)]
class FieldPermissionsTest extends TestCase
{
	protected function setUp(): void
	{
		$this->setUpSingleLanguage();

		$this->app = $this->app->clone([
			'roles' => [
				['name' => 'admin'],
				['name' => 'editor']
			],
			'users' => [
				['id' => 'admin', 'email' => 'admin@getkirby.com', 'role' => 'admin'],
				['id' => 'editor', 'email' => 'editor@getkirby.com', 'role' => 'editor']
			]
		]);
	}

	public function testIsEmpty(): void
	{
		$this->assertTrue((new FieldPermissions())->isEmpty());
		$this->assertTrue((new FieldPermissions([]))->isEmpty());
		$this->assertFalse((new FieldPermissions(true))->isEmpty());
	}

	public static function rulesProvider(): array
	{
		return [
			// rules, admin access, admin update, editor access, editor update
			'none'               => [null, true, true, true, true],
			'empty'              => [[], true, true, true, true],
			'true'               => [true, true, true, true, true],
			'false'              => [false, false, false, false, false],
			'wildcard'           => [['*' => ['update' => false]], true, false, true, false],
			'role'               => [['editor' => false], true, true, false, false],
			'role over wildcard' => [['*' => false, 'admin' => true], true, true, false, false],
			'wildcard fallback'  => [['*' => false, 'editor' => ['access' => true]], false, false, true, false],
			'access implied'     => [['editor' => ['access' => false, 'update' => true]], true, true, false, false],
		];
	}

	#[DataProvider('rulesProvider')]
	public function testMay(
		array|bool|null $rules,
		bool $adminAccess,
		bool $adminUpdate,
		bool $editorAccess,
		bool $editorUpdate
	): void {
		$permissions = new FieldPermissions($rules);
		$admin       = $this->app->user('admin');
		$editor      = $this->app->user('editor');

		$this->assertSame($adminAccess, $permissions->may('access', $admin));
		$this->assertSame($adminUpdate, $permissions->may('update', $admin));
		$this->assertSame($editorAccess, $permissions->may('access', $editor));
		$this->assertSame($editorUpdate, $permissions->may('update', $editor));
	}

	public function testMayWithCurrentUser(): void
	{
		$permissions = new FieldPermissions(['editor' => false]);

		$this->app->impersonate('admin@getkirby.com');
		$this->assertTrue($permissions->may('access'));

		$this->app->impersonate('editor@getkirby.com');
		$this->assertFalse($permissions->may('access'));
	}

	public function testMayWithKirbyUser(): void
	{
		$this->app->impersonate('kirby');
		$this->assertTrue((new FieldPermissions(false))->may('update'));
	}

	public function testMayWithNobody(): void
	{
		$nobody = User::nobody();

		$this->assertTrue((new FieldPermissions())->may('access', $nobody));
		$this->assertFalse((new FieldPermissions(true))->may('access', $nobody));
	}

	public static function invalidRulesProvider(): array
	{
		return [
			'string'          => ['none', 'must be a boolean or a list of rules per role'],
			'list'            => [['editor'], '"0" is not a valid role'],
			'action as role'  => [['update' => false], '"update" is not a valid role'],
			'empty role'      => [['editor' => null], 'must be a boolean or a list of actions'],
			'string for role' => [['editor' => 'read'], 'must be a boolean or a list of actions'],
			'unknown action'  => [['editor' => ['delete' => true]], 'Invalid field permission "delete"'],
			'invalid value'   => [['editor' => ['update' => 'no']], 'must be a boolean'],
		];
	}

	#[DataProvider('invalidRulesProvider')]
	public function testWithInvalidRules(mixed $rules, string $message): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		new FieldPermissions($rules);
	}
}
