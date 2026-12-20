<?php

namespace Kirby\Http\Request\Auth;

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
	}

	public function testInstance(): void
	{
		$session = $this->app->session();
		$session->regenerateToken();

		$auth = new SessionAuth($session->token());

		$this->assertSame('session', $auth->type());
		$this->assertSame($session->token(), $auth->data());
		$this->assertSame($session->token(), $auth->token());
		$this->assertSame($session, $auth->session());
		$this->assertSame('Session ' . $session->token(), (string)$auth);
	}
}
