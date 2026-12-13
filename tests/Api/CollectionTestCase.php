<?php

namespace Kirby\Api;

use Kirby\Cms\App;
use Kirby\Cms\TestCase;

class CollectionTestCase extends TestCase
{
	protected Api $api;

	protected function setUp(): void
	{
		$this->app = new App([
			'roots' => [
				'index' => static::tmp(),
			],
		]);

		$this->api = $this->app->api();
	}
}
