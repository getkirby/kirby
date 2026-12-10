<?php

namespace Kirby\Panel\Ui\Button;

use Kirby\Cms\Page;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ModelButton::class)]
class ModelButtonTest extends TestCase
{
	public function testModel(): void
	{
		$page   = new Page(['slug' => 'test']);
		$button = new ModelButton(model: $page);
		$this->assertSame($page, $button->model());

		$button = new ModelButton();
		$this->assertNull($button->model());
	}

	public function testPropsWithArrays(): void
	{
		$page   = new Page(['slug' => 'test']);
		$button = new ModelButton(
			model: $page,
			dialog: [
				'url'   => '{{ page.slug }}/test',
				'query' => ['select' => 'title']
			],
			drawer: [
				'component' => 'k-text-drawer',
				'props'     => ['text' => '{{ page.slug }}']
			]
		);

		$props = $button->props();

		$this->assertSame([
			'url'   => 'test/test',
			'query' => ['select' => 'title']
		], $props['dialog']);

		$this->assertSame([
			'component' => 'k-text-drawer',
			'props'     => ['text' => '{{ page.slug }}']
		], $props['drawer']);
	}

	public function testPropsWithoutModel(): void
	{
		$button = new ModelButton(
			dialog: '{{ page.slug }}/test',
			drawer: '{{ page.slug }}/test',
			icon: 'icon-{{ page.slug }}',
			link: '{{ page.slug }}/test',
			text: ['en' => 'Text {{ page.slug }}'],
			theme: 'theme-{{ page.slug }}',
			title: ['en' => 'Title {{ page.slug }}']
		);

		$props = $button->props();

		$this->assertSame('{{ page.slug }}/test', $props['dialog']);
		$this->assertSame('{{ page.slug }}/test', $props['drawer']);
		$this->assertSame('icon-{{ page.slug }}', $props['icon']);
		$this->assertSame('{{ page.slug }}/test', $props['link']);
		$this->assertSame('Text {{ page.slug }}', $props['text']);
		$this->assertSame('theme-{{ page.slug }}', $props['theme']);
		$this->assertSame('Title {{ page.slug }}', $props['title']);
	}

	public function testPropsWithStringTemplates(): void
	{
		$page   = new Page(['slug' => 'test']);
		$button = new ModelButton(
			model: $page,
			dialog: '{{ page.slug }}/test',
			drawer: '{{ page.slug }}/test',
			icon: 'icon-{{ page.slug }}',
			link: '{{ page.slug }}/test',
			request: '{{ page.slug }}/test',
			text: ['en' => 'Text {{ page.slug }}'],
			theme: 'theme-{{ page.slug }}',
			title: ['en' => 'Title {{ page.slug }}']
		);

		$props = $button->props();

		$this->assertSame('test/test', $props['dialog']);
		$this->assertSame('test/test', $props['drawer']);
		$this->assertSame('icon-test', $props['icon']);
		$this->assertSame('test/test', $props['link']);
		$this->assertSame('test/test', $props['request']);
		$this->assertSame('Text test', $props['text']);
		$this->assertSame('theme-test', $props['theme']);
		$this->assertSame('Title test', $props['title']);
	}

	public function testRequestWithArray(): void
	{
		$page   = new Page(['slug' => 'test']);
		$button = new ModelButton(
			model: $page,
			request: [
				'url'    => '{{ page.slug }}/sync',
				'method' => 'DELETE'
			]
		);

		$this->assertSame([
			'url'    => 'test/sync',
			'method' => 'DELETE'
		], $button->request());

		$button = new ModelButton(
			model: $page,
			request: ['method' => 'DELETE']
		);

		$this->assertSame(['method' => 'DELETE'], $button->request());
	}

	public function testTextAndTitleAreNotEscaped(): void
	{
		$button = new ModelButton(
			model: new Page([
				'slug'    => 'test',
				'content' => [
					'title' => 'Tom & Jerry'
				]
			]),
			text: 'About {{ page.title }}',
			title: 'About {{ page.title }}'
		);

		$this->assertSame('About Tom & Jerry', $button->text());
		$this->assertSame('About Tom & Jerry', $button->title());
	}
}
