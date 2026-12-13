<?php

namespace Kirby\Query;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Cms\Pages;
use Kirby\Cms\Site;
use Kirby\Cms\User;
use Kirby\Image\QrCode;
use Kirby\Query\Runners\DefaultRunner;
use Kirby\TestCase;
use Kirby\Toolkit\I18n;

class QueryDefaultFunctionsTest extends TestCase
{
	protected function setUp(): void
	{
		new App([
			'options' => [
				'query' => [
					'runner' => DefaultRunner::class
				]
			]
		]);
	}

	public function testCollection(): void
	{
		new App([
			'site' => [
				'children' => [
					['slug' => 'test']
				]
			],
			'collections' => [
				'test' => fn ($pages) => $pages
			]
		]);

		$query = new Query('collection("test")');
		$collection = $query->resolve();
		$this->assertInstanceOf(Pages::class, $collection);
		$this->assertCount(1, $collection);
	}

	public function testFile(): void
	{
		new App([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
						'files' => [
							['filename' => 'test.jpg']
						]
					]
				],
				'files' => [
					['filename' => 'test.jpg']
				]
			]
		]);

		$query = new Query('file("test.jpg")');
		$this->assertInstanceOf(File::class, $query->resolve());

		$query = new Query('file("a/test.jpg")');
		$this->assertInstanceOf(File::class, $query->resolve());

		$query = new Query('file("b/test.jpg")');
		$this->assertNull($query->resolve());
	}

	public function testKirby(): void
	{
		$query = new Query('kirby');
		$this->assertInstanceOf(App::class, $query->resolve());

		$query = new Query('kirby.site');
		$this->assertInstanceOf(Site::class, $query->resolve());
	}

	public function testPage(): void
	{
		$app = new App([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
					],
					[
						'slug'    => 'b',
						'content' => ['uuid' => 'test']
					]
				]
			]
		]);

		$a = $app->page('a');
		$b = $app->page('b');

		$query = new Query('page("a")');
		$this->assertSame($a, $query->resolve());

		$query = new Query('page("a").slug');
		$this->assertSame('a', $query->resolve(['slug' => 'foo']));

		$query = new Query('page("page://test")');
		$this->assertSame($b, $query->resolve(['page' => $b]));

		$query = new Query('page("c")');
		$this->assertNull($query->resolve());
	}

	public function testqr(): void
	{
		$query = new Query('qr("https://getkirby.com")');
		$qr = $query->resolve();
		$this->assertInstanceOf(QrCode::class, $qr);
		$this->assertSame('https://getkirby.com', $qr->data);
	}

	public function testSite(): void
	{
		new App([
			'site' => [
				'children' => [
					['slug' => 'a']
				]
			]
		]);

		$query = new Query('site');
		$this->assertInstanceOf(Site::class, $query->resolve());

		$query = new Query('site.children.first');
		$this->assertInstanceOf(Page::class, $query->resolve());
	}

	public function testT(): void
	{
		I18n::$translations = [
			'en' => ['add' => 'Add'],
			'de' => ['add' => 'Hinzufügen']
		];

		$query = new Query('t("add")');
		$this->assertSame('Add', $query->resolve());

		$query = new Query('t("notfound", "fallback")');
		$this->assertSame('fallback', $query->resolve());

		$query = new Query('t("add", null, "de")');
		$this->assertSame('Hinzufügen', $query->resolve());

		I18n::$translations = [];
	}

	public function testUser(): void
	{
		new App([
			'users' => [
				['id' => 'user-a', 'email' => 'foo@bar.com']
			]
		]);

		$query = new Query('user("user://user-a")');
		$this->assertInstanceOf(User::class, $query->resolve());

		$query = new Query('user("user://user-a").email');
		$this->assertSame('foo@bar.com', $query->resolve());

		$query = new Query('user("user-b")');
		$this->assertNull($query->resolve());
	}

	public function testUsers(): void
	{
		new App([
			'users' => [
				['id' => 'user-a', 'email' => 'foo@getkirby.com'],
				['id' => 'user-b', 'email' => 'bar@getkirby.com']
			]
		]);

		$query = new Query('users()');
		$this->assertCount(2, $query->resolve());
	}
}
