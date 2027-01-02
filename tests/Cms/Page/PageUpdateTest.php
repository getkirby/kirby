<?php

namespace Kirby\Cms;

use Kirby\Exception\LogicException;
use Kirby\Filesystem\Dir;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Page::class)]
class PageUpdateTest extends ModelTestCase
{
	public function assertCorrectlyUpdatedPage(
		Page $modified,
		Page $original,
		Pages $drafts,
		Pages $childrenAndDrafts
	): void {
		$this->assertSame('Test', $modified->headline()->value());

		// assert that the page status didn't change with the update
		$this->assertSame($original->status(), $modified->status());

		$this->assertSame($modified, $drafts->find('test'));
		$this->assertSame($modified, $childrenAndDrafts->find('test'));
	}

	public function testUpdateBeforeHookChangeSlug(): void
	{
		$this->app = $this->app->clone([
			'hooks' => [
				'page.update:before' => function (Page $page) {
					$page->changeSlug('new');
				}
			]
		]);

		$this->app->impersonate('kirby');

		$page = Page::create(['slug' => 'test']);
		$page = $page->update(['headline' => 'Test']);

		$this->assertSame('new', $page->slug());
		$this->assertSame('Test', $page->headline()->value());
		$this->assertSame(['new'], Dir::dirs(static::tmp() . '/content/_drafts'));
	}

	public function testUpdateFailsForStalePageAfterConcurrentMove(): void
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

		$stalePage = $this->app->site()->find('b')->clone();
		$freshPage = $this->app->site()->find('b');

		$this->assertSame(static::tmp() . '/content/2_b', $stalePage->root());

		$freshPage = $freshPage->changeSort(3);

		$this->assertSame(static::tmp() . '/content/3_b', $freshPage->root());
		$this->assertDirectoryExists(static::tmp() . '/content/3_b');
		$this->assertDirectoryDoesNotExist(static::tmp() . '/content/2_b');

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('The page was moved during a concurrent operation.');

