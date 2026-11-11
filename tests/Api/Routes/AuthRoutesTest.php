<?php

namespace Kirby\Api;

use Kirby\Cms\App;
use Kirby\Cms\User;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversFile;

#[CoversFile(KIRBY_DIR . '/config/api/routes/auth.php')]
class AuthRoutesTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'options' => [
				'api.allowImpersonation' => true,
				'api.csrf'               => 'test-csrf'
			],
			'users' => [
				[
					'email'    => 'test@getkirby.com',
					'role'     => 'admin',
					'password' => User::hashPassword('secret123')
				]
			]
		]);
	}

	public function testCodeWithoutChallenge(): void
	{
		$this->app = $this->app->clone([
			// throws the fallback without writing to the error log
			'options' => [
				'auth.debug' => false
			],
			'request' => [
				'query' => ['csrf' => 'test-csrf']
			]
		]);

		$this->expectException(PermissionException::class);
		$this->expectExceptionCode('error.access.code');

		$this->app->api()->call('auth/code', 'POST', [
			'body' => [
				'code' => '123456'
			]
		]);
	}

	public function testCodeWithoutCSRF(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid CSRF token');

		$this->app->api()->call('auth/code', 'POST');
	}

	public function testGet(): void
	{
		$this->app->impersonate('kirby');

		$response = $this->app->api()->call('auth');

		$this->assertSame('kirby@getkirby.com', $response['data']['email']);
	}

	public function testLogin(): void
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => ['csrf' => 'test-csrf']
			]
		]);

		$response = $this->app->api()->call('auth/login', 'POST', [
			'body' => [
				'email'    => 'test@getkirby.com',
				'password' => 'secret123',
				'long'     => true
			]
		]);

		$this->assertSame('ok', $response['status']);
		$this->assertSame('test@getkirby.com', $response['user']['email']);
		$this->assertSame('test@getkirby.com', $this->app->user()->email());
		$this->assertFalse($this->app->session()->timeout());
	}

	public function testLoginWithoutCSRF(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid CSRF token');

		$response = $this->app->api()->call('auth/login', 'POST');
	}

	public function testLoginWithoutLong(): void
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => ['csrf' => 'test-csrf']
			]
		]);

		$response = $this->app->api()->call('auth/login', 'POST', [
			'body' => [
				'email'    => 'test@getkirby.com',
				'password' => 'secret123'
			]
		]);

		$this->assertSame('ok', $response['status']);
		$this->assertSame('test@getkirby.com', $response['user']['email']);
		$this->assertSame(1800, $this->app->session()->timeout());
	}
}
