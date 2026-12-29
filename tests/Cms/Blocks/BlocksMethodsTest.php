<?php

namespace Kirby\Cms;

use Kirby\TestCase;

class BlocksMethodsTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'blocksMethods' => [
				'test' => fn (): string => 'blocks method'
			]
		]);
	}

	public function testBlocksMethod(): void
	{
		$input = [
			['type' => 'heading']
		];

		$blocks = Blocks::factory($input);
		$this->assertSame('blocks method', $blocks->test());
	}
}
