<?php

namespace Kirby\Cms;

use Closure;
use Kirby\Exception\DuplicateException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use TypeError;

class NewDefaultPage extends Page
{
}

class NewParentPage extends Page
{
}

class NewUncreatablePage extends Page
{
	public static function create(array $props): static
	{
		return 'the model was used';
	}
}

#[CoversClass(Page::class)]
class PageCreateTest extends ModelTestCase
{
	public static function afterCreateHookRenameProvider(): array
	{
		return [
			[
				fn (Page $page) => $page->changeSlug('new'),
				'_drafts/new'
			],
			[
				fn (Page $page) => $page->changeSlug('new')->publish(),
				'new'
			],
			[
				fn (Page $page) => $page->update(['a' => 'A'])->changeSlug('new')->changeStatus('listed'),
				'1_new'
			],
		];
	}

	/**
	 * Renaming the page in page.create:after should return the renamed page.
	 */
	#[DataProvider('afterCreateHookRenameProvider')]
	public function testAfterCreateHookChangeSlug(Closure $rename, string $diruri): void
	{
		$app = $this->app->clone([
			'hooks' => [
				'page.create:after' => function (Page $page) use ($rename) {
					$rename($page);
				}
			]
		]);

		$app->impersonate('kirby');

		$page = Page::create(['slug' => 'test']);

		$this->assertSame('new', $page->slug());
		$this->assertSame($diruri, $page->diruri());
		$this->assertTrue($page->exists());
		$this->assertSame($app->site()->findPageOrDraft('new'), $page);
	}

	/**
	 * Renaming the page in page.create:after should pass the renamed page to the next hook.
	 */
	public function testAfterCreateHookChangeSlugWithMultipleHooks(): void
	{
		$app = $this->app->clone([
			'hooks' => [
				'page.create:after' => [
					function (Page $page) {
						$page->changeSlug('new');
					},
					function (Page $page) {
						$page->update(['headline' => 'Test']);
					}
				]
			]
		]);

		$app->impersonate('kirby');

		$page = Page::create(['slug' => 'test']);

		$this->assertSame('new', $page->slug());
		$this->assertSame('Test', $page->headline()->value());
		$this->assertSame(['new'], Dir::dirs(static::tmp() . '/content/_drafts'));
	}

	/**
	 * Renaming the page in page.create:after should not break the listing.
	 */
	public function testAfterCreateHookChangeSlugWithNum(): void
	{
		$app = $this->app->clone([
			'hooks' => [
				'page.create:after' => function (Page $page) {
					$page->changeSlug('new');
				}
			]
		]);

		$app->impersonate('kirby');

		$page = Page::create(['slug' => 'test', 'num' => 1]);

		$this->assertSame('1_new', $page->diruri());
		$this->assertTrue($page->exists());
		$this->assertSame(['1_new'], Dir::dirs(static::tmp() . '/content'));
	}

	/**
	 * Changing status in page.create:after should not recreate the draft.
	 */
	public function testAfterCreateHookChangeStatusDoesNotDuplicateDraft(): void
	{
		$app = $this->app->clone([
			'hooks' => [
				'page.create:after' => function (Page $page): void {
					$page->changeStatus('listed');
				}
			]
		]);

		$app->impersonate('kirby');

		Page::create(['slug' => 'test']);

		// the draft directory must not be recreated after being moved by publish()
		$this->assertDirectoryDoesNotExist(static::tmp() . '/content/_drafts/test');

		// exactly one page should exist — no duplicate
		$this->assertCount(1, $app->site()->childrenAndDrafts());
		$this->assertCount(0, $app->site()->drafts());
		$this->assertCount(1, $app->site()->children());
	}

	/**
	 * Changing status in page.create:after should keep UUID cache valid.
	 */
	public function testAfterCreateHookChangeStatusKeepsUuidCacheValid(): void
	{
		$uuidWasCachedInAfterHook = false;

		$app = $this->app->clone([
			'hooks' => [
				'page.create:after' => function (Page $page) use (&$uuidWasCachedInAfterHook): void {
					$uuidWasCachedInAfterHook = $page->uuid()->isCached();
					$page->changeStatus('listed');
				}
			]
		]);

		$app->impersonate('kirby');

		Page::create(['slug' => 'test']);

		$this->assertTrue($uuidWasCachedInAfterHook);

		// get the actual listed page
		$page = $app->site()->children()->first();

		// UUID cache must be populated with the listed page's UUID
		$this->assertTrue($page->uuid()->isCached());

		// resolving the cached UUID must return the same page
		$this->assertSame($page->id(), $page->uuid()->model()->id());
	}

