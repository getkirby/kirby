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

	public function setRequest(array $data = []): App
	{
		return $this->app = $this->app->clone([
			'request' => [
				'query' => $data
			]
		]);
	}
}
