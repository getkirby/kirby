<?php

namespace Kirby\Auth;

use Kirby\Cms\App;
use Kirby\Email\Email;
use Kirby\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures';

	protected Auth $auth;

	protected function setUp(): void
	{
		Email::$debug = true;
		Email::$emails = [];

		$this->app = new App([
			'roots' => [
				'index' => static::tmp()
			],
			'server' => [
				'SERVER_NAME' => 'getkirby.com',
			],
			'options' => [
				'auth' => [
					'debug' => true,
				]
			]
		]);

		$this->auth = $this->app->auth();
	}

	protected function tearDown(): void
	{
		$this->app->session()->destroy();
		Email::$debug = false;
		Email::$emails = [];
		$_GET = [];
	}
}
