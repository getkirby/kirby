<?php

namespace Kirby\Cms;

use Closure;
use Kirby\Data\Data;
use Kirby\Exception\DuplicateException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\F;
use Kirby\Filesystem\File as BaseFile;
use Kirby\Image\Image;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(File::class)]
class FileCreateTest extends ModelTestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/files';
	public const string TMP = KIRBY_TMP_DIR . '/Cms.FileCreate';

	protected function setUpBeforeHook(Closure $change, bool $return): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/a' => [
					'fields' => [
						'alt'     => ['type' => 'text'],
						'caption' => ['type' => 'text']
					]
				],
				'files/b' => [
					'fields' => [
						'alt'     => ['type' => 'text'],
						'caption' => ['type' => 'text']
					]
				],
				'pages/test' => [
					'fields' => [
						'a' => ['type' => 'filelist', 'blueprint' => 'a'],
						'b' => ['type' => 'filelist', 'blueprint' => 'b']
					]
				]
			],
			'hooks' => [
				'file.create:before' => function (File $file) use ($change, $return) {
					$file = $change($file);
					return $return ? $file : null;
				}
			]
		]);

		$this->app->impersonate('kirby');
	}

	public function testCreate(): void
	{
		$parent = new Page(['slug' => 'test']);
		$source = static::TMP . '/source.md';

		// create the dummy source
		F::write($source, '# Test');

		$result = File::create([
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent
		]);

		$this->assertFileExists($source);
		$this->assertFileExists($result->root());
		$this->assertFileExists($parent->root() . '/test.md');
		$this->assertInstanceOf(BaseFile::class, $result->asset());

		// make sure file received UUID right away
		$this->assertIsString($result->content()->get('uuid')->value());
	}

	public function testCreateDuplicate(): void
	{
		$parent = new Page(['slug' => 'test']);
		$sourceA = static::TMP . '/sourceA.md';
		$sourceB = static::TMP . '/sourceB.md';

		// create the dummy source
		F::write($sourceA, '# Test A');
		F::write($sourceB, '# Test B');

		$resultA = File::create([
			'filename' => 'test.md',
			'source'   => $sourceA,
			'parent'   => $parent
		]);

		// add some content for $resultA
		$resultA = $resultA->update([
			'a' => 'A'
		]);

		try {
			File::create([
				'filename' => 'test.md',
				'source'   => $sourceB,
				'parent'   => $parent
			]);
		} catch (DuplicateException $e) {
			$this->assertSame('A file with the name "test.md" already exists', $e->getMessage());
			$this->assertSame('A', $resultA->a()->value(), 'Content should be preserved');
		}
	}

	public function testCreateDuplicateWithIdenticalSource(): void
	{
		$parent = new Page(['slug' => 'test']);
		$source = static::TMP . '/source.md';

		// create the dummy source
		F::write($source, '# Test');

		$result = File::create([
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent
		]);

		$uuid = $result->content()->get('uuid')->value();

		$duplicate = File::create([
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent
		]);

		$this->assertSame($uuid, $duplicate->content()->get('uuid')->value());
	}

	public function testCreateHooks(): void
	{
		$parent  = new Page(['slug' => 'test']);
		$phpunit = $this;
		$before  = false;
		$after   = false;

		$this->app = $this->app->clone([
			'hooks' => [
				'file.create:before' => function (File $file, BaseFile $upload) use (&$before) {
					$before = true;
				},
				'file.create:after' => function (File $file) use (&$after, $phpunit) {
					$phpunit->assertTrue($file->siblings(true)->has($file));
					$phpunit->assertTrue($file->parent()->files()->has($file));
					$phpunit->assertSame('test.md', $file->filename());

					$after = true;
				}
			]
		]);

		$this->app->impersonate('kirby');

		// create the dummy source
		F::write($source = static::TMP . '/source.md', '# Test');

		$result = File::create([
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent
		]);

		$this->assertTrue($before);
		$this->assertTrue($after);
	}

	public function testCreateImage(): void
	{
		$parent = new Page(['slug' => 'test']);
		$source = static::FIXTURES . '/test.jpg';

		$result = File::create([
			'filename' => 'test.jpg',
			'source'   => $source,
			'parent'   => $parent
		]);

		$this->assertFileExists($result->root());
		$this->assertFileExists($parent->root() . '/test.jpg');
		$this->assertInstanceOf(Image::class, $result->asset());
	}

	public function testCreateImageAndManipulate(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/test' => [
					'name'   => 'test',
					'create' => [
						'width'  => 100,
						'height' => 100,
						'format' => 'webp',
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$parent = new Page(['slug' => 'test']);
		$source = static::FIXTURES . '/test.jpg';

		$result = File::create([
			'filename' => 'test.jpg',
			'source'   => $source,
			'parent'   => $parent,
			'template' => 'test',
		]);

		$this->assertFileExists($result->root());
		$this->assertFileExists($parent->root() . '/test.webp');
		$this->assertSame(100, $result->width());
		$this->assertSame(100, $result->height());
		$this->assertSame('webp', $result->extension());
		$this->assertSame('test.webp', $result->filename());
	}

	public function testCreateImageAndManipulateWithContent(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/test' => [
					'name'   => 'test',
					'create' => [
						'width'  => 100,
						'height' => 100,
						'format' => 'webp',
					],
					'fields' => [
						'a' => [
							'type'    => 'text',
							'default' => 'A'
						],
						'b' => [
							'type'    => 'text',
							'default' => 'B'
						],
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$parent = new Page(['slug' => 'test']);
		$source = static::FIXTURES . '/test.jpg';

		$result = File::create([
			'content'  => ['a' => 'Custom A'],
			'filename' => 'test.jpg',
			'source'   => $source,
			'parent'   => $parent,
			'template' => 'test',
		]);

		$this->assertSame('test.webp', $result->filename());
		$this->assertSame('Custom A', $result->a()->value());
		$this->assertSame('B', $result->b()->value());
	}

	public function testCreateManipulateNonImage(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/test' => [
					'name'   => 'test',
					'create' => [
						'width'  => 100,
						'height' => 100,
						'format' => 'webp',
					]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$parent = new Page(['slug' => 'test']);
		$source = static::FIXTURES . '/test.pdf';

		$result = File::create([
			'filename' => 'test.pdf',
			'source'   => $source,
			'parent'   => $parent,
			'template' => 'test',
		]);

		$this->assertFileEquals($source, $result->root());
	}

	public function testCreateMove(): void
	{
		$parent = new Page(['slug' => 'test']);
		$source = static::TMP . '/source.md';

		// create the dummy source
		F::write($source, '# Test');

		$result = File::create([
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent
		], true);

		$this->assertFileDoesNotExist($source);
		$this->assertFileExists($result->root());
		$this->assertFileExists($parent->root() . '/test.md');
		$this->assertInstanceOf(BaseFile::class, $result->asset());

		// make sure file received UUID right away
		$this->assertIsString($result->content()->get('uuid')->value());
	}

	public function testCreateStripInjectedBlueprint(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				[
					'name'        => 'editor',
					'permissions' => [
						'files' => [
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

		$parent = new Page(['slug' => 'test']);

		F::write($source = static::TMP . '/source.md', '# Test');

		$this->expectException(PermissionException::class);

		File::create([
			'filename'  => 'test.md',
			'source'    => $source,
			'parent'    => $parent,
			'blueprint' => [
				'options' => [
					// would allow creation if respected, must be stripped
					'create' => true
				]
			]
		]);
	}

	public static function beforeHookProvider(): array
	{
		$changeSort     = fn (File $file) => $file->changeSort(3);
		$changeTemplate = fn (File $file) => $file->changeTemplate('b');
		$update         = fn (File $file) => $file->update(['caption' => 'Test']);

		return [
			'changeSort'                    => [$changeSort, true],
			'changeSort without return'     => [$changeSort, false],
			'changeTemplate'                => [$changeTemplate, true],
			'changeTemplate without return' => [$changeTemplate, false],
			'update'                        => [$update, true],
			'update without return'         => [$update, false],
		];
	}

	#[DataProvider('beforeHookProvider')]
	public function testCreateWithChangesInBeforeHook(Closure $change, bool $return): void
	{
		$this->setUpBeforeHook($change, $return);

		$file = File::create([
			'filename' => 'test.jpg',
			'source'   => static::FIXTURES . '/test.jpg',
			'parent'   => new Page(['slug' => 'test', 'template' => 'test']),
			'template' => 'a',
			'content'  => ['alt' => 'Test', 'uuid' => 'test-uuid']
		]);

		$content = Data::read($file->version()->contentFile());

		$this->assertSame('Test', $content['alt']);
		$this->assertSame('test-uuid', $content['uuid']);
	}

	#[DataProvider('beforeHookProvider')]
	public function testCreateWithChangesInBeforeHookMultiLang(Closure $change, bool $return): void
	{
		$this->setUpMultiLanguage();
		$this->setUpBeforeHook($change, $return);

		$file = File::create([
			'filename'     => 'test.jpg',
			'source'       => static::FIXTURES . '/test.jpg',
			'parent'       => new Page(['slug' => 'test', 'template' => 'test']),
			'template'     => 'a',
			'translations' => [
				['code' => 'en', 'content' => ['alt' => 'Test EN', 'uuid' => 'test-uuid']],
				['code' => 'de', 'content' => ['alt' => 'Test DE']]
			]
		]);

		$contentEN = Data::read($file->version()->contentFile('en'));
		$contentDE = Data::read($file->version()->contentFile('de'));

		$this->assertSame('Test EN', $contentEN['alt']);
		$this->assertSame('test-uuid', $contentEN['uuid']);
		$this->assertSame('Test DE', $contentDE['alt']);
	}

	public function testCreateWithDefaults(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/test' => [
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

		$parent = new Page(['slug' => 'test']);
		$source = static::TMP . '/source.md';

		F::write($source, '# Test');

		$result = File::create([
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent,
			'template' => 'test',
		]);

		$this->assertSame('A', $result->a()->value());
		$this->assertSame('B', $result->b()->value());
	}

	public function testCreateWithDefaultsAndContent(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/test' => [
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

		$parent = new Page(['slug' => 'test']);
		$source = static::TMP . '/source.md';

		F::write($source, '# Test');

		$result = File::create([
			'content'  => ['a' => 'Custom A'],
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent,
			'template' => 'test',
		]);

		$this->assertSame('Custom A', $result->a()->value());
		$this->assertSame('B', $result->b()->value());
	}

	public function testCreateWithoutFilename(): void
	{
		$parent = new Page(['slug' => 'test']);
		$source = static::TMP . '/source.md';

		// create the dummy source
		F::write($source, '# Test');

		// no filename prop, must be derived from the source basename
		$result = File::create([
			'source' => $source,
			'parent' => $parent
		]);

		$this->assertSame('source.md', $result->filename());
		$this->assertFileExists($parent->root() . '/source.md');
	}

	public function testCreateWithoutRequiredProps(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Please provide the "source" and "parent" props for the File');

		File::create([
			'filename' => 'test.md'
		]);
	}

	public function testCreateWithPathTraversalTemplate(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				[
					'name'        => 'editor',
					'permissions' => [
						'files' => [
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

		// a page blueprint that would allow the creation
		// if it was loaded as the file blueprint
		F::write(static::TMP . '/site/blueprints/pages/public.yml', "options:\n  create: true\n");
		F::write(static::TMP . '/site/blueprints/files/image.yml', "title: Image\n");

		$parent = new Page(['slug' => 'test']);

		F::write($source = static::TMP . '/source.md', '# Test');

		$this->expectException(PermissionException::class);

		File::create([
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent,
			'template' => '../pages/public'
		]);
	}

	/**
	 * @see https://github.com/getkirby/kirby/issues/8411
	 */
	public function testCreateWithSaveHandlers(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/test' => [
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

		$parent = new Page(['slug' => 'test']);
		$source = static::TMP . '/source.md';

		F::write($source, '# Test');

		$result = File::create([
			'content'  => ['categories' => ['one', 'two']],
			'filename' => 'test.md',
			'source'   => $source,
			'parent'   => $parent,
			'template' => 'test',
		]);

		$this->assertSame('one, two', $result->version()->read()['categories']);
		$this->assertSame(['one', 'two'], $result->categories()->split());
	}
}
