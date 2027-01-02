<?php

namespace Kirby\Cms;

class PagesMethodsTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'pagesMethods' => [
				'test' => fn (): string => 'pages method'
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'test',
					]
				]
			]
		]);
	}

	public function testPagesMethod(): void
	{
		$pages = $this->app->site()->children();
		$this->assertSame('pages method', $pages->test());
	}
}