	/**
	 * Changing status in page.create:after should return the changed page.
	 */
	public function testAfterCreateHookChangeStatusReturnsChangedPage(): void
	{
		$app = $this->app->clone([
			'hooks' => [
				'page.create:after' => function (Page $page) {
					$page->changeStatus('listed');
				}
			]
		]);

		$app->impersonate('kirby');

		$page = Page::create(['slug' => 'test']);

		$this->assertTrue($page->isListed());
		$this->assertTrue($page->exists());
		$this->assertSame($app->site()->children()->first(), $page);
	}

	/**
	 * Changing status in page.create:after should pass the changed page to the next hook.
	 */
	public function testAfterCreateHookChangeStatusWithMultipleHooks(): void
	{
		$app = $this->app->clone([
			'hooks' => [
				'page.create:after' => [
					function (Page $page) {
						$page->changeStatus('listed');
					},
					function (Page $page) {
						$page->update(['headline' => 'Test']);
					}
				]
			]
		]);

		$app->impersonate('kirby');

		$page = Page::create(['slug' => 'test']);

		$this->assertTrue($page->isListed());
		$this->assertSame('Test', $page->headline()->value());
		$this->assertSame(['1_test'], Dir::dirs(static::tmp() . '/content'));
	}

	public static function afterCreateHookStatusProvider(): array
	{
		return [
			['listed'],
			['unlisted'],
		];
	}

	/**
	 * Changing status in page.create:after should not break the sorting.
	 */
	#[DataProvider('afterCreateHookStatusProvider')]
	public function testAfterCreateHookChangeStatusWithNum(string $status): void
	{
		$app = $this->app->clone([
			'hooks' => [
				'page.create:after' => function (Page $page) use ($status) {
					$page->changeStatus($status);
				}
			]
		]);

		$app->impersonate('kirby');

		foreach (['a', 'b', 'c'] as $slug) {
			Page::create(['slug' => $slug, 'num' => 1]);
		}

		$children = $app->site()->children();

		$this->assertSame(['c', 'b', 'a'], $children->keys());
		$this->assertSame([1, 2, 3], $children->pluck('num'));
		$this->assertSame(['1_c', '2_b', '3_a'], Dir::dirs(static::tmp() . '/content'));
	}

	public function testCreateChild(): void
	{
		Dir::make($this->app->root('content'));

		$mother = Page::create([
			'slug' => 'mother'
		]);

		$child = $mother->createChild([
			'slug'     => 'child',
			'template' => 'the-template'
		]);

		$this->assertTrue($child->exists());
		$this->assertSame('the-template', $child->intendedTemplate()->name());
		$this->assertSame('child', $child->slug());
		$this->assertSame('mother/child', $child->id());
		$this->assertTrue($mother->drafts()->has($child->id()));
	}

	public function testCreateChildWithCustomModel(): void
	{
		Page::$models['uncreatable-page'] = NewUncreatablePage::class;

		$mother = Page::create([
			'slug' => 'mother'
		]);

		try {
			$mother->createChild([
				'slug'     => 'child',
				'template' => 'uncreatable-page'
			]);
		} catch (TypeError) {
		}

		$this->assertTrue($mother->drafts()->isEmpty());
	}

	public function testCreateChildWithPathTraversalTemplate(): void
	{
		Dir::make($this->app->root('content'));

		$mother = Page::create([
			'slug' => 'mother'
		]);

		// a malicious template name must not escape the page folder
		$child = $mother->createChild([
			'slug'     => 'child',
			'template' => '../../other/default'
		]);

		$this->assertSame('other-default', $child->intendedTemplate()->name());
		$this->assertSame(
			$child->root() . '/other-default.txt',
			$child->version()->contentFile('default')
		);
	}

