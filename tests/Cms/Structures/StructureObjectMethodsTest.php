<?php

namespace Kirby\Cms;

use Kirby\TestCase;

class StructureObjectMethodsTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'structureObjectMethods' => [
				'test' => fn (): string => 'structure object method'
			]
		]);
	}

	public function testBlockMethod(): void
	{
		$structure = new StructureObject();
		$this->assertSame('structure object method', $structure->test());
	}
}
