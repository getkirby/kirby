<?php

namespace Kirby\Cms;

use Kirby\TestCase;

class KirbyTextTest extends TestCase
{
	public function testAfterHook(): void
	{
		$app = new App([
			'hooks' => [
				'kirbytext:after' => fn ($text): string => strip_tags($text)
			]
		]);

		$this->assertSame('Test', $app->kirbytext('Test'));
		// Let's see if it works twice
		$this->assertSame('Test', $app->kirbytext('Test'));
	}

	public function testBeforeHook(): void
	{
		$app = new App([
			'hooks' => [
				'kirbytext:before' => fn ($text): string => strtolower($text)
			]
		]);

		$this->assertSame('<p>test</p>', $app->kirbytext('Test'));
		// Let's see if it works twice
		$this->assertSame('<p>test</p>', $app->kirbytext('Test'));
	}
}
