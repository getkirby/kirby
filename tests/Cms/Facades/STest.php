<?php

namespace Kirby\Cms;

class STest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App();
	}

	public function testInstance(): void
	{
		$this->assertSame($this->app->session(), S::instance());
	}
}
