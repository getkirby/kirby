<?php

namespace Kirby\Api;

use Kirby\Cms\File;
use Kirby\Cms\FileVersion;
use Kirby\Cms\Page;
use Kirby\Cms\Site;
use Kirby\Cms\User;
use PHPUnit\Framework\Attributes\CoversFile;

#[CoversFile(KIRBY_DIR . '/config/api/models/FileVersion.php')]
class FileVersionModelTest extends ModelTestCase
{
	protected File $file;
	protected Site|Page|User $parent;

	protected function setUp(): void
	{
		parent::setUp();

		$this->parent = new Page([
			'root' => static::tmp(),
			'slug' => 'test'
		]);

		$this->file = new File([
			'filename' => 'test.jpg',
			'parent' => $this->parent,
			'content' => [
				'title' => 'Test Title'
			]
		]);
	}

	public function testExists(): void
	{
		$version = new FileVersion([
			'original' => $this->file,
			'root'     => static::tmp() . '/test-version.jpg',
		]);

		$this->assertAttr($version, 'exists', false);
	}

	public function testType(): void
	{
		$version = new FileVersion([
			'original' => $this->file,
			'root'     => static::tmp() . '/test-version.jpg',
		]);

		$this->assertAttr($version, 'type', 'image');
	}

	public function testUrl(): void
	{
		$version = new FileVersion([
			'original' => $this->file,
			'root'     => static::tmp() . '/test-version.jpg',
		]);

		$this->assertAttr($version, 'url', null);
	}
}
