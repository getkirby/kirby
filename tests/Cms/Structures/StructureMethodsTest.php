<?php

namespace Kirby\Cms;

use Kirby\TestCase;

class StructureMethodsTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'structureMethods' => [
				'test' => fn (): string => 'structure method'
			]
		]);
	}

	public function testBlocksMethod(): void
	{
		$blocks = Structure::factory([]);
		$this->assertSame('structure method', $blocks->test());
	}
}
