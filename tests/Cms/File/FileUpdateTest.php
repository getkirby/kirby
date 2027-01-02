<?php

namespace Kirby\Cms;

use Kirby\Filesystem\Dir;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(File::class)]
class FileUpdateTest extends ModelTestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/files';

	public function testUpdate(): void
	{
		$file = new File([
			'filename' => 'test.jpg',
			'parent'   => $this->app->site()
		]);

		$this->assertNull($file->caption()->value());
		$this->assertNull($file->template());

		$file = $file->update([
			'caption' => $caption = 'test',
			'template' => $template = 'test'
		]);

		$this->assertSame($caption, $file->caption()->value());
		$this->assertSame($template, $file->template());
	}

	public function testUpdateBeforeHookChangeName(): void
	{
		$this->app = $this->app->clone([
			'hooks' => [
				'file.update:before' => function (File $file) {
					$file->changeName('renamed');
				}
			]
		]);

		$this->app->impersonate('kirby');

		$file = File::create([
			'filename' => 'test.jpg',
			'source'   => static::FIXTURES . '/test.jpg',
			'parent'   => $this->app->site()
		]);

		$file = $file->update(['caption' => 'Test']);

		$this->assertSame('renamed.jpg', $file->filename());
		$this->assertSame('Test', $file->caption()->value());
		$this->assertSame(
			['renamed.jpg', 'renamed.jpg.txt'],
			Dir::files($this->app->site()->root(), ['site.txt'])
		);
	}

	public function testUpdateHooks(): void
	{
		$calls   = 0;
		$phpunit = $this;
		$input   = [
			'title' => 'Test'
		];

		$this->app = $this->app->clone([
			'hooks' => [
				'file.update:before' => function (File $file, $values, $strings) use ($phpunit, $input, &$calls): void {
					$phpunit->assertInstanceOf(File::class, $file);
					$phpunit->assertNull($file->title()->value());
					$phpunit->assertSame($input, $values);
					$phpunit->assertSame($input, $strings);
					$calls++;
				},
				'file.update:after' => function (File $newFile, File $oldFile) use ($phpunit, &$calls): void {
					$phpunit->assertInstanceOf(File::class, $newFile);
					$phpunit->assertInstanceOf(File::class, $oldFile);
					$phpunit->assertSame('Test', $newFile->title()->value());
					$phpunit->assertNull($oldFile->title()->value());
					$calls++;
				},
			]
		]);

		$this->app->impersonate('kirby');

		$file = new File([
			'filename' => 'test.jpg',
			'parent'   => $this->app->site()
		]);

		$file->update($input);

		$this->assertSame(2, $calls);
	}

	public function testUpdateUnpublishesMediaOnlyIfFocusChanged(): void
	{
		$file = new File([
			'filename' => 'test.jpg',
			'parent'   => $this->app->site()
		]);

		$file  = $file->update(['focus' => '52.8% 32.6%']);
		$media = $file->parent()->mediaRoot() . '/' . $file->mediaToken() . '-1234';

		Dir::make($media);

		$file = $file->update(['caption' => 'Test']);
		$this->assertDirectoryExists($media);

		$file = $file->update(['focus' => '52.8% 32.6%']);
		$this->assertDirectoryExists($media);

		$file->update(['focus' => '10% 20%']);
		$this->assertDirectoryDoesNotExist($media);
	}

	public function testUpdateWithNullValue(): void
	{
		$file = new File([
			'filename' => 'test.jpg',
			'parent'   => $this->app->site()
		]);

		// add a focus point
		$updated = $file->update(['focus' => '52.8% 32.6%']);

		$this->assertSame('52.8% 32.6%', $updated->focus()->value());

		// remove the focus point
		$updated = $updated->update(['focus' => null]);

		$this->assertNull($updated->focus()->value());
	}
}
