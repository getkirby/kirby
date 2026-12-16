<?php

namespace Kirby\Cms;

class VisitorTest extends TestCase
{
	public function testInstance(): void
	{
		$this->assertSame($this->app->visitor(), Visitor::instance());
	}
}
