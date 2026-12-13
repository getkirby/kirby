<?php

namespace Kirby\Http\Request\Auth;

use Kirby\Cms\App;
use Kirby\Filesystem\Dir;
use Kirby\Http\Request\Auth;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Auth::class)]
#[CoversClass(SessionAuth::class)]
class SessionAuthTest extends TestCase
{
	protected function setUp(): void
	{
		Dir::make(static::tmp() . '/site/sessions');

		$this->app = new App([
			'roots' => [
				'index' => static::tmp()
			]
		]);
	}

	protected function tearDown(): void
	{
		$this->app->session()->destroy();
	}

	public function testInstance(): void
	{
		$session = $this->app->session();
		$session->ensureToken();

		$auth = new SessionAuth($session->token());

		$this->assertSame('session', $auth->type());
		$this->assertSame($session->token(), $auth->data());
		$this->assertSame($session->token(), $auth->token());
		$this->assertSame($session, $auth->session());
		$this->assertSame('Session ' . $session->token(), (string)$auth);
	}
}
