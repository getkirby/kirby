<?php

namespace Kirby\Panel;

use Kirby\Cms\App;
use Kirby\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	public function setRequest(array $query = [], array $body = []): App
	{
		return $this->app = $this->app->clone([
			'request' => [
				'body'  => $body,
				'query' => $query
			]
		]);
	}
}
