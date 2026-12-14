<?php

namespace Kirby\Cms;

class RTest extends TestCase
{
	public function testInstance(): void
	{
		$this->assertSame($this->app->request(), R::instance());
	}
}
