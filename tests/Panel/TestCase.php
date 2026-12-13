<?php

namespace Kirby\Panel;

use Kirby\Cms\App;
use Kirby\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	protected function setUp(): void
	{
		$this->app = new App();
	}

	protected function tearDown(): void
	{
		// clear session file first
		$this->app->session()->destroy();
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
