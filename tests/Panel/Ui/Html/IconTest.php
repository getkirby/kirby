<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use Kirby\Panel\Ui\Element;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Icon::class)]
#[CoversClass(Markup::class)]
class IconTest extends TestCase
{
	public function testRender(): void
	{
		$icon   = new Icon(type: 'alert', color: 'red-500');
		$sprite = $this->app->panel()->assets()->icons();

		$this->assertSame([
			'tag'   => 'svg',
			'attrs' => [
				'aria-hidden' => true,
				'data-type'   => 'alert',
				'class'       => 'k-icon',
				'style'       => 'color: var(--color-red-500)'
			],
			'children' => [
				['tag' => 'use', 'attrs' => ['href' => $sprite . '#icon-alert']]
			]
		], $icon->render());
	}

	public function testRenderWithAlt(): void
	{
		$attrs = new Icon(type: 'alert', alt: 'Alert')->render()['attrs'];

		$this->assertSame('Alert', $attrs['aria-label']);
		$this->assertSame('img', $attrs['role']);
		$this->assertFalse($attrs['aria-hidden']);
	}

	public function testRenderWithCustomColor(): void
	{
		$attrs = new Icon(type: 'alert', color: 'var(--theme-color-icon)')->render()['attrs'];
		$this->assertSame('color: var(--theme-color-icon)', $attrs['style']);
	}

	public function testRenderWithEmoji(): void
	{
		$this->assertSame([
			'tag'      => 'span',
			'attrs'    => ['data-type' => 'emoji'],
			'children' => ['👋']
		], new Icon(type: '👋')->render());
	}

	public function testRenderWithPluginIcon(): void
	{
		// only the frontend knows the icons of plugins
		$tree = new Element('span', children: [new Icon(type: 'my-plugin-icon')]);

		$this->assertSame(
			['component' => 'k-icon', 'props' => ['type' => 'my-plugin-icon']],
			$tree->render()['children'][0]
		);
	}

	public function testTypes(): void
	{
		$this->assertContains('alert', Icon::types());
		$this->assertContains('code', Icon::types());
		$this->assertNotContains('my-plugin-icon', Icon::types());
	}
}
