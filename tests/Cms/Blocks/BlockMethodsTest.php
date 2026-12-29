<?php

namespace Kirby\Cms;

use Kirby\TestCase;

class BlockMethodsTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'blockMethods' => [
				'test' => fn (): string => 'block method'
			]
		]);
	}

	public function testBlockMethod(): void
	{
		$block = new Block(['type' => 'test']);
		$this->assertSame('block method', $block->test());
	}
}