	public function testCreateChildWithSectionOfSameName(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/stats' => [
					'title'    => 'Stats',
					'sections' => [
						'views' => [
							'type' => 'info',
							'text' => '{{ page.views }}'
						]
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$mother = Page::create([
			'slug' => 'mother'
		]);

		$child = $mother->createChild([
			'slug'     => 'child',
			'template' => 'stats',
			'content'  => ['views' => '1234']
		]);

		$this->assertSame('1234', $child->views()->value());
	}

	public function testCreateChildWithTemplateWithDot(): void
	{
		Dir::make($this->app->root('content'));

		$mother = Page::create([
			'slug' => 'mother'
		]);

		// single dots are still allowed in template names
		$child = $mother->createChild([
			'slug'     => 'child',
			'template' => 'foo.bar'
		]);

		$this->assertSame('foo.bar', $child->intendedTemplate()->name());
	}

	public function testCreateDraft(): void
	{
		$site = $this->app->site();
		$page = Page::create([
			'slug' => 'new-page',
		]);

		$this->assertTrue($page->exists());
		$this->assertInstanceOf(Page::class, $page);
		$this->assertTrue($page->isDraft());
		$this->assertTrue($page->parentModel()->drafts()->has($page));
		$this->assertTrue($site->drafts()->has($page));
	}

	public function testCreateDraftWithDefaults(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'name'   => 'test',
					'fields' => [
						'a' => [
							'type'    => 'text',
							'default' => 'A'
						],
						'b' => [
							'type'    => 'textarea',
							'default' => 'B'
						],
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'     => 'new-page',
			'template' => 'test',
		]);

		$this->assertSame('A', $page->a()->value());
		$this->assertSame('B', $page->b()->value());
	}

	public function testCreateDraftWithDefaultsAndContent(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'name'   => 'test',
					'fields' => [
						'a' => [
							'type'    => 'text',
							'default' => 'A'
						],
						'b' => [
							'type'    => 'textarea',
							'default' => 'B'
						],
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$page = Page::create([
			'content'  => ['a' => 'Custom A'],
			'slug'     => 'new-page',
			'template' => 'test',
		]);

		$this->assertSame('Custom A', $page->a()->value());
		$this->assertSame('B', $page->b()->value());
	}

	public function testCreateDraftWithIncompleteContent(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'fields' => [
						'headline' => [
							'type'     => 'text',
							'required' => true
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug' => 'new-page',
		]);

		$this->assertTrue($page->exists());
		$this->assertTrue($page->isDraft());
	}

	/**
	 * @see https://github.com/getkirby/kirby/issues/8411
	 */
	public function testCreateDraftWithSaveHandlers(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'name'   => 'test',
					'fields' => [
						'categories' => [
							'type'    => 'checkboxes',
							'options' => ['one', 'two', 'three']
						]
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$page = Page::create([
			'content'  => ['categories' => ['one', 'two']],
			'slug'     => 'new-page',
			'template' => 'test',
		]);

		// the save handler of the field must be applied,
		// just like it would be in `$page->update()`
		$this->assertSame('one, two', $page->version()->read()['categories']);
		$this->assertSame(['one', 'two'], $page->categories()->split());
	}

	public function testCreateDuplicate(): void
	{
		$this->expectException(DuplicateException::class);

		$page = Page::create([
			'slug' => 'new-page',
		]);

		$page = Page::create([
			'slug' => 'new-page',
		]);
	}

	public function testCreateHooks(): void
	{
		$calls = 0;
		$phpunit = $this;

		$app = $this->app->clone([
			'hooks' => [
				'page.create:before' => function (Page $page, $input) use ($phpunit, &$calls): void {
					$phpunit->assertInstanceOf(Page::class, $page);
					$phpunit->assertSame('test', $input['slug']);
					$phpunit->assertSame('default', $input['model']);
					$phpunit->assertSame('default', $input['template']);
					$phpunit->assertTrue($input['isDraft']);
					$phpunit->assertArrayHasKey('uuid', $input['content']);
					$calls++;
				},
				'page.create:after' => function (Page $page) use ($phpunit, &$calls): void {
					$phpunit->assertInstanceOf(Page::class, $page);
					$phpunit->assertSame('test', $page->slug());
					$calls++;
				}
			]
		]);

		$app->impersonate('kirby');

		Page::create([
			'slug' => 'test',
		]);

		$this->assertSame(2, $calls);
	}

	public function testCreateListedPage(): void
	{
		$site = $this->app->site();
		$page = Page::create([
			'slug' => 'new-page',
			'num'  => 1
		]);

		$this->assertTrue($page->exists());
		$this->assertInstanceOf(Page::class, $page);
		$this->assertFalse($page->isDraft());
		$this->assertTrue($page->parentModel()->children()->has($page));
		$this->assertTrue($site->children()->has($page));
	}

	public function testCreateStripInjectedBlueprint(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				[
					'name'        => 'editor',
					'permissions' => [
						'pages' => [
							'create' => false,
						]
					]
				]
			],
			'user'  => 'editor@domain.com',
			'users' => [
				['email' => 'editor@domain.com', 'role' => 'editor']
			]
		]);

