<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Link::class)]
class LinkTest extends TestCase
{
	public function testHref(): void
	{
		$this->assertSame('https://getkirby.com', new Link(to: 'https://getkirby.com')->href());
		$this->assertSame('mailto:mail@getkirby.com', new Link(to: 'mail@getkirby.com')->href());
		$this->assertSame('mailto:mail@getkirby.com', new Link(to: 'mailto:mail@getkirby.com')->href());
		$this->assertSame('', new Link(to: 'javascript:alert(1)')->href());
	}

	public function testIsRoutable(): void
	{
		$this->assertTrue(new Link(to: '/system')->isRoutable());
		$this->assertFalse(new Link(to: '/system', target: '_blank')->isRoutable());
		$this->assertFalse(new Link(to: '//getkirby.com')->isRoutable());
		$this->assertFalse(new Link(to: 'https://getkirby.com')->isRoutable());
		$this->assertFalse(new Link()->isRoutable());
	}

	public function testRender(): void
	{
		$link = new Link(
			to: 'https://getkirby.com',
			attrs: ['class' => 'k-stat', 'data-theme' => 'positive'],
			children: ['Kirby'],
			target: '_blank'
		);

		$this->assertSame([
			'tag'   => 'a',
			'attrs' => [
				'class'      => 'k-link k-stat',
				'data-theme' => 'positive',
				'href'       => 'https://getkirby.com',
				'rel'        => 'noreferrer noopener',
				'target'     => '_blank'
			],
			'children' => ['Kirby']
		], $link->render());
	}

	public function testRenderDisabled(): void
	{
		$this->assertSame([
			'tag'      => 'span',
			'attrs'    => ['class' => 'k-link', 'aria-disabled' => ''],
			'children' => ['Kirby']
		], new Link(children: ['Kirby'])->render());

		$link = new Link(to: 'https://getkirby.com', disabled: true);
		$this->assertSame('span', $link->render()['tag']);
	}

	public function testRenderRoutable(): void
	{
		// Panel links need `k-link` to open views without a reload
		$link = new Link(to: '/system', attrs: ['class' => 'k-button'], children: ['System']);

		$this->assertSame([
			'component' => 'k-link',
			'props'     => [
				'class' => 'k-button',
				'to'    => '/system'
			],
			'slots' => ['default' => ['System']]
		], $link->render());
	}
}
