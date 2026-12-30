<?php

namespace Kirby\Uuid;

use Generator;
use Kirby\Cms\App;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(PageUuid::class)]
class PageUuidTest extends TestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Uuid.PageUuid';

	public function testClearRecursiveIncludesDrafts(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'    => 'parent',
						'content' => ['uuid' => 'my-parent'],
						'drafts'  => [
							[
								'slug'    => 'draft',
								'content' => ['uuid' => 'my-draft']
							]
						]
					]
				]
			]
		]);

		$parent = $app->page('parent');
		$draft  = $parent->drafts()->first();

		$parent->uuid()->populate();
		$draft->uuid()->populate();
		$this->assertTrue($draft->uuid()->isCached());

		$parent->uuid()->clear(recursive: true);

		$this->assertFalse($parent->uuid()->isCached());
		$this->assertFalse($draft->uuid()->isCached());
	}

	public function testFindByCache(): void
	{
		$page = $this->app->page('page-a');

		// not yet in cache
		$uuid  = new PageUuid('page://my-page');
		$this->assertFalse($uuid->isCached());
		$this->assertNull($uuid->model(true));

		// fill cache
		$page->uuid()->populate();

		// retrieve from cache
		$this->assertTrue($uuid->isCached());
		$this->assertIsPage($page, $uuid->model(true));
	}

	public function testFindByCacheRejectsForeignPage(): void
	{
		$page = $this->app->page('page-a');
		$page->uuid()->populate();

		// point the cache entry to a page
		// that does not hold this UUID
		Uuids::cache()->set($page->uuid()->key(), 'page-b');

		$uuid = new PageUuid('page://my-page');
		$this->assertNull($uuid->model(true));

		// the stale entry gets corrected from the index
		$this->assertIsPage($page, $uuid->model());
		$this->assertSame('page-a', Uuids::cache()->get($uuid->key()));
	}

	public function testFindByCacheRejectsMissingPage(): void
	{
		$page = $this->app->page('page-a');
		$page->uuid()->populate();

		// point the cache entry to a page that no longer exists
		Uuids::cache()->set($page->uuid()->key(), 'deleted-page');

		$uuid = new PageUuid('page://my-page');
		$this->assertNull($uuid->model(true));

		// the stale entry gets corrected from the index
		$this->assertIsPage($page, $uuid->model());
		$this->assertSame('page-a', Uuids::cache()->get($uuid->key()));
	}

	public function testFindByCacheWithZeroId(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => '0', 'content' => ['uuid' => 'zero']]
				]
			]
		]);

		$page = $this->app->page('0');
		$page->uuid()->populate();

		$uuid = new PageUuid('page://zero');
		$this->assertSame($page, $uuid->model(true));
	}

	public function testFindByIndex(): void
	{
		$page = $this->app->page('page-a');
		$uuid  = new PageUuid('page://my-page');
		$this->assertFalse($uuid->isCached());
		$this->assertNull($uuid->model(true));
		$this->assertIsPage($page, $uuid->model());
		$this->assertTrue($uuid->isCached());

		// not found
		$uuid = new PageUuid('page://does-not-exist');
		$this->assertNull($uuid->model());
	}

	public function testFindByIndexWithZeroId(): void
	{
		$uuid = new PageUuid('page://0');
		$this->assertNull($uuid->model());
	}

	public function testId(): void
	{
		$uuid = new PageUuid('page://just-a-file');
		$this->assertSame('just-a-file', $uuid->id());
	}

	public function testIdGenerate(): void
	{
		$page = $this->app->page('page-b');

		$uuid = $page->uuid();
		$this->assertSame(16, strlen($uuid->id()));
		$this->assertSame($uuid->id(), $page->content()->get('uuid')->value());
	}

	public function testIdGenerateExistingButEmpty(): void
	{
		$page = $this->app->page('page-b');
		$page->version()->save(['uuid' => '']);

		$uuid = $page->uuid();
		$this->assertSame(16, strlen($uuid->id()));
		$this->assertSame($uuid->id(), $page->content()->get('uuid')->value());
	}

	public static function movedDirectoryProvider(): array
	{
		return [
			'draft'   => ['_drafts/test'],
			'listed'  => ['1_test'],
			'renamed' => ['renamed'],
		];
	}

	#[DataProvider('movedDirectoryProvider')]
	public function testIdGenerateForMovedPage(string $dirname): void
	{
		$content = static::TMP . '/content';

		F::write($content . '/test/default.txt', 'Title: Test');

		$app  = new App(['roots' => ['index' => static::TMP]]);
		$page = $app->page('test');

		// simulate a parallel request that moves the page directory
		Dir::make($content . '/_drafts');
		rename($content . '/test', $content . '/' . $dirname);

		try {
			$page->uuid()->id();
			$this->fail('The UUID must not be generated');
		} catch (NotFoundException $e) {
			$this->assertSame('error.page.notFound', $e->getKey());
		}

		$this->assertDirectoryDoesNotExist($content . '/test');
		$this->assertSame(
			'Title: Test',
			F::read($content . '/' . $dirname . '/default.txt')
		);
	}

	public function testIdWithZero(): void
	{
		$uuid = new PageUuid('page://0');
		$this->assertSame('0', $uuid->id());
	}

	public function testIndex(): void
	{
		$index = PageUuid::index();
		$this->assertInstanceOf(Generator::class, $index);
		$this->assertIsPage($index->current());
		$this->assertSame(3, iterator_count($index));
	}

	public static function multilangProvider(): array
	{
		return [
			['en', 'Foo'],
			['de', 'Bar'],
		];
	}

	#[DataProvider('multilangProvider')]
	public function testMultilang(string $language, string $title): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'urls' => [
				'index' => 'https://getkirby.com'
			],
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'en',
					'default' => true,
				],
				[
					'code'    => 'de',
				]
			],
			'site' => [
				'children' => [
					[
						'slug' => 'foo',
						'translations' => [
							[
								'code' => 'en',
								'content' => [
									'title' => 'Foo',
								]
							],
							[
								'code' => 'de',
								'content' => [
									'title' => 'Bar',
								]
							],
						]
					]
				]
			]
		]);

		$page = $app->call($language . '/foo');

		// the title should be translated properly
		$this->assertSame($title, $page->title()->value());

		// the uuid should have been created
		$this->assertSame(16, strlen($page->uuid()->id()));

		// the uuid must match between languages
		$this->assertTrue($page->content('en')->get('uuid')->value() === $page->content('de')->get('uuid')->value());

		// the translation for the default language must be updated
		$this->assertSame($page->translation('en')->content()['uuid'], $page->uuid()->id());

		// the translation for the secondary language must inherit the UUID
		$this->assertSame($page->translation('de')->content()['uuid'], $page->uuid()->id());

		// the uuid must be stored in the primary language file
		$this->assertSame($page->version()->read('en')['uuid'], $page->uuid()->id());

		// the secondary language must not have the uuid in the content file
		$this->assertNull($page->version()->read('de')['uuid'] ?? null);

		$this->assertStringStartsWith('https://getkirby.com/' . $language . '/@/page/', $page->uuid()->toPermalink());
	}

	public function testPopulateRecursiveIncludesDrafts(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'    => 'parent',
						'content' => ['uuid' => 'my-parent'],
						'drafts'  => [
							[
								'slug'    => 'draft',
								'content' => ['uuid' => 'my-draft']
							]
						]
					]
				]
			]
		]);

		$parent = $app->page('parent');
		$draft  = $parent->drafts()->first();

		$this->assertFalse($draft->uuid()->isCached());

		$parent->uuid()->populate(recursive: true);

		$this->assertTrue($parent->uuid()->isCached());
		$this->assertTrue($draft->uuid()->isCached());
	}

	public function testRetrieveId(): void
	{
		$page = $this->app->page('page-a');
		$this->assertSame('my-page', ModelUuid::retrieveId($page));
	}

	public function testToPermalink(): void
	{
		$page = $this->app->page('page-a');
		$url  = 'https://getkirby.com/@/page/my-page';
		$this->assertSame($url, $page->uuid()->toPermalink());
	}

	public function testUrlWithLanguageWithCustomUrl(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'urls' => [
				'index' => 'https://getkirby.com'
			],
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'en',
					'default' => true,
					'url'     => '/'
				],
				[
					'code'    => 'de',
				]
			],
			'site' => [
				'children' => [
					['slug' => 'foo', 'content' => ['uuid' => 'my-page']]
				]
			]
		]);

		$page = $app->page('foo');
		$url  = 'https://getkirby.com/@/page/my-page';
		$this->assertSame($url, $page->uuid()->toPermalink());
	}
}
