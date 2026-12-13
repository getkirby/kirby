<?php

namespace Kirby\Cms;

class STest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'roots' => [
				'index' => static::tmp()
			]
		]);
	}

	public function testInstance(): void
	{
		$this->assertSame($this->app->session(), S::instance());
	}
}
