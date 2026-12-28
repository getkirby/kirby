<?php

namespace Kirby\Cms;

use Kirby\Filesystem\F;
use Kirby\Filesystem\File as FilesystemFile;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(File::class)]
class FileReplaceTest extends ModelTestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/files';

	public function testReplace(): void
	{
		$parent      = new Page(['slug' => 'test']);
		$original    = static::tmp() . '/original.md';
		$replacement = static::tmp() . '/replacement.md';

		// create the dummy files
		F::write($original, '# Original');
		F::write($replacement, '# Replacement');

		$originalFile = File::create([
			'filename' => 'test.md',
			'source'   => $original,
			'parent'   => $parent
		]);

		$this->assertFileExists($original);
		$this->assertSame(F::read($original), F::read($originalFile->root()));
		$this->assertInstanceOf(FilesystemFile::class, $originalFile->asset());

		$replacedFile = $originalFile->replace($replacement);

		$this->assertFileExists($original);
		$this->assertFileExists($replacement);
		$this->assertSame(F::read($replacement), F::read($replacedFile->root()));
		$this->assertInstanceOf(FilesystemFile::class, $replacedFile->asset());
	}

	public function testReplaceHooks(): void
	{
		$parent  = new Page(['slug' => 'test']);
		$calls   = 0;
		$phpunit = $this;

		$this->app = $this->app->clone([
			'hooks' => [
				'file.replace:before' => function (File $file, FilesystemFile $upload) use ($phpunit, &$calls): void {
					$phpunit->assertInstanceOf(File::class, $file);
					$phpunit->assertInstanceOf(FilesystemFile::class, $upload);
					$phpunit->assertSame('site.csv', $file->filename());
					$phpunit->assertSame('replace.csv', $upload->filename());
					$phpunit->assertFileDoesNotExist($file->root());
					$calls++;
				},
				'file.replace:after' => function (File $newFile, File $oldFile) use ($phpunit, &$calls): void {
					$phpunit->assertInstanceOf(File::class, $newFile);
					$phpunit->assertInstanceOf(File::class, $oldFile);
					$phpunit->assertSame('site.csv', $newFile->filename());
					$phpunit->assertSame('Replace', F::read($newFile->root()));
					$phpunit->assertSame('site.csv', $oldFile->filename());
					$calls++;
				},
			]
		]);

		$this->app->impersonate('kirby');

		// create the dummy source
		F::write($source = static::tmp() . '/replace.csv', 'Replace');

		File::create([
			'filename' => 'replace.csv',
			'source'   => $source,
			'parent'   => $parent
		]);

		$file = new File([
			'filename' => 'site.csv',
			'parent'   => $this->app->site()
		]);

		$file->replace($source);

		$this->assertSame(2, $calls);
	}

	public function testReplaceImage(): void
	{
		$parent      = new Page(['slug' => 'test']);
		$original    = static::FIXTURES . '/test.jpg';
		$replacement = static::FIXTURES . '/cat.jpg';

		$originalFile = File::create([
			'filename' => 'test.jpg',
			'source'   => $original,
			'parent'   => $parent
		]);

		$this->assertSame(F::read($original), F::read($originalFile->root()));
		$this->assertNotNull($originalFile->dimensions());

		$replacedFile = $originalFile->replace($replacement);

		$this->assertSame(F::read($replacement), F::read($replacedFile->root()));
		$this->assertNotNull($replacedFile->dimensions());
	}

	public function testReplaceManipulateNonImage(): void
	{
		$parent      = new Page(['slug' => 'test']);
		$original    = static::FIXTURES . '/test.pdf';
		$replacement = static::FIXTURES . '/doc.pdf';

		$originalFile = File::create([
			'filename' => 'test.pdf',
			'source'   => $original,
			'parent'   => $parent,
			'blueprint' => [
				'name' => 'test',
				'create' => [
					'width'  => 100,
					'height' => 100,
					'format' => 'webp'
				]
			]
		]);

		$this->assertFileEquals($original, $originalFile->root());

		$replacedFile = $originalFile->replace($replacement);
		$this->assertFileEquals($replacement, $replacedFile->root());
		$this->assertSame('pdf', $replacedFile->extension());
	}

	public function testReplaceMove(): void
	{
		$parent      = new Page(['slug' => 'test']);
		$original    = static::tmp() . '/original.md';
		$replacement = static::tmp() . '/replacement.md';

		// create the dummy files
		F::write($original, '# Original');
		F::write($replacement, '# Replacement');

		$originalFile = File::create([
			'filename' => 'test.md',
			'source'   => $original,
			'parent'   => $parent
		]);

		$this->assertFileExists($original);
		$this->assertSame(F::read($original), F::read($originalFile->root()));
		$this->assertInstanceOf(FilesystemFile::class, $originalFile->asset());

		$replacedFile = $originalFile->replace($replacement, true);

		$this->assertFileExists($original);
		$this->assertFileDoesNotExist($replacement);
		$this->assertSame('# Replacement', F::read($replacedFile->root()));
		$this->assertInstanceOf(FilesystemFile::class, $replacedFile->asset());
	}

	public function testReplaceMoveAndManipulate(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/test' => [
					'name'   => 'test',
					'create' => ['width' => 100]
				]
			]
		]);
		$this->app->impersonate('kirby');

		$parent      = new Page(['slug' => 'test']);
		$replacement = static::tmp() . '/replacement.jpg';

		F::copy(static::FIXTURES . '/cat.jpg', $replacement);

		$originalFile = File::create([
			'filename' => 'test.jpg',
			'source'   => static::FIXTURES . '/test.jpg',
			'parent'   => $parent,
			'template' => 'test'
		]);

		$this->assertSame(100, $originalFile->width());

		// the moved source must not be used to check
		// whether the replaced file can be resized
		$replacedFile = $originalFile->replace($replacement, true);

		$this->assertFileDoesNotExist($replacement);
		$this->assertSame(100, $replacedFile->width());
	}
}
