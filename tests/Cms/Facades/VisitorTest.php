<?php

namespace Kirby\Cms;

class VisitorTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App();
	}

	public function testInstance(): void
	{
		$this->assertSame($this->app->visitor(), Visitor::instance());
	}
}
