<?php

namespace Kirby\Cms;

class STest extends TestCase
{
	public function testInstance(): void
	{
		$this->assertSame($this->app->session(), S::instance());
	}
}
