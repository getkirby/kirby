<?php

namespace Kirby\Cms;

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Page::class)]
class PageMethodsTest extends ModelTestCase
{
	public function testPageMethod(): void
	{
		Page::$methods = [
			'test' => fn (): string => 'page method for: ' . $this->slug()
		];

		$page = new Page([
			'slug' => 'test'
		]);

		$this->assertSame('page method for: test', $page->test());
	}
}
