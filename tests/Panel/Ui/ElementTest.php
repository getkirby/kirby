<?php

namespace Kirby\Panel\Ui;

use Kirby\TestCase;
use Kirby\Toolkit\HtmlString;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Element::class)]
class ElementTest extends TestCase
{
	public function testAttrs(): void
	{
		$element = new Element('div', [
			'aria-hidden' => true,
			'class'       => ['k-a', null, 'k-b', 'k-c' => true, 'k-d' => false],
			'data-empty'  => '',
			'data-false'  => false,
			'data-null'   => null,
			'style'       => ['color' => 'red', 'width' => null]
		]);

		$this->assertSame([
			'aria-hidden' => true,
			'class'       => 'k-a k-b k-c',
			'data-empty'  => '',
			'data-false'  => false,
			'style'       => 'color: red'
		], $element->attrs());
	}

	public function testAttrsWithEmptyClassAndStyle(): void
	{
		$element = new Element('div', [
			'class' => ['k-a' => false],
			'style' => ''
		]);

		$this->assertSame([], $element->attrs());
	}

	public function testRender(): void
	{
		$element = new Element('div');
		$this->assertSame(['tag' => 'div'], $element->render());
	}

	public function testRenderWithChildren(): void
	{
		$child   = new Element('b', children: ['<b>']);
		$element = new Element('p', ['class' => 'k-text'], ['Hello ', $child]);

		$this->assertSame([
			'tag'      => 'p',
			'attrs'    => ['class' => 'k-text'],
			'children' => [
				'Hello ',
				['tag' => 'b', 'children' => ['<b>']]
			]
		], $element->render());

		$this->assertSame('root.default.1', $child->path());
	}

	public function testRenderWithHtml(): void
	{
		$html    = new HtmlString('<b>Trusted</b>');
		$element = new Element('p', html: $html);

		$this->assertSame(['tag' => 'p', 'html' => $html], $element->render());
		$this->assertSame(
			['tag' => 'p', '<html>' => $html],
			HtmlString::resolve($element->render())
		);
	}

	public function testRenderWithHtmlStringAsChild(): void
	{
		// trusted HTML is only trusted as `html`,
		// as a child it is text like any other
		$element = new Element('p', children: [new HtmlString('<b>')]);
		$this->assertSame(['<b>'], $element->render()['children']);
	}
}
