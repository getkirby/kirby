<?php

namespace Kirby\Cms;

class RTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App();
	}

	public function testInstance(): void
	{
		$this->assertSame($this->app->request(), R::instance());
	}
}
