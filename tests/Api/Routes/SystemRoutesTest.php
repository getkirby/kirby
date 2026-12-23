<?php

namespace Kirby\Api;

use Kirby\Cms\App;
use Kirby\Cms\User;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\TestCase;

class SystemRoutesTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'options' => [
				'api' => [
					'allowImpersonation' => true,
				],
				'panel' => [
					'install' => true
				]
			],
			'blueprints' => [
				'users/editor' => [
					'name' => 'editor',
					'permissions' => [
						'access' => [
							'system' => false
						]
					]
				]
			]
		]);
	}

	public function tearDown(): void
	{
		chmod($this->app->root('content'), 0o755);
	}

	protected function assertUserWithAuthView(array $user): void
	{
		$this->assertArrayHasKey('email', $user);
		$this->assertArrayHasKey('id', $user);
		$this->assertArrayHasKey('language', $user);
		$this->assertArrayHasKey('name', $user);
		$this->assertArrayHasKey('permissions', $user);
		$this->assertArrayHasKey('role', $user);

		$this->assertArrayNotHasKey('content', $user);
		$this->assertArrayNotHasKey('next', $user);
		$this->assertArrayNotHasKey('options', $user);
		$this->assertArrayNotHasKey('prev', $user);
		$this->assertArrayNotHasKey('username', $user);
		$this->assertArrayNotHasKey('uuid', $user);
	}

	protected function assertValidInstallation(array $data): void
	{
		$this->assertTrue($data['isInstalled']);
		$this->assertTrue($data['isOk']);
	}

	protected function createInvalidInstallation(): void
	{
		$this->createValidInstallation();
		chmod($this->app->root('content'), 0o000);
	}

	protected function createUser(string $role = 'admin'): User
	{
		// the first user of an installation must be an admin,
		// who can then create users with any other role
		if ($role !== 'admin') {
			$this->app->impersonate($this->createUser());
		}

		return $this->app->users()->create([
			'email'    => $role . '@getkirby.com',
			'role'     => $role,
			'password' => '12345678'
		]);
	}

	protected function createValidInstallation(): void
	{
		$this->app->system();
	}

	public function testGetLoginView(): void
	{
		$this->createValidInstallation();
		$this->createUser();

		$data = $this->app->api()->call('system', 'GET')['data'];

		$this->assertValidInstallation($data);

		$this->assertTrue($data['isInstallable']);
		$this->assertArrayHasKey('authStatus', $data);
		$this->assertArrayHasKey('loginMethods', $data);
		$this->assertArrayHasKey('title', $data);
		$this->assertArrayHasKey('translation', $data);

		$this->assertArrayNotHasKey('ascii', $data);
		$this->assertArrayNotHasKey('requirements', $data);
		$this->assertArrayNotHasKey('user', $data);
	}

	public function testGetPanelView(): void
	{
		$this->createValidInstallation();
		$user = $this->createUser();

		$this->app->impersonate($user);

		$data = $this->app->api()->call('system', 'GET')['data'];

		$this->assertValidInstallation($data);

		$this->assertArrayHasKey('ascii', $data);
		$this->assertSame('en', $data['defaultLanguage']);
		$this->assertFalse($data['isLocal']);
		$this->assertTrue($data['kirbytext']);
		$this->assertSame(['en'], array_column($data['languages'], 'code'));
		$this->assertArrayHasKey('license', $data);
		$this->assertArrayHasKey('locales', $data);
		$this->assertFalse($data['multilang']);
		$this->assertArrayHasKey('requirements', $data);
		$this->assertArrayHasKey('site', $data);
		$this->assertArrayHasKey('slugs', $data);
		$this->assertArrayHasKey('title', $data);
		$this->assertArrayHasKey('translation', $data);
		$this->assertUserWithAuthView($data['user']);
		$this->assertSame($this->app->version(), $data['version']);

		$this->assertArrayNotHasKey('authStatus', $data);
		$this->assertArrayNotHasKey('isInstallable', $data);
		$this->assertArrayNotHasKey('loginMethods', $data);
	}

	public function testGetPanelViewWithoutSystemAccess(): void
	{
		$this->createValidInstallation();
		$user = $this->createUser('editor');

		$this->app->impersonate($user);

		$data = $this->app->api()->call('system', 'GET')['data'];

		$this->assertValidInstallation($data);
		$this->assertUserWithAuthView($data['user']);
		$this->assertNull($data['version']);
	}

	public function testGetTroubleshootingView(): void
	{
		$this->createInvalidInstallation();

		$data = $this->app->api()->call('system', 'GET')['data'];

		$this->assertTrue($data['isInstallable']);
		$this->assertFalse($data['isInstalled']);
		$this->assertFalse($data['isOk']);
		$this->assertArrayHasKey('requirements', $data);
		$this->assertArrayHasKey('title', $data);
		$this->assertArrayHasKey('translation', $data);

		$this->assertArrayNotHasKey('ascii', $data);
		$this->assertArrayNotHasKey('authStatus', $data);
		$this->assertArrayNotHasKey('loginMethods', $data);
		$this->assertArrayNotHasKey('user', $data);
	}

	public function testInstall(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'api' => [
					'csrf' => 'test-csrf'
				]
			],
			'request' => [
				'query' => ['csrf' => 'test-csrf']
			]
		]);

		$response = $this->app->api()->call('system/install', 'POST', [
			'body' => [
				'email'    => 'admin@getkirby.com',
				'password' => '12345678',
				'role'     => 'admin'
			]
		]);

		$this->assertSame('ok', $response['status']);
		$this->assertSame('admin@getkirby.com', $response['user']['email']);
		$this->assertUserWithAuthView($response['user']);
		$this->assertSame('admin@getkirby.com', $this->app->user()->email());
	}

	public function testInstallWithoutCSRF(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.csrf.invalid');

		$this->app->api()->call('system/install', 'POST');
	}

	public function testRegisterWithInvalidLicense(): void
	{
		$this->createValidInstallation();
		$this->app->impersonate($this->createUser());

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.license.format');

		$this->app->api()->call('system/register', 'POST', [
			'body' => [
				'license' => 'K-TEST-1234',
				'email'   => 'test@getkirby.com'
			]
		]);
	}

	public function testRegisterWithoutSystemAccess(): void
	{
		$this->createValidInstallation();
		$user = $this->createUser('editor');

		$this->app->impersonate($user);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessageIs('No access');

		$this->app->api()->call('system/register', 'POST', [
			'body' => [
				'license' => 'K-TEST-1234',
				'email'   => 'test@getkirby.com'
			]
		]);
	}
}
