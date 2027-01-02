<?php

namespace Kirby\Cms;

use Kirby\TestCase;

class LayoutColumnMethodsTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'layoutColumnMethods' => [
				'test' => fn (): string => 'layout column method'
			]
		]);
	}

	public function testLayoutColumnMethod(): void
	{
		$column = new LayoutColumn();
		$this->assertSame('layout column method', $column->test());
	}
}
