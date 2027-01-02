<?php

namespace Kirby\Cms;

use Closure;
use Kirby\Exception\DuplicateException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use Kirby\Filesystem\File as BaseFile;
use Kirby\Image\Image;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(File::class)]
class FileCreateTest extends ModelTestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/files';

	public function testCreate(): void
	{
		$parent = new Page(['slug' => 'test']);
		$source = static::tmp() . '/source.md';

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

	public function testCreateBeforeHookRename(): void
	{
		$this->app = $this->app->clone([
			'hooks' => [
				'file.create:before' => function (File $file) {
					$file->changeName('renamed');
				}
			]
		]);

		$this->app->impersonate('kirby');

		$result = File::create([
			'filename' => 'test.jpg',
			'source'   => static::FIXTURES . '/test.jpg',
			'parent'   => new Page(['slug' => 'test']),
			'content'  => $content = [
				'alt'  => 'Test',
				'uuid' => 'test-uuid'
			]
		]);

		$this->assertSame('renamed.jpg', $result->filename());
		$this->assertTrue($result->exists());
		$this->assertSame($content, $result->content()->toArray());
	}

	public function testCreateBeforeHookRenameMultiLang(): void
	{
		$this->setUpMultiLanguage();

		$this->app = $this->app->clone([
			'hooks' => [
				'file.create:before' => function (File $file) {
					$file->changeName('renamed');
				}
			]
		]);

		$this->app->impersonate('kirby');

		$result = File::create([
			'filename'     => 'test.jpg',
			'source'       => static::FIXTURES . '/test.jpg',
			'parent'       => new Page(['slug' => 'test']),
			'translations' => [
				['code' => 'en', 'content' => ['alt' => 'Test EN']],
				['code' => 'de', 'content' => ['alt' => 'Test DE']]
			]
		]);

		$this->assertSame('renamed.jpg', $result->filename());
		$this->assertSame('Test EN', $result->content('en')->alt()->value());
		$this->assertSame('Test DE', $result->content('de')->alt()->value());
	}

	public function testCreateDuplicate(): void
	{
		$parent = new Page(['slug' => 'test']);
		$sourceA = static::tmp() . '/sourceA.md';
		$sourceB = static::tmp() . '/sourceB.md';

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
		$source = static::tmp() . '/source.md';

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

	public static function createHookRenameProvider(): array
	{
		return [
			[
				fn (File $file) => $file->changeName('renamed'),
				'renamed.jpg'
			],
			[
				fn (File $file) => $file->changeName('renamed')->update(['alt' => 'Test']),
				'renamed.jpg'
			],
			[
				fn (File $file) => $file->manipulate(['width' => 100, 'format' => 'webp']),
				'test.webp'
			],
		];
	}

	#[DataProvider('createHookRenameProvider')]
	public function testCreateHookRename(Closure $rename, string $filename): void
	{
		$this->app = $this->app->clone([
			'hooks' => [
				'file.create:after' => function (File $file) use ($rename) {
					$rename($file);
				}
			]
		]);

		$this->app->impersonate('kirby');

		$parent = new Page(['slug' => 'test']);
		$result = File::create([
			'filename' => 'test.jpg',
			'source'   => static::FIXTURES . '/test.jpg',
			'parent'   => $parent
		]);

		$this->assertSame($filename, $result->filename());
		$this->assertTrue($result->exists());
		$this->assertSame($parent->file($filename), $result);
	}

	public function testCreateHookRenameMultiLang(): void
	{
		$this->setUpMultiLanguage();

		$this->app = $this->app->clone([
			'hooks' => [
				'file.create:after' => function (File $file) {
					$file->changeName('renamed');
				}
			]
		]);

		$this->app->impersonate('kirby');

		$parent = new Page(['slug' => 'test']);
		$result = File::create([
			'filename' => 'test.jpg',
			'source'   => static::FIXTURES . '/test.jpg',
			'parent'   => $parent
		]);

		$result->uuid()->toString();
		$result->update(['alt' => 'Test'], 'de');

		$this->assertSame([
			'renamed.jpg',
			'renamed.jpg.de.txt',
			'renamed.jpg.en.txt'
		], Dir::files($parent->root(), ['default.en.txt']));
	}

	public function testCreateHooks(): void
	{
		$parent  = new Page(['slug' => 'test']);
		$phpunit = $this;
		$before  = false;
		$after   = false;

		$this->app = $this->app->clone([
			'hooks' => [
				'file.create:before' => function (File $file, BaseFile $upload) use (&$before): void {
					$before = true;
				},
				'file.create:after' => function (File $file) use (&$after, $phpunit): void {
					$phpunit->assertTrue($file->siblings(true)->has($file));
					$phpunit->assertTrue($file->parent()->files()->has($file));
					$phpunit->assertSame('test.md', $file->filename());

					$after = true;
				}
			]
		]);

		$this->app->impersonate('kirby');

		// create the dummy source
		F::write($source = static::tmp() . '/source.md', '# Test');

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
		$source = static::tmp() . '/source.md';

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

		F::write($source = static::tmp() . '/source.md', '# Test');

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
		$source = static::tmp() . '/source.md';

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
		$source = static::tmp() . '/source.md';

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
		$source = static::tmp() . '/source.md';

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
		F::write(static::tmp() . '/site/blueprints/pages/public.yml', "options:\n  create: true\n");
		F::write(static::tmp() . '/site/blueprints/files/image.yml', "title: Image\n");

		$parent = new Page(['slug' => 'test']);

		F::write($source = static::tmp() . '/source.md', '# Test');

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
		$source = static::tmp() . '/source.md';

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