		$this->expectException(PermissionException::class);

		Page::create([
			'slug'      => 'new-page',
			'blueprint' => [
				'options' => [
					// would allow creation if respected, must be stripped
					'create' => true
				]
			]
		]);
	}

	public function testCreateStripInjectedChildrenAndDrafts(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'sections' => [
						'pages' => [
							'type'   => 'pages',
							'status' => 'all'
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		// existing content file that must not be touched
		$existing = static::tmp() . '/existing';
		Dir::make($existing);
		F::write(
			file: $existing . '/default.txt',
			content: 'Title: Existing'
		);

		$page = Page::create([
			'slug'     => 'new-page',
			'isDraft'  => false,
			// would write UUID content files to the injected
			// roots during the content validation if respected
			'children' => [
				[
					'slug' => 'child',
					'root' => static::tmp() . '/outside-child'
				],
				[
					'slug' => 'existing',
					'root' => $existing
				]
			],
			'drafts' => [
				[
					'slug' => 'draft',
					'root' => static::tmp() . '/outside-draft'
				]
			]
		]);

		$this->assertCount(0, $page->childrenAndDrafts());
		$this->assertDirectoryDoesNotExist(static::tmp() . '/outside-child');
		$this->assertDirectoryDoesNotExist(static::tmp() . '/outside-draft');
		$this->assertSame('Title: Existing', F::read($existing . '/default.txt'));
	}

	public function testCreateStripInjectedFiles(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'sections' => [
						'gallery' => [
							'type' => 'files',
							'min'  => 1
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The page has errors and cannot be published');

		// injected in-memory files must not count
		// towards the files section min validation
		Page::create([
			'slug'    => 'new-page',
			'isDraft' => false,
			'files'   => [
				['filename' => 'fake.jpg']
			]
		]);
	}

	public function testCreateStripInjectedModel(): void
	{
		$this->app = $this->app->clone([
			'pageModels' => [
				'parent' => NewParentPage::class,
			]
		]);

		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'     => 'test',
			'template' => 'default',
			// would use the model of another template if respected
			'model'    => 'parent'
		]);

		$this->assertSame(Page::class, $page::class);
		$this->assertSame('default', $page->intendedTemplate()->name());
	}

	public function testCreateStripInjectedRootAndDirname(): void
	{
		$page = Page::create([
			'slug'    => 'new-page',
			// would escape the content directory if respected
			'dirname' => '../escaped',
			'root'    => '/tmp/escaped'
		]);

		$this->assertSame('new-page', $page->dirname());
		$this->assertSame(
			static::tmp() . '/content/_drafts/new-page',
			$page->root()
		);
	}

	public function testCreateUnlistedPageDraftProp(): void
	{
		$site = $this->app->site();
		$page = Page::create([
			'slug'  => 'new-page',
			'draft' => false,
		]);

		$this->assertTrue($page->exists());
		$this->assertInstanceOf(Page::class, $page);
		$this->assertFalse($page->isDraft());
		$this->assertFalse($page->isListed());
		$this->assertTrue($page->parentModel()->children()->has($page));
		$this->assertTrue($site->children()->has($page));
	}

	public function testCreateUnlistedPageIsDraftProp(): void
	{
		$site = $this->app->site();
		$page = Page::create([
			'slug'    => 'new-page',
			'draft'   => true,
			'isDraft' => false,
		]);

		$this->assertTrue($page->exists());
		$this->assertInstanceOf(Page::class, $page);
		$this->assertFalse($page->isDraft());
		$this->assertFalse($page->isListed());
		$this->assertTrue($page->parentModel()->children()->has($page));
		$this->assertTrue($site->children()->has($page));
	}

	public function testCreateUnlistedPageWithCompleteContent(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'fields' => [
						'headline' => [
							'type'     => 'text',
							'required' => true
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$page = Page::create([
			'slug'    => 'new-page',
			'isDraft' => false,
			'content' => [
				'headline' => 'Headline'
			]
		]);

		$this->assertTrue($page->exists());
		$this->assertFalse($page->isDraft());
		$this->assertSame('Headline', $page->headline()->value());
	}

	public function testCreateUnlistedPageWithIncompleteContent(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'fields' => [
						'headline' => [
							'type'     => 'text',
							'required' => true
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The page has errors and cannot be published');

		Page::create([
			'slug'    => 'new-page',
			'isDraft' => false,
		]);
	}

	public function testCreateUnlistedPageWithIncompleteTranslation(): void
	{
		$this->setupMultiLanguage();

		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'fields' => [
						'headline' => [
							'type'     => 'text',
							'required' => true
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The page has errors and cannot be published');

		Page::create([
			'slug'         => 'new-page',
			'isDraft'      => false,
			'translations' => [
				[
					'code'    => 'en',
					'content' => [
						'headline' => 'Headline'
					]
				],
				[
					'code'    => 'de',
					'content' => [
						'headline' => ''
					]
				]
			]
		]);
	}

	public function testCreateWhenDefaultLanguageIsActive(): void
	{
		$this->setupMultiLanguage();
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'title'  => 'Default',
					'fields' => [
						'headline' => ['type' => 'text'],
						'text'     => ['type' => 'textarea'],
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$value = [
			'title'    => 'Test page',
			'headline' => 'A headline',
			'text'     => 'Any text'
		];

		Page::create([
			'slug'    => 'test',
			'content' => $value,
		]);

		$page = $this->app->page('test');

		$value['uuid'] = $page->content()->get('uuid')->value();

		$this->assertSame($value, $page->content('en')->toArray());
		$this->assertSame($value, $page->content('de')->toArray());
	}

	public function testCreateWhenSecondaryLanguageIsActive(): void
	{
		$this->setupMultiLanguage();
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'title'  => 'Default',
					'fields' => [
						'headline' => ['type' => 'text'],
						'text'     => ['type' => 'textarea'],
					]
				]
			]
		]);
		$this->app->impersonate('kirby');
		$this->app->setCurrentLanguage('de');

		$this->assertSame('de', $this->app->language()->code());

		$value = [
			'title'    => 'Test page',
			'headline' => 'A headline',
			'text'     => 'Any text'
		];

		Page::create([
			'slug'    => 'test',
			'content' => $value,
		]);

		$page = $this->app->page('test');

		$value['uuid'] = $page->content()->get('uuid')->value();

		$this->assertSame($value, $page->content('en')->toArray());
		$this->assertSame($value, $page->content('de')->toArray());
	}

	public function testCreateWhenSecondaryLanguageIsActiveAndThePageHasDefaultValues(): void
	{
		$this->setupMultiLanguage();
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'title'  => 'test',
					'fields' => [
						'headline' => ['type' => 'text',     'translate' => false, 'default' => 'A headline'],
						'text'     => ['type' => 'textarea', 'default' => 'Any text'],
					]
				]
			]
		]);
		$this->app->impersonate('kirby');
		$this->app->setCurrentLanguage('de');

		$this->assertSame('de', $this->app->language()->code());

		Page::create([
			'slug'    => 'test',
			'content' => ['title' => 'Test page'],
		]);

		$page = $this->app->page('test');

		$expected = [
			'title'    => 'Test page',
			'headline' => 'A headline',
			'text'     => 'Any text',
			'uuid'     =>  $page->content()->get('uuid')->value(),
		];

		$this->assertSame($expected, $page->content('en')->toArray());
		$this->assertSame($expected, $page->content('de')->toArray());
	}

	public function testCreateWhenSecondaryLanguageIsActiveAndThePageHasUntranslatableFields(): void
	{
		$this->setupMultiLanguage();
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'title'  => 'Default',
					'fields' => [
						'headline' => ['type' => 'text',     'translate' => false],
						'text'     => ['type' => 'textarea'],
					]
				]
			]
		]);
		$this->app->impersonate('kirby');
		$this->app->setCurrentLanguage('de');

		$this->assertSame('de', $this->app->language()->code());

		$value = [
			'title'    => 'Test page',
			'headline' => 'A headline',
			'text'     => 'Any text'
		];

		Page::create([
			'slug'    => 'test',
			'content' => $value,
		]);

		$page = $this->app->page('test');

		$value['uuid'] = $page->content()->get('uuid')->value();

		$this->assertSame($value, $page->content('en')->toArray());
		$this->assertSame($value, $page->content('de')->toArray());
	}

	/**
	 * Issue: https://github.com/getkirby/kirby/issues/7084
	 */
	public function testCreateWithCustomModel(): void
	{
		$this->setupSingleLanguage();

		$this->app = $this->app->clone([
			'pageModels' => [
				'default' => NewDefaultPage::class,
				'parent'  => NewParentPage::class,
			]
		]);

		$this->app->impersonate('kirby');

		$parent = $this->app->site()->createChild([
			'slug'     => 'parent',
			'template' => 'parent',
		]);

		$child = $parent->createChild([
			'slug'     => 'test',
			'parent'   => $parent,
		]);

		$this->assertInstanceOf(NewParentPage::class, $parent);
		$this->assertInstanceOf(NewDefaultPage::class, $child);
	}

	public function testCreateWithTranslations(): void
	{
		$this->setupMultiLanguage();

		$this->app->impersonate('kirby');

		Page::create([
			'slug' => 'test',
			'translations' => [
				[
					'code' => 'en',
					'content' => [
						'title' => 'Title EN',
					]
				],
				[
					'code' => 'de',
					'content' => [
						'title' => 'Title DE',
					]
				],
			],
		]);

		$page = $this->app->page('test');

		$this->assertSame('Title EN', $page->content('en')->title()->value());
		$this->assertSame('Title DE', $page->content('de')->title()->value());
	}

	public function testCreateWithTranslationsAndContent(): void
	{
		$this->setupMultiLanguage();

		$this->app->impersonate('kirby');

		Page::create([
			'slug' => 'test',
			'content' => [
				'title' => 'Title EN',
			],
			'translations' => [
				[
					'code' => 'de',
					'content' => [
						'title' => 'Title DE',
					]
				],
			],
		]);

		$page = $this->app->page('test');

		$this->assertSame('Title EN', $page->content('en')->title()->value());
		$this->assertSame('Title DE', $page->content('de')->title()->value());
	}

	/**
	 * @see https://github.com/getkirby/kirby/issues/8411
	 */
	public function testCreateWithTranslationsAndSaveHandlers(): void
	{
		$this->setupMultiLanguage();

		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'fields' => [
						'categories' => [
							'type'    => 'checkboxes',
							'options' => ['one', 'two', 'three']
						]
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		Page::create([
			'slug' => 'test',
			'translations' => [
				[
					'code' => 'en',
					'content' => [
						'title'      => 'Title EN',
						'categories' => ['one', 'two']
					]
				],
				[
					'code' => 'de',
					'content' => [
						'title'      => 'Title DE',
						'categories' => ['two', 'three']
					]
				],
			],
		]);

		$page = $this->app->page('test');

		// the save handler of the field must be applied
		// for every translation
		$this->assertSame('one, two', $page->version()->read('en')['categories']);
		$this->assertSame('two, three', $page->version()->read('de')['categories']);

		$this->assertSame(['one', 'two'], $page->content('en')->categories()->split());
		$this->assertSame(['two', 'three'], $page->content('de')->categories()->split());

		// fields that are not part of the translation
		// must not be added to it
		$this->assertSame(
			['title', 'categories'],
			array_keys($page->version()->read('de'))
		);
	}
}
