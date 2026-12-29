<?php

namespace Kirby\Panel\Ui\Button;

use Kirby\Cms\App;
use Kirby\Cms\Language;
use Kirby\Cms\Page;
use Kirby\Panel\Areas\AreaTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ViewButton::class)]
class ViewButtonTest extends AreaTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		$this->install();
		$this->login();
	}

	public function testAttrs(): void
	{
		$button = new ViewButton(
			text: 'Attrs',
			foo: 'bar'
		);

		$this->assertSame([
			'foo'        => 'bar',
			'responsive' => true,
			'size'       => 'sm',
			'text'       => 'Attrs',
			'type'       => 'button',
			'variant'    => 'filled'
		], array_filter($button->props()));
	}

	public function testFactoryFromBooleanButton(): void
	{
		// Default
		$button = ViewButton::factory(
			button: true,
			name: 'foo',
			view: 'test'
		);
		$this->assertInstanceOf(ViewButton::class, $button);
		$this->assertSame('k-foo-view-button', $button->component);

		// Disable the button
		$button = ViewButton::factory(
			button: false,
			name: 'foo',
			view: 'test'
		);
		$this->assertNull($button);
	}

	public function testFactoryFromClosure(): void
	{
		$button = ViewButton::factory(
			button: fn (string $name): array => [
				'component' => 'k-' . $name . '-view-button'
			],
			view: 'test',
			data: ['name' => 'foo']
		);

		$this->assertInstanceOf(ViewButton::class, $button);
		$this->assertSame('k-foo-view-button', $button->component);
	}

	public function testFactoryFromDefinition(): void
	{
		$button = ViewButton::factory(
			button: ['component' => 'k-test-view-button'],
			view: 'test'
		);

		$this->assertInstanceOf(ViewButton::class, $button);
		$this->assertSame('k-test-view-button', $button->component);
	}

	public function testFactoryFromStringName(): void
	{
		$app = $this->app->clone([
			'areas' => [
				'test' => fn (): array => [
					'buttons' => [
						'test' => ['component' => 'result'],
						'foo'  => fn () => null
					]
				]
			]
		]);

		// simulate a logged in user
		$app->impersonate('test@getkirby.com');

		$button = ViewButton::factory(name: 'test');
		$this->assertInstanceOf(ViewButton::class, $button);
		$this->assertSame('result', $button->component);

		$button = ViewButton::factory(button: 'test');
		$this->assertInstanceOf(ViewButton::class, $button);
		$this->assertSame('result', $button->component);

		// null returned
		$button = ViewButton::factory('foo');
		$this->assertNull($button);
	}

	public function testFactoryWithNameArg(): void
	{
		$button = ViewButton::factory(
			button: [],
			name: 'foo',
			view: 'test'
		);

		$this->assertInstanceOf(ViewButton::class, $button);
		$this->assertSame('k-foo-view-button', $button->component);
	}

	public function testFind(): void
	{
		$app = $this->app->clone([
			'areas' => [
				'test' => fn (): array => [
					'buttons' => [
						'test.a' => ['component' => 'result-a'],
						'b'      => ['component' => 'result-b']
					]
				]
			]
		]);

		// simulate a logged in user
		$app->impersonate('test@getkirby.com');

		// view-prefixed name
		$result = ViewButton::find('a', view: 'test');
		$this->assertSame(['component' => 'result-a'], $result);

		// generic name
		$result = ViewButton::find('b');
		$this->assertSame(['component' => 'result-b'], $result);

		// custom component
		$result = ViewButton::find('foo');
		$this->assertSame(['component' => 'k-foo-view-button'], $result);
	}

	public function testFindWithConfig(): void
	{
		$app = $this->app->clone([
			'areas' => [
				'test' => fn (): array => [
					'buttons' => [
						'a' => ['component' => 'result-a']
					]
				]
			],
			'options' => [
				'panel' => [
					'viewButtons' => [
						'test' => [
							'a' => true,
							'b' => ['component' => 'result-b']
						]
					]
				]
			]
		]);

		// simulate a logged in user
		$app->impersonate('test@getkirby.com');

		// reference by name in config
		$result = ViewButton::find('a', view: 'test');
		$this->assertSame(['component' => 'result-a'], $result);

		// definition in config
		$result = ViewButton::find('b', view: 'test');
		$this->assertSame(['component' => 'result-b'], $result);
	}

	public function testNormalize(): void
	{
		$result = ViewButton::normalize([
			'icon' => 'add'
		]);

		$this->assertSame(['icon' => 'add'], $result);

		// flatten array
		$result = ViewButton::normalize([
			'component' => 'k-foo-view-button',
			'props'     => [
				'icon' => 'add'
			]
		]);

		$this->assertSame([
			'icon'      => 'add',
			'component' => 'k-foo-view-button',
		], $result);
	}

	public function testProps(): void
	{
		$component = new ViewButton(
			icon: 'smile',
			size: 'xs',
			options: '/my/route',
			text: 'Congrats',
			theme: 'positive',
			variant: 'filled'
		);

		$this->assertSame([
			'class'      => null,
			'style'      => null,
			'badge'      => null,
			'current'    => null,
			'dialog'     => null,
			'disabled'   => false,
			'drawer'     => null,
			'dropdown'   => null,
			'icon'       => 'smile',
			'link'       => null,
			'request'    => null,
			'responsive' => true,
			'size'       => 'xs',
			'target'     => null,
			'text'       => 'Congrats',
			'theme'      => 'positive',
			'title'      => null,
			'type'       => 'button',
			'variant'    => 'filled',
			'options'    => '/my/route'
		], $component->props());
	}

	public function testPropsRejectsDangerousLinkScheme(): void
	{
		$model = new Page([
			'slug'    => 'test',
			'content' => ['cta' => 'javascript://%0aalert(document.domain)']
		]);

		$component = new ViewButton(
			model: $model,
			text: 'Open',
			link: '{{ page.cta }}'
		);

		$this->assertNull($component->props()['link']);
	}

	public function testPropsWithLanguageModel(): void
	{
		$component = new ViewButton(
			model: new Language(['code' => 'en']),
			icon: 'book',
			link: 'https://getkirby.com',
			options: 'my/options',
			text: 'Docs'
		);

		$props = $component->props();
		$this->assertSame('book', $props['icon']);
		$this->assertSame('https://getkirby.com', $props['link']);
		$this->assertSame('my/options', $props['options']);
		$this->assertSame('Docs', $props['text']);
	}

	public function testPropsWithQueries(): void
	{
		$model     = new Page(['slug' => 'test']);
		$component = new ViewButton(
			model: $model,
			text: 'Page: {{ page.url }}',
			link: 'https://getkirby.com/{{ page.slug }}',
			options: 'my/options/{{ page.slug }}'
		);

		$props = $component->props();
		$this->assertSame('Page: /test', $props['text']);
		$this->assertSame('https://getkirby.com/test', $props['link']);
		$this->assertSame('my/options/test', $props['options']);
	}

	public function testResolve(): void
	{
		$test   = $this;
		$model  = new Page(['slug' => 'test']);
		$result = ViewButton::resolve(
			button: function (string $b, bool $a, App $kirby, Page $page) use ($test) {
				$test->assertFalse($a);
				$test->assertSame('foo', $b);
				$test->assertInstanceOf(App::class, $kirby);
				$test->assertInstanceOf(Page::class, $page);
				return ['component' => 'k-test-view-button'];
			},
			model: $model,
			data: [
				'a' => false,
				'b' => 'foo'
			]
		);

		$this->assertSame('k-test-view-button', $result['component']);
	}
}
