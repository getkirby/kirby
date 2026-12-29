<?php

namespace Kirby\Text\Tag;

use Kirby\TestCase;
use Kirby\Text\KirbyTag;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(DateTag::class)]
class DateTagTest extends TestCase
{
	protected function setUp(): void
	{
		KirbyTag::$types = ['date' => DateTag::class];
	}

	public function testAttrNames(): void
	{
		$method = new ReflectionMethod(DateTag::class, 'attrNames');
		$this->assertSame(['expiry'], $method->invoke(null));
	}

	public function testRender(): void
	{
		$tag = DateTag::factory('date', 'd.m.Y');
		$this->assertSame(date('d.m.Y'), $tag->render());
	}

	public function testRenderEscapesValue(): void
	{
		// special characters in the value must not inject HTML
		$tag = DateTag::factory('date', '<b>');
		$this->assertSame('&lt;b&gt;', $tag->render());
	}

	public function testRenderYear(): void
	{
		$tag = DateTag::factory('date', 'year');
		$this->assertSame(date('Y'), $tag->render());

		// keyword is case-insensitive
		$tag = DateTag::factory('date', 'YEAR');
		$this->assertSame(date('Y'), $tag->render());
	}
}
