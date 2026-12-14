<?php

namespace Kirby\Api;

use Kirby\Cms\TestCase;

class CollectionTestCase extends TestCase
{
	protected Api $api;

	protected function setUp(): void
	{
		$this->api = $this->app->api();
	}
}
