<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Button::class)]
class ButtonTest extends TestCase
{
	public function testRender(): void
	{
		$render = new Button(text: 'Save', theme: 'positive')->render();

		$this->assertSame('button', $render['tag']);
		$this->assertSame([
			'aria-label'      => 'Save',
			'data-responsive' => false,
			'data-theme'      => 'positive',
			'class'           => 'k-button',
			'data-has-icon'   => false,
			'data-has-text'   => true,
			'type'            => 'button'
		], $render['attrs']);
		$this->assertSame([
			['tag' => 'span', 'attrs' => ['class' => 'k-button-text'], 'children' => ['Save']]
		], $render['children']);
	}

	public function testRenderWithElementAndChildren(): void
	{
		$render = new Button(element: 'span', icon: 'check', size: 'xs', children: ['Valid'])->render();

		$this->assertSame('span', $render['tag']);
		$this->assertArrayNotHasKey('type', $render['attrs']);
		$this->assertSame('xs', $render['attrs']['data-size']);
		$this->assertTrue($render['attrs']['data-has-icon']);
		$this->assertSame('k-button-icon', $render['children'][0]['attrs']['class']);
		$this->assertSame(['Valid'], $render['children'][1]['children']);
	}

	public function testRenderWithLink(): void
	{
		$render = new Button(link: 'https://getkirby.com', target: '_blank', text: 'Kirby')->render();

		$this->assertSame('a', $render['tag']);
		$this->assertSame('k-link k-button', $render['attrs']['class']);
		$this->assertSame('_blank', $render['attrs']['target']);
	}

	public function testRenderWithPanelLink(): void
	{
		$render = new Button(link: '/system', icon: 'refresh', title: 'Retry')->render();

		$this->assertSame('k-link', $render['component']);
		$this->assertSame('/system', $render['props']['to']);
		$this->assertSame('k-button', $render['props']['class']);
		$this->assertSame('Retry', $render['props']['aria-label']);
		$this->assertSame('Retry', $render['props']['title']);
	}
}
