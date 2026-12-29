<?php

namespace Kirby\Cms;

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(File::class)]
class FileMethodsTest extends ModelTestCase
{
	public function testFileMethod(): void
	{
		$this->app = $this->app->clone([
			'fileMethods' => [
				'test' => fn (): string => 'file method for: ' . $this->filename()
			]
		]);

		$file = new File([
			'filename' => 'test.jpg',
			'parent'   => $this->app->site()
		]);

		$this->assertSame('file method for: test.jpg', $file->test());
	}
}
