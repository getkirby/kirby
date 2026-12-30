<?php

namespace Kirby\Cms;

use Kirby\Exception\AbilityException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Page::class)]
class PageChangeSortTest extends ModelTestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Cms.PageChangeSort';

	public function site(): Site
	{
		return $this->app->site();
	}

	public static function sortProvider(): array
	{
		return [
			['a', 2, 'b,a,c,d'],
			['b', 4, 'a,c,d,b'],
			['d', 1, 'd,a,b,c'],
		];
	}

	#[DataProvider('sortProvider')]
	public function testChangeSort(
		string $id,
		int $position,
		string $expected
	): void {
		Page::create([
			'slug' => 'a',
			'num'  => 1,
		]);

		Page::create([
			'slug' => 'b',
			'num'  => 2,
		]);

		Page::create([
			'slug' => 'c',
			'num'  => 3,
		]);

		Page::create([
			'slug' => 'd',
			'num'  => 4,
		]);

		$site = $this->site();
		$site->find($id)->changeSort($position);

		$this->assertSame($expected, implode(',', $site->children()->keys()));
	}

	public function testChangeSortDateBased(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/datebased' => ['title' => 'DateBased', 'num' => 'date'],
				'pages/zerobased' => ['title' => 'ZeroBased', 'num' => 'zero'],
			]
		]);
		$this->app->impersonate('kirby');

		Page::create(['slug' => 'a', 'num' => 1]);
		Page::create(['slug' => 'b', 'num' => 2]);

		Page::create([
			'slug'     => 'c',
			'num'      => 20180104,
			'template' => 'datebased',
			'content'  => ['date' => '2018-01-04']
		]);

		Page::create(['slug' => 'd', 'num' => 4]);

		Page::create([
			'slug'     => 'e',
			'num'      => 0,
			'template' => 'zerobased',
		]);

		$site = $this->site();
		$site->find('b')->changeSort(3);

		$this->assertSame(1, $site->find('a')->num());
		$this->assertSame(2, $site->find('d')->num());
		$this->assertSame(3, $site->find('b')->num());

		$this->assertSame(20180104, $site->find('c')->num());
		$this->assertSame(0, $site->find('e')->num());
	}

	public function testChangeSortForNumericSlugs(): void
	{
		Page::create(['slug' => '01', 'num' => 1]);
		Page::create(['slug' => 'a', 'num' => 2]);
		Page::create(['slug' => '1', 'num' => 3]);

		// load the pages from disk
		$this->app = $this->app->clone();
		$this->app->impersonate('kirby');

		$this->site()->find('1')->changeSort(1);

		$root = $this->app->root('content');
		$this->assertDirectoryExists($root . '/1_1');
		$this->assertDirectoryExists($root . '/2_01');
		$this->assertDirectoryExists($root . '/3_a');
	}

	public function testChangeSortForTheErrorPage(): void
	{
		$page = Page::create([
			'slug' => 'error',
		]);

		$this->expectException(AbilityException::class);
		$this->expectExceptionMessage('The status of the error page cannot be changed');

		$page->changeSort(1);
	}

	public function testFreshPageRemainsWritableAfterChangeSort(): void
	{
		Page::create([
			'slug' => 'a',
			'num'  => 1,
		]);

		Page::create([
			'slug' => 'b',
			'num'  => 2,
		]);

		Page::create([
			'slug' => 'c',
			'num'  => 3,
		]);

		$page = $this->site()->find('b')->changeSort(3);
		$page = $page->update([
			'headline' => 'Sorted'
		]);

		$this->assertSame('Sorted', $page->headline()->value());
		$this->assertSame(3, $page->num());
		$this->assertDirectoryExists(static::TMP . '/content/3_b');
		$this->assertFileExists(static::TMP . '/content/3_b/default.txt');
	}

	public function testMassSorting(): void
	{
		foreach ($chars = range('a', 'd') as $slug) {
			$page = Page::create([
				'slug' => $slug
			]);

			$page = $page->changeStatus('unlisted');

			$this->assertTrue($page->exists());
			$this->assertNull($page->num());
		}

		$this->assertSame(
			$chars,
			$this->site()->children()->keys()
		);

		foreach ($this->site()->children()->flip()->values() as $index => $page) {
			$page = $page->changeSort($index + 1);
		}

		$this->assertSame(
			array_reverse($chars),
			$this->site()->children()->keys()
		);

		$this->assertDirectoryExists(static::TMP . '/content/4_a');
		$this->assertDirectoryExists(static::TMP . '/content/3_b');
		$this->assertDirectoryExists(static::TMP . '/content/2_c');
		$this->assertDirectoryExists(static::TMP . '/content/1_d');
	}
}
