<?php

namespace Kirby\Cms;

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Site::class)]
class SiteUrlTest extends ModelTestCase
{
	public function testUrlInMultiLanguageMode(): void
	{
		$this->setUpMultiLanguage();

		$site = new Site();

		$this->assertSame('/en', $site->url());
		$this->assertSame('/de', $site->url('de'));

		// non-existing language
		$this->assertSame('/', $site->url('fr'));
	}

	public function testUrlInSingleLanguageMode(): void
	{
		$app = new App([
			'urls' => [
				'index' => $url = 'https://getkirby.com'
			]
		]);

		$site = $app->site();

		$this->assertSame($url, $site->url());
		$this->assertSame($url, $site->__toString());
	}
}
