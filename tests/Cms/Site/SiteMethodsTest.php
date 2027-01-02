<?php

namespace Kirby\Cms;

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Site::class)]
class SiteMethodsTest extends ModelTestCase
{
	public function testSiteMethod(): void
	{
		new App([
			'siteMethods' => [
				'test' => fn (): string => 'site method'
			]
		]);

		$site = new Site();
		$this->assertSame('site method', $site->test());
	}
}
