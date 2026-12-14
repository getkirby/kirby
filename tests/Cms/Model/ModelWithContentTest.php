<?php

namespace Kirby\Cms;

use Closure;
use Kirby\Blueprint\Blueprint;
use Kirby\Content\Lock;
use Kirby\Content\PlainTextStorage;
use Kirby\Content\Version;
use Kirby\Content\VersionId;
use Kirby\Content\Versions;
use Kirby\Exception\NotFoundException;
use Kirby\Guards\ModelGuards;
use Kirby\Guards\PageGuards;
use Kirby\Panel\Page as PanelPage;
use Kirby\Toolkit\HtmlString;
use Kirby\Uuid\PageUuid;
use Kirby\Uuid\SiteUuid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

class ExtendedModelWithContent extends ModelWithContent
{
	public function apiUrl(bool $relative = false): string
	{
		return 'test';
	}

	public function blueprint(): Blueprint
	{
		return new Blueprint([]);
	}

	protected function commit(
		string $action,
		array $arguments,
		Closure $callback
	): mixed {
		// nothing to commit in the test
	}

	public function guards(): ModelGuards
	{
		return new PageGuards(
			model: new Page(['slug' => 'test']),
			user: User::ensure()
		);
	}

	public function panel(): PanelPage
	{
		return new PanelPage($this);
	}

	public function permissions(): ModelPermissions
	{
		return new ModelPermissions($this);
	}

	public function root(): string|null
	{
		return '/tmp';
	}
}

class BrokenModelWithContent extends ExtendedModelWithContent
{
	public function root(): string|null
	{
		return null;
	}
}

class BlueprintsModelWithContent extends ExtendedModelWithContent
{
	public function __construct(
		protected ModelWithContent $testModel
	) {
	}

	public function blueprint(): Blueprint
	{
		return new Blueprint([
			'model'  => $this->testModel,
			'name'   => 'model',
			'title'  => 'Model',
			'columns' => [
				[
					'fields' => [
						'pages' => [
							'name' => 'pages',
							'type' => 'pagelist',
							'parent' => 'site',
							'blueprints' => [
								'foo',
								'bar',
							]
						],
						'menu' => [
							'name' => 'menu',
							'type' => 'pagelist',
							'parent' => 'site',
							'blueprints' => [
								'home',
								'default',
							]
						]
					]
				]
			]
		]);
	}

	public function blueprintsCache(): array|null
	{
		return $this->blueprints;
	}
}

