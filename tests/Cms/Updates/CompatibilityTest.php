<?php

namespace Kirby\Cms\Updates;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Compatibility::class)]
class CompatibilityTest extends TestCase
{
	public function testIcon(): void
	{
		$this->assertSame('check', Compatibility::Compatible->icon());
		$this->assertSame('alert', Compatibility::Incompatible->icon());
		$this->assertSame('question', Compatibility::Unknown->icon());
		$this->assertSame('info', Compatibility::Update->icon());
	}

	public function testLabel(): void
	{
		$this->assertSame(
			'The getkirby/test plugin does not support Kirby 7 yet',
			Compatibility::Incompatible->label('getkirby/test', '7')
		);

		$this->assertSame(
			'Could not check if the getkirby/test plugin supports Kirby 7',
			Compatibility::Unknown->label('getkirby/test', '7')
		);

		$this->assertSame(
			'Update the getkirby/test plugin to 2.1.0 for Kirby 7 support',
			Compatibility::Update->label('getkirby/test', '7', '2.1.0')
		);
	}

	public function testTheme(): void
	{
		$this->assertSame('positive', Compatibility::Compatible->theme());
		$this->assertSame('negative', Compatibility::Incompatible->theme());
		$this->assertSame('passive', Compatibility::Unknown->theme());
		$this->assertSame('info', Compatibility::Update->theme());
	}
}
