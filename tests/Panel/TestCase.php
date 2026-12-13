<?php

namespace Kirby\Panel;

use Kirby\Cms\App;
use Kirby\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Panel';

	protected function setUp(): void
	{
		$this->app = new App([
			'roots' => [
				'index' => static::TMP,
			]
		]);
	}

	protected function tearDown(): void
	{
		// clear session file first
		$this->app->session()->destroy();

		// clear fake json requests
		$_GET = [];

		// clean up $_SERVER
		unset(
			$_SERVER['SERVER_SOFTWARE'],
			$_SERVER['HTTP_X_LANGUAGE'],
			$_SERVER['HTTP_X_PANEL_TRANSLATION']
		);
	}

	public function setRequest(array $data = []): App
	{
		return $this->app = $this->app->clone([
			'request' => [
				'query' => $data
			]
		]);
	}
}