#[CoversClass(ModelWithContent::class)]
class ModelWithContentTest extends TestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Cms.ModelWithContent';

	public static function modelsProvider(): array
	{
		$app = new App([
			'site' => [
				'children' => [
					[
						'slug'  => 'foo',
						'files' => [
							['filename' => 'a.jpg'],
							['filename' => 'b.jpg']
						]
					]
				],
				'files' => [
					['filename' => 'c.jpg']
				]
			],
			'users' => [
				[
					'email' => 'test@getkirby.com'
				]
			]
		]);

		return [
			[$app->site()],
			[$app->page('foo')],
			[$app->site()->files()->first()],
			[$app->user('test@getkirby.com')]
		];
	}

	#[DataProvider('modelsProvider')]
	public function testBlueprints(ModelWithContent $model): void
	{
		$model = new BlueprintsModelWithContent($model);

		$expected = [
			[
				'name' => 'foo',
				'title' => 'Foo'
			],
			[
				'name' => 'bar',
				'title' => 'Bar'
			],
			[
				'name' => 'home',
				'title' => 'Home'
			],
			[
				'name' => 'default',
				'title' => 'Page'
			]
		];

		$this->assertSame($expected, $model->blueprints());

		$this->assertSame([
			[
				'name' => 'home',
				'title' => 'Home'
			],
			[
				'name' => 'default',
				'title' => 'Page'
			]
		], $model->blueprints('menu'));

		// non-existing field
		$this->assertSame([], $model->blueprints('foo'));
	}

	public function testBlueprintsWithInvalidBlueprint(): void
	{
		new App([
			'blueprints' => [
				'pages/broken' => [
					'title'  => 'Not used',
					// a scalar instead of a list of fields
					// breaks the blueprint
					'fields' => 'text'
				]
			]
		]);

		$site = new Site([
			'blueprint' => [
				'fields' => [
					'pages' => [
						'type'       => 'pagelist',
						'blueprints' => ['broken']
					]
				]
			]
		]);

		// a blueprint that cannot be created still
		// needs an entry, based on its name
		$this->assertSame([
			['name' => 'broken', 'title' => 'Broken']
		], $site->blueprints());
	}

	public function testContentForInvalidTranslation(): void
	{
		$app = new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'options' => [
				'languages' => true
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'foo',
					]
				],
			],
			'languages' => [
				[
					'code' => 'en',
					'default' => true
				],
				[
					'code' => 'de',
				]
			]
		]);

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessageIs('Invalid language: fr');

		$app->page('foo')->content('fr');
	}

	public function testContentUpdate(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'site' => [
				'children' => [
					[
						'slug' => 'foo',
					]
				],
			]
		]);

		$page = $app->page('foo');

		// update the content of the current language
		$this->assertNull($page->content()->get('title')->value());

		$page->version()->save(['title' => 'Test']);

		$this->assertSame('Test', $page->content()->get('title')->value());
	}

	public function testContentUpdateWithMultipleLanguages(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'options' => [
				'languages' => true
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'foo',
					]
				],
			],
			'languages' => [
				[
					'code' => 'en',
					'default' => true
				],
				[
					'code' => 'de',
				]
			]
		]);

		$page = $app->page('foo');

		// update the content of the current language
		$this->assertNull($page->content()->get('title')->value());

		$page->version()->save(['title' => 'Test']);

		$this->assertSame('Test', $page->content()->get('title')->value());
	}

	public function testContentWithChanges(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'foo',
					]
				],
			]
		]);

		$page = $app->page('foo');

		// create the latest version
		$page->version('latest')->save([
			'title' => 'Original Title'
		]);

		$this->assertSame('Original Title', $page->content()->title()->value());

		// create some changes
		$page->version('changes')->save([
			'title' => 'Changed Title'
		]);

		VersionId::$render = VersionId::changes();

		$this->assertSame('Changed Title', $page->content()->title()->value());

		VersionId::$render = null;

		$this->assertSame('Original Title', $page->content()->title()->value());
	}

	public function testContentWithMissingChanges(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'foo',
					]
				],
			]
		]);

		$page = $app->page('foo');

		$page->version('latest')->save([
			'title' => 'Original Title'
		]);

		VersionId::$render = VersionId::changes();

		// falls back to the latest version
		$this->assertSame('Original Title', $page->content()->title()->value());

		VersionId::$render = null;
	}

	public function testContentWithoutExistsCheck(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'foo',
					]
				],
			]
		]);

		$page    = $app->page('foo');
		$storage = new class ($page) extends PlainTextStorage {
			public int $checks = 0;

			public function exists(VersionId $versionId, Language $language): bool
			{
				$this->checks++;
				return parent::exists($versionId, $language);
			}
		};

		$page->changeStorage($storage);
		$page->version('latest')->save([
			'title' => 'Title'
		]);

		$this->assertSame('Title', $page->content()->title()->value());

		// cached content is served without checking the disk again
		$storage->checks = 0;

		$this->assertSame('Title', $page->content()->title()->value());
		$this->assertSame('Title', $page->title()->value());
		$this->assertSame(0, $storage->checks);
	}

	public function testCreateContent(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'blueprints' => [
				'pages/test' => [
					'fields' => [
						'categories' => [
							'type'    => 'checkboxes',
							'options' => ['a', 'b', 'c']
						]
					]
				]
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'foo',
						'template' => 'test'
					]
				],
			]
		]);

		$page = $app->page('foo');

		// the array must be converted by the save handler of the field
		$this->assertSame(
			['categories' => 'a, b'],
			$page->createContent(['categories' => ['a', 'b']])
		);

		// values without a matching field are passed through
		$this->assertSame(
			['categories' => 'a', 'custom' => 'value'],
			$page->createContent(['categories' => ['a'], 'custom' => 'value'])
		);
	}

	public function testCreateContentWithDefaults(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'blueprints' => [
				'pages/test' => [
					'fields' => [
						'categories' => [
							'type'    => 'checkboxes',
							'default' => 'a, b',
							'options' => ['a', 'b', 'c']
						],
						'text' => [
							'type' => 'text'
						]
					]
				]
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'foo',
						'template' => 'test'
					]
				],
			]
		]);

		$page = $app->page('foo');

		$this->assertSame(
			['categories' => 'a, b', 'text' => ''],
			$page->createContent()
		);

		// the given content overwrites the defaults
		$this->assertSame(
			['categories' => 'c', 'text' => ''],
			$page->createContent(['categories' => ['c']])
		);
	}

	public function testCreateTranslations(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'blueprints' => [
				'pages/test' => [
					'fields' => [
						'categories' => [
							'type'    => 'checkboxes',
							'options' => ['a', 'b', 'c']
						],
						'text' => [
							'type' => 'text'
						]
					]
				]
			],
			'languages' => [
				[
					'code'    => 'en',
					'default' => true
				],
				[
					'code' => 'de'
				]
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'foo',
						'template' => 'test'
					]
				],
			]
		]);

		$page = $app->page('foo');

		$this->assertNull($page->createTranslations());

		$translations = $page->createTranslations([
			[
				'code'    => 'en',
				'content' => ['categories' => ['a', 'b'], 'custom' => 'value']
			],
			[
				'code'    => 'de',
				'content' => ['categories' => ['c']]
			]
		]);

		// the values must be converted by the save handler of the
		// field, while values without a matching field are passed
		// through and missing fields are not added
		$this->assertSame([
			[
				'code'    => 'en',
				'content' => ['categories' => 'a, b', 'custom' => 'value']
			],
			[
				'code'    => 'de',
				'content' => ['categories' => 'c']
			]
		], $translations);
	}

	public function testIncrement(): void
	{
		$app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'site' => [
				'children' => [
					[
						'slug'    => 'foo',
						'content' => ['count' => 5]
					]
				],
			]
		]);

		$app->impersonate('kirby');

		$page = $app->page('foo');

		$this->assertSame(6, $page->increment('count')->content()->get('count')->toInt());
		$this->assertSame(7, $page->increment('count', 2)->content()->get('count')->toInt());
		$this->assertSame(6, $page->increment('count', 2, 6)->content()->get('count')->toInt());
		$this->assertSame(0, $page->increment('count', 1, 0)->content()->get('count')->toInt());
	}

	#[DataProvider('modelsProvider')]
	public function testIsValid(ModelWithContent $model): void
	{
		$this->assertTrue($model->isValid());
	}

	#[DataProvider('modelsProvider')]
	public function testIsValidWithErrors(ModelWithContent $model): void
	{
		// we can only test this with a real model
		$model = $model->clone([
			'blueprint' => [
				'fields' => [
					'test' => [
						'required' => true,
						'type' => 'text'
					]
				]
			]
		]);

		$this->assertFalse($model->isValid());
	}

	public function testKirby(): void
	{
		$kirby = new App();
		$model = new Page([
			'slug'  => 'foo',
			'kirby' => $kirby
		]);
		$this->assertSame($kirby, $model->kirby());
	}

	public function testLock(): void
	{
		$page = new Page(['slug' => 'foo']);
		$lock = $page->lock();

		$this->assertInstanceOf(Lock::class, $lock);
		$this->assertFalse($lock->isLocked());
		$this->assertNull($lock->modified());
		$this->assertNull($lock->user());
	}

	#[DataProvider('modelsProvider')]
	public function testPurge(ModelWithContent $model): void
	{
		$model = new BlueprintsModelWithContent($model);

		$this->assertNull($model->blueprintsCache());

		$expected = [
			[
				'name' => 'foo',
				'title' => 'Foo'
			],
			[
				'name' => 'bar',
				'title' => 'Bar'
			],
			[
				'name' => 'home',
				'title' => 'Home'
			],
			[
				'name' => 'default',
				'title' => 'Page'
			]
		];

		// fill the cache
		$model->blueprints();

		$this->assertSame($expected, $model->blueprintsCache());

		$model->purge();

		$this->assertNull($model->blueprintsCache());
	}

	public function testSite(): void
	{
		$site  = new Site();
		$model = new Page([
			'slug' => 'foo',
			'site' => $site
		]);
		$this->assertIsSite($site, $model->site());
	}

	public function testToSafeHtmlString(): void
	{
		$model  = new Page(['slug' => 'foo', 'content' => ['title' => 'value &']]);
		$result = $model->toSafeHtmlString('Hello {{ model.title }} {{ model.slug }}');

		// same escaping as toSafeString, but marked as trusted HTML
		$this->assertInstanceOf(HtmlString::class, $result);
		$this->assertSame('Hello value &amp; foo', (string)$result);
	}

	public function testToSafeString(): void
	{
		$model = new Page(['slug' => 'foo', 'content' => ['title' => 'value &']]);
		$this->assertSame('Hello value &amp; foo', $model->toSafeString('Hello {{ model.title }} {{ model.slug }}'));
		$this->assertSame('Hello value & foo', $model->toSafeString('Hello {< model.title >} {{ model.slug }}'));
	}

	public function testToSafeStringWithData(): void
	{
		$model = new Site();
		$this->assertSame(
			'Hello home in value &amp; value',
			$model->toSafeString('Hello {{ model.homePageId }} in {{ key }}', ['key' => 'value & value'])
		);
		$this->assertSame(
			'Hello home in value & value',
			$model->toSafeString('Hello {{ model.homePageId }} in {< key >}', ['key' => 'value & value'])
		);

		$model = new Page(['slug' => 'foo']);
		$this->assertSame(
			'Hello foo/home in value &amp; value',
			$model->toSafeString('Hello {{ model.slug }}/{{ site.homePageId }} in {{ key }}', ['key' => 'value & value'])
		);
		$this->assertSame(
			'Hello foo/home in value & value',
			$model->toSafeString('Hello {{ model.slug }}/{{ site.homePageId }} in {< key >}', ['key' => 'value & value'])
		);
	}

	public function testToSafeStringWithFallback(): void
	{
		$model = new Site();
		$this->assertSame('Hello ', $model->toSafeString('Hello {{ invalid }}', []));
		$this->assertSame('Hello world', $model->toSafeString('Hello {{ invalid }}', [], 'world'));
		$this->assertSame('Hello {{ invalid }}', $model->toSafeString('Hello {{ invalid }}', [], null));

		$model = new Page(['slug' => 'foo']);
		$this->assertSame('Hello foo/', $model->toSafeString('Hello {{ model.slug }}/{{ invalid }}', []));
		$this->assertSame('Hello foo/world', $model->toSafeString('Hello {{ model.slug }}/{{ invalid }}', [], 'world'));
		$this->assertSame('Hello foo/{{ invalid }}', $model->toSafeString('Hello {{ model.slug }}/{{ invalid }}', [], null));
	}

	public function testToString(): void
	{
		$model = new Site();
		$this->assertSame('Hello home', $model->toString('Hello {{ model.homePageId }}'));

		$model = new Page(['slug' => 'foo']);
		$this->assertSame('Hello foo/home', $model->toString('Hello {{ model.slug }}/{{ site.homePageId }}'));
	}

	public function testToStringWithData(): void
	{
		$model = new Site();
		$this->assertSame('Hello home in value', $model->toString('Hello {{ model.homePageId }} in {{ key }}', ['key' => 'value']));

		$model = new Page(['slug' => 'foo']);
		$this->assertSame(
			'Hello foo/home in value',
			$model->toString('Hello {{ model.slug }}/{{ site.homePageId }} in {{ key }}', ['key' => 'value'])
		);
	}

	public function testToStringWithFallback(): void
	{
		$model = new Site();
		$this->assertSame('Hello ', $model->toString('Hello {{ invalid }}', []));
		$this->assertSame('Hello world', $model->toString('Hello {{ invalid }}', [], 'world'));
		$this->assertSame('Hello {{ invalid }}', $model->toString('Hello {{ invalid }}', [], null));

		$model = new Page(['slug' => 'foo']);
		$this->assertSame('Hello foo/', $model->toString('Hello {{ model.slug }}/{{ invalid }}', []));
		$this->assertSame('Hello foo/world', $model->toString('Hello {{ model.slug }}/{{ invalid }}', [], 'world'));
		$this->assertSame('Hello foo/{{ invalid }}', $model->toString('Hello {{ model.slug }}/{{ invalid }}', [], null));
	}

	public function testToStringWithoutValue(): void
	{
		$model = new Site();
		$this->assertSame('', $model->toString());

		$model = new Page(['slug' => 'foo']);
		$this->assertSame('foo', $model->toString());
	}

	public function testTranslation(): void
	{
		$app = new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'options' => [
				'languages' => true
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'foo',
						'translations' => [
							[
								'code' => 'en',
								'content' => [
									'title' => 'English Title'
								]
							],
							[
								'code' => 'de',
								'content' => [
									'title' => 'Deutscher Titel'
								]
							]
						]
					]
				],
			],
			'languages' => [
				[
					'code' => 'en',
					'default' => true
				],
				[
					'code' => 'de',
				]
			]
		]);

		$app->setCurrentLanguage('de');

		$en = $app->page('foo')->translation('en');
		$this->assertSame('English Title', $en->content()['title']);

		$de = $app->page('foo')->translation('de');
		$this->assertSame('Deutscher Titel', $de->content()['title']);

		$default = $app->page('foo')->translation('default');
		$this->assertSame('English Title', $default->content()['title']);

		$current = $app->page('foo')->translation();
		$this->assertSame('Deutscher Titel', $current->content()['title']);
	}

	public function testTranslationWithInvalidLanguauge(): void
	{
		$app = new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'options' => [
				'languages' => true
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'foo',
					]
				],
			],
			'languages' => [
				[
					'code' => 'en',
					'default' => true
				],
				[
					'code' => 'de',
				]
			]
		]);

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessageIs('Invalid language: fr');

		$fr = $app->page('foo')->translation('fr');
	}

	public function testUuid(): void
	{
		$model = new Site();
		$this->assertInstanceOf(SiteUuid::class, $model->uuid());

		$model = new Page(['slug' => 'foo']);
		$this->assertInstanceOf(PageUuid::class, $model->uuid());
	}

	public function testVersion(): void
	{
		$model = new Site();
		$this->assertInstanceOf(Version::class, $model->version('latest'));
		$this->assertSame('latest', $model->version('latest')->id()->value());
		$this->assertSame('latest', $model->version(VersionId::latest())->id()->value());

		$model = new Page(['slug' => 'foo']);
		$this->assertInstanceOf(Version::class, $model->version('latest'));
		$this->assertSame('latest', $model->version('latest')->id()->value());
		$this->assertSame('latest', $model->version(VersionId::latest())->id()->value());
	}

	public function testVersionFallback(): void
	{
		$model = new Page(['slug' => 'foo']);
		$this->assertInstanceOf(Version::class, $model->version());
		$this->assertSame('latest', $model->version()->id()->value());
	}

	public function testVersions(): void
	{
		$model    = new Page(['slug' => 'test']);
		$versions = $model->versions();

		$this->assertInstanceOf(Versions::class, $versions);
		$this->assertCount(2, $versions);
	}
}
