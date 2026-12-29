<?php

namespace Kirby\Toolkit;

use Kirby\TestCase;

class HasI18nTest extends TestCase
{
	public function testI18n(): void
	{
		$class = new class () {
			use HasI18n;

			public function translate($key, $data = null)
			{
				return $this->i18n($key, $data);
			}
		};

		// set up custom i18n strings for test
		I18n::$translations['en'] = [
			'my.key'   => 'My translation',
			'my.count' => 'All {count} things'
		];

		$this->assertNull($class->translate(null));
		$this->assertSame('Hello', $class->translate('Hello'));
		$this->assertSame('Hello', $class->translate('Hello', ['data' => 'data']));
		$this->assertSame('Hello', $class->translate(fn (): string => 'Hello'));
		$this->assertSame('Hello', $class->translate(['Hello']));
		$this->assertSame('Hello', $class->translate(['Hello', 'World']));

		$this->assertSame('My translation', $class->translate('my.key'));
		$this->assertSame('All 3 things', $class->translate('my.count', ['count' => 3]));
	}

	public function testI18nHtml(): void
	{
		$class = new class () {
			use HasI18n;

			public function translate($key, $data = [])
			{
				return $this->i18nHtml($key, $data);
			}
		};

		I18n::$translations['en'] = [
			'my.key'  => 'My <b>translation</b>',
			'my.name' => 'Hello {name}'
		];

		$this->assertNull($class->translate(null));

		$trusted = new HtmlString('<b>Trusted</b>');
		$this->assertSame($trusted, $class->translate($trusted));

		$this->assertSame(
			'My <b>translation</b>',
			(string)$class->translate('my.key')
		);
		$this->assertSame(
			'My <b>translation</b>',
			(string)$class->translate(fn (): string => 'my.key')
		);
		$this->assertSame(
			'My <b>text</b>',
			(string)$class->translate(['en' => 'My <b>text</b>'])
		);
		$this->assertSame(
			'Hello &lt;script&gt;',
			(string)$class->translate('my.name', ['name' => '<script>'])
		);
	}

	public function testI18nHtmlWithEnglishFallback(): void
	{
		$class = new class () {
			use HasI18n;

			public function translate($key, $data = [])
			{
				return $this->i18nHtml($key, $data);
			}
		};

		I18n::$locale       = 'sv';
		I18n::$translations = [
			'en' => ['my.name' => '<b>Hello</b> {name}'],
			'sv' => []
		];

		$this->assertSame(
			'<b>Hello</b> &lt;script&gt;',
			(string)$class->translate('my.name', ['name' => '<script>'])
		);
		$this->assertSame('my.missing', (string)$class->translate('my.missing'));
	}

	public function testI18nWithEnglishFallback(): void
	{
		$class = new class () {
			use HasI18n;

			public function translate($key, $data = null)
			{
				return $this->i18n($key, $data);
			}
		};

		I18n::$locale       = 'sv';
		I18n::$fallback     = ['de', 'en'];
		I18n::$translations = [
			'de' => ['Category' => 'Kategorie'],
			'en' => [
				'my.count'  => 'All {count} things',
				'my.key'    => 'My translation',
				'my.locale' => 'English'
			],
			'sv' => ['my.locale' => 'Svenska']
		];

		$this->assertSame('Svenska', $class->translate('my.locale'));
		$this->assertSame('My translation', $class->translate('my.key'));
		$this->assertSame('All 3 things', $class->translate('my.count', ['count' => 3]));

		$this->assertSame('Category', $class->translate('Category'));
		$this->assertSame('my.missing', $class->translate('my.missing'));
		$this->assertSame('my.missing', $class->translate('my.missing', ['count' => 3]));
	}
}