		try {
			$stalePage->update(['headline' => 'Test']);
		} finally {
			$this->assertDirectoryDoesNotExist(static::tmp() . '/content/2_b');
			$this->assertDirectoryExists(static::tmp() . '/content/3_b');
			$this->assertFileDoesNotExist(static::tmp() . '/content/2_b/default.txt');
		}
	}

	public function testUpdateHookChangeStatus(): void
	{
		$this->app = $this->app->clone([
			'hooks' => [
				'page.update:after' => function (Page $newPage) {
					$newPage->changeStatus('listed');
				}
			]
		]);

		$this->app->impersonate('kirby');

		$page = Page::create(['slug' => 'test']);
		$page = $page->update(['headline' => 'First']);

		$this->assertTrue($page->isListed());
		$this->assertTrue($page->exists());

		$page = $page->update(['headline' => 'Second']);

		$this->assertSame('Second', $page->headline()->value());
		$this->assertSame(['1_test'], Dir::dirs(static::tmp() . '/content'));
	}

	public function testUpdateHooks(): void
	{
		$phpunit = $this;
		$calls = 0;

		$this->app = $this->app->clone([
			'hooks' => [
				'page.update:before' => function (Page $page, $values, $strings) use (&$calls, $phpunit): void {
					$calls++;
					// the value is not updated yet
					$phpunit->assertSame('foo', $page->category()->value());

					// parent collections are not updated yet
					$phpunit->assertSame('foo', $page->siblings()->pluck('category')[0]->toString());
					$phpunit->assertSame('bar', $page->siblings()->pluck('category')[1]->toString());
					$phpunit->assertSame('foo', $page->parent()->children()->pluck('category')[0]->toString());
					$phpunit->assertSame('bar', $page->parent()->children()->pluck('category')[1]->toString());
				},
				'page.update:after' => function (Page $newPage, Page $oldPage) use (&$calls, $phpunit): void {
					$calls++;
					// the value should now be updated
					$phpunit->assertSame('homer', $newPage->category()->value());

					// check if parent collections are updated
					$phpunit->assertSame('homer', $newPage->siblings()->pluck('category')[0]->toString());
					$phpunit->assertSame('bar', $newPage->siblings()->pluck('category')[1]->toString());
					$phpunit->assertSame('homer', $newPage->parent()->children()->pluck('category')[0]->toString());
					$phpunit->assertSame('bar', $newPage->parent()->children()->pluck('category')[1]->toString());
				}
			]
		]);

		$this->app->impersonate('kirby');

		$parent = Page::create([
			'slug'  => 'test',
			'draft' => false,
		]);

		$a = $parent->createChild([
			'slug'  => 'a',
			'draft' => false,
			'content' => [
				'category' => 'foo'
			]
		]);

		$b = $parent->createChild([
			'slug'  => 'b',
			'draft' => false,
			'content' => [
				'category' => 'bar'
			]
		]);

		$a->update(['category' => 'homer']);

		$this->assertSame(2, $calls);
	}

	public static function languageProvider(): array
	{
		return [
			[null],
			['en'],
			['de']
		];
	}

	#[DataProvider('languageProvider')]
	public function testUpdateInMultiLanguageMode($languageCode): void
	{
		$this->setupMultiLanguage();

		$this->app->impersonate('kirby');

		if ($languageCode !== null) {
			$this->app->setCurrentLanguage($languageCode);
		}

		$page = Page::create([
			'slug' => 'test'
		]);

		$this->assertNull($page->headline()->value());

		$drafts            = $this->app->site()->drafts();
		$childrenAndDrafts = $this->app->site()->childrenAndDrafts();
		$modified          = $page->update(['headline' => 'Test'], $languageCode);

		$this->assertCorrectlyUpdatedPage($modified, $page, $drafts, $childrenAndDrafts);
	}

	public function testUpdateInMultiLanguageModeWithMergedContent(): void
	{
		$this->setupMultiLanguage();

		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug' => 'test'
		]);

		$drafts            = $this->app->site()->drafts();
		$childrenAndDrafts = $this->app->site()->childrenAndDrafts();

		// add some content in both languages
		$page = $page->update([
			'a' => 'A (en)',
			'b' => 'B (en)'
		], 'en');

		$page = $page->update([
			'a' => 'A (de)',
			'b' => 'B (de)'
		], 'de');

		$this->assertSame('A (en)', $page->content('en')->a()->value());
		$this->assertSame('B (en)', $page->content('en')->b()->value());
		$this->assertSame('A (de)', $page->content('de')->a()->value());
		$this->assertSame('B (de)', $page->content('de')->b()->value());

		$this->assertSame($page, $drafts->find('test'));
		$this->assertSame($page, $childrenAndDrafts->find('test'));

		// update a single field in the primary language
		$page = $page->update([
			'b' => 'B modified (en)'
		], 'en');

		$this->assertSame('A (en)', $page->content('en')->a()->value());
		$this->assertSame('B modified (en)', $page->content('en')->b()->value());

		$this->assertSame($page, $drafts->find('test'));
		$this->assertSame($page, $childrenAndDrafts->find('test'));

		// update a single field in the secondary language
		$page = $page->update([
			'b' => 'B modified (de)'
		], 'de');

		$this->assertSame('A (de)', $page->content('de')->a()->value());
		$this->assertSame('B modified (de)', $page->content('de')->b()->value());

		$this->assertSame($page, $drafts->find('test'));
		$this->assertSame($page, $childrenAndDrafts->find('test'));
	}

	public function testUpdateInMultiLanguageModeWithSectionOfSameName(): void
	{
		$this->setupMultiLanguage();

		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'title'    => 'Test',
					'sections' => [
						'views' => [
							'type' => 'info',
							'text' => '{{ page.views }}'
						],
						'content' => [
							'type'   => 'fields',
							'fields' => [
								'text' => [
									'type' => 'text'
								]
							]
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'     => 'test',
			'template' => 'test'
		]);

		$page = $page->update(
			input: ['views' => '1234'],
			languageCode: 'en'
		);

		$page = $page->update(
			input: ['views' => '5678'],
			languageCode: 'de'
		);

		// updating another field in the primary language
		// must keep the values in both languages
		$page = $page->update(
			input: ['text' => 'Text (en)'],
			languageCode: 'en'
		);

		$this->assertSame('1234', $page->content('en')->views()->value());
		$this->assertSame('5678', $page->content('de')->views()->value());

		// updating another field in the secondary language
		// must keep the values in both languages
		$page = $page->update(
			input: ['text' => 'Text (de)'],
			languageCode: 'de'
		);

		$this->assertSame('1234', $page->content('en')->views()->value());
		$this->assertSame('5678', $page->content('de')->views()->value());
		$this->assertSame('Text (en)', $page->content('en')->text()->value());
		$this->assertSame('Text (de)', $page->content('de')->text()->value());
	}

	public function testUpdateInSingleLanguageMode(): void
	{
		$page = Page::create([
			'slug' => 'test'
		]);

		$this->assertNull($page->headline()->value());

		$drafts            = $this->app->site()->drafts();
		$childrenAndDrafts = $this->app->site()->childrenAndDrafts();
		$modified          = $page->update(['headline' => 'Test']);

		$this->assertCorrectlyUpdatedPage($modified, $page, $drafts, $childrenAndDrafts);
	}

	public function testUpdateWithArrayBasedPluginField(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'fields' => [
						'location' => ['type' => 'test-array-based'],
						'text'     => ['type' => 'text']
					]
				]
			],
			// array-based definitions have been removed in Kirby 6
			// and are replaced with an error field without a value
			'fields' => [
				'test-array-based' => [
					'props' => [
						'value' => fn (string|null $value = null) => $value
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'     => 'test',
			'template' => 'test',
			'content'  => ['location' => 'Neckargemünd']
		]);

		$this->assertSame('Neckargemünd', $page->location()->value());

		// updating another field must keep the value
		$modified = $page->update(['text' => 'Test']);

		$this->assertSame('Neckargemünd', $modified->location()->value());
		$this->assertSame('Test', $modified->text()->value());
	}

	public function testUpdateWithDateBasedNumbering(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => ['title' => 'Test', 'num' => 'date']
			]
		]);
		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'     => 'test',
			'template' => 'test',
			'content'  => ['date' => '2012-12-12']
		]);

		// publish the new page
		$page = $page->changeStatus('listed');

		$this->assertSame(20121212, $page->num());

		$modified = $page->update([
			'date' => '2016-11-21'
		]);

		$this->assertSame(20161121, $modified->num());
	}

	public function testUpdateWithEmptyNumberInSecondaryLanguage(): void
	{
		$this->setupMultiLanguage();

		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'fields' => [
						'number' => ['type' => 'number'],
						'range'  => ['type' => 'range']
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'     => 'test',
			'template' => 'test'
		]);

		$page = $page->update(['number' => 1, 'range' => 2], 'en');
		$page = $page->update(['number' => 3, 'range' => 4], 'de');
		$page = $page->update(['number' => '', 'range' => null], 'de');

		$this->assertSame('', $page->content('de')->number()->value());
		$this->assertSame('', $page->content('de')->range()->value());
	}

	public function testUpdateWithListFieldErrors(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'fields' => [
						'text'  => ['type' => 'text'],
						'pages' => ['type' => 'pagelist', 'min' => 1],
						'files' => ['type' => 'filelist', 'min' => 1]
					]
				]
			],
			'site' => [
				'children' => [
					['slug' => 'test', 'template' => 'test']
				]
			]
		]);

		$this->app->impersonate('kirby');

		$page = $this->app->page('test')->update(['text' => 'Test'], validate: true);

		$this->assertSame('Test', $page->text()->value());
		$this->assertArrayHasKey('pages', $page->errors());
		$this->assertArrayHasKey('files', $page->errors());
	}

	public function testUpdateWithNullValue(): void
	{
		$page = Page::create([
			'slug' => 'test',
		]);

		$updated = $page->update(['test' => 'Test']);

		$this->assertSame('Test', $updated->test()->value());

		// remove the test field
		$updated = $updated->update(['test' => null]);

		$this->assertNull($updated->test()->value());
	}

	public function testUpdateWithSectionBeforeFieldOfSameName(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'title'    => 'Test',
					'sections' => [
						'tags' => [
							'type' => 'info',
							'text' => '{{ page.tags }}'
						],
						'content' => [
							'type'   => 'fields',
							'fields' => [
								'tags' => [
									'type' => 'tags'
								],
								'text' => [
									'type' => 'text'
								]
							]
						]
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'     => 'test',
			'template' => 'test',
			'content'  => ['tags' => 'a, b']
		]);

		$this->assertSame('a, b', $page->tags()->value());

		$modified = $page->update(['text' => 'Test']);

		$this->assertSame('a, b', $modified->tags()->value());
		$this->assertSame('Test', $modified->text()->value());
	}

	public function testUpdateWithSectionOfSameName(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'title'    => 'Test',
					'sections' => [
						'views' => [
							'type' => 'info',
							'text' => '{{ page.views }}'
						],
						'content' => [
							'type'   => 'fields',
							'fields' => [
								'text' => [
									'type' => 'text'
								]
							]
						]
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'     => 'test',
			'template' => 'test',
			'content'  => ['views' => '1234']
		]);

		$this->assertSame('1234', $page->views()->value());

		// updating another field must keep the value
		$modified = $page->update(['text' => 'Test']);

		$this->assertSame('1234', $modified->views()->value());
		$this->assertSame('Test', $modified->text()->value());

		// the value can be updated directly
		$modified = $modified->update(['views' => '1235']);

		$this->assertSame('1235', $modified->views()->value());
	}
}
