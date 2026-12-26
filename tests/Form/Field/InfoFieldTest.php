<?php

namespace Kirby\Form\Field;

use Kirby\Cms\App;
use Kirby\Cms\Page;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InfoField::class)]
class InfoFieldTest extends TestCase
{
	public function testIcon(): void
	{
		$field = $this->field('info', ['icon' => 'heart']);
		$this->assertSame('heart', $field->icon());
	}

	public function testProps(): void
	{
		$field = $this->field('info');
		$props = $field->props();

		ksort($props);

		$expected = [
			'help'     => null,
			'hidden'   => false,
			'icon'     => null,
			'label'    => 'Info',
			'name'     => 'info',
			'saveable' => false,
			'text'     => null,
			'theme'    => null,
			'type'     => 'info',
			'when'     => null,
			'width'    => '1/1',
		];

		$this->assertSame($expected, $props);
	}

	public function testText(): void
	{
		// simple text
		$field = $this->field('info', [
			'text' => 'test'
		]);

		$this->assertSame('<p>test</p>', (string)$field->text());

		// translated text
		$field = $this->field('info', [
			'text' => [
				'en' => 'en',
				'de' => 'de'
			]
		]);

		$this->assertSame('<p>en</p>', (string)$field->text());

		// text template
		$field = $this->field('info', [
			'text' => '{{ page.title }}',
			'model' => new Page([
				'slug'    => 'test',
				'content' => [
					'title' => 'Test'
				]
			])
		]);

		$this->assertSame('<p>Test</p>', (string)$field->text());
	}

	public function testTextAndHelpWithUserLanguage(): void
	{
		$language = fn (string $code) => [
			'code'        => $code,
			'default'     => $code === 'en',
			'smartypants' => [
				'doublequote.open'  => $code . '(',
				'doublequote.close' => ')' . $code
			]
		];

		$app = new App([
			'languages' => [$language('en'), $language('fr')],
			'options'   => ['smartypants' => true],
			'site'      => ['children' => [['slug' => 'test']]],
			'urls'      => ['index' => 'https://getkirby.com']
		]);

		$app->setCurrentTranslation('fr');
		$app->setCurrentLanguage('en');

		$text  = [
			'en' => 'A "(link: test text: pretty)" dream',
			'fr' => 'Un "(link: test text: joli)" rêve'
		];
		$field = $this->field('info', [
			'help'  => $text,
			'model' => $app->page('test'),
			'text'  => $text
		]);

		// link URLs keep the content language
		$expected = '<p>Un fr(<a href="https://getkirby.com/en/test">joli</a>)fr rêve</p>';

		$this->assertSame($expected, (string)$field->help());
		$this->assertSame($expected, (string)$field->text());
	}

	public function testTheme(): void
	{
		$field = $this->field('info', ['theme' => 'positive']);
		$this->assertSame('positive', $field->theme());
	}
}
