<?php

namespace Kirby\Panel\Lab;

use Kirby\Data\Data;
use Kirby\Panel\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Doc::class)]
class DocTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->app = $this->app->clone([
			'roots' => [
				'panel' => static::tmp() . '/panel'
			]
		]);

		Data::write(static::tmp() . '/panel/dist/ui/Box.json', ['source' => 'dist/Box.vue']);
		Data::write(static::tmp() . '/panel/dist/ui/Button.json', ['source' => 'dist/Button.vue']);
		Data::write(static::tmp() . '/panel/tmp/Box.json', ['source' => 'tmp/Box.vue']);
		Data::write(static::tmp() . '/panel/tmp/Draft.json', ['source' => 'tmp/Draft.vue']);
	}

	public function setDevMode(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'panel' => [
					'dev' => true
				]
			]
		]);

		touch(static::tmp() . '/panel/.vite-running');
	}

	public function testExists(): void
	{
		$this->assertTrue(Doc::exists('k-box'));
		$this->assertFalse(Doc::exists('k-draft'));
		$this->assertFalse(Doc::exists('k-missing'));
	}

	public function testExistsInDevMode(): void
	{
		$this->setDevMode();
		$this->assertTrue(Doc::exists('k-box'));
		$this->assertTrue(Doc::exists('k-draft'));
		$this->assertFalse(Doc::exists('k-missing'));
	}

	public function testFactory(): void
	{
		// leftover dev server docs are ignored
		$this->assertSame('dist/Box.vue', Doc::factory('k-box')->source);
		$this->assertNull(Doc::factory('k-draft'));
	}

	public function testFactoryInDevMode(): void
	{
		$this->setDevMode();
		$this->assertSame('tmp/Box.vue', Doc::factory('k-box')->source);
		$this->assertSame('dist/Button.vue', Doc::factory('k-button')->source);
		$this->assertSame('tmp/Draft.vue', Doc::factory('k-draft')->source);
	}

	public function testFactoryWithOutdatedFile(): void
	{
		$this->setDevMode();

		Data::write(static::tmp() . '/panel/tmp/Draft.json', ['sourceFile' => 'tmp/Draft.vue']);

		$this->assertNull(Doc::factory('k-draft'));
	}
}
