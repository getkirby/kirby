<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use Kirby\Toolkit\HtmlString;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Item::class)]
#[CoversClass(Items::class)]
class ItemTest extends TestCase
{
	public function testRender(): void
	{
		$item = new Item(
			text: 'The <b>content</b> folder',
			image: ['icon' => 'folder', 'back' => 'black'],
			info: 'Info',
			link: 'https://getkirby.com/security',
			target: '_blank',
			theme: 'negative'
		);

		$render = $item->render();

		$this->assertSame([
			'class'           => 'k-item k-list-item',
			'data-has-image'  => true,
			'data-layout'     => 'list',
			'data-selecting'  => false,
			'data-selectable' => true,
			'data-theme'      => 'negative'
		], $render['attrs']);

		[$image, $content] = $render['children'][0]['children'];
		$this->assertSame('k-frame k-icon-frame k-item-image', $image['attrs']['class']);
		$this->assertSame('auto', $image['attrs']['data-ratio']);

		[$title, $info] = $content['children'];
		$this->assertSame(['class' => 'k-item-title', 'title' => 'The <b>content</b> folder'], $title['attrs']);
		$this->assertSame('_blank', $title['children'][0]['attrs']['target']);

		// plain text stays text
		$this->assertSame(
			['tag' => 'span', 'children' => ['The <b>content</b> folder']],
			$title['children'][0]['children'][0]
		);

		$this->assertSame(['tag' => 'p', 'attrs' => ['class' => 'k-item-info', 'title' => 'Info'], 'children' => ['Info']], $info);
	}

	public function testRenderItems(): void
	{
		$items  = new Items(items: [new Item(text: 'A'), new Item(text: 'B')]);
		$render = $items->render();

		$this->assertSame([
			'class'       => 'k-items k-list-items',
			'data-layout' => 'list',
			'data-size'   => 'medium'
		], $render['attrs']);
		$this->assertCount(2, $render['children']);
	}

	public function testRenderWithHtml(): void
	{
		$item = new Item(
			text: new HtmlString('The <code>content</code> &amp; folder'),
			image: false,
			link: false
		);

		$render = $item->render();
		$title  = $render['children'][0]['children'][0]['children'][0];

		$this->assertFalse($render['attrs']['data-has-image']);
		$this->assertSame('The content & folder', $title['attrs']['title']);
		$this->assertSame('span', $title['children'][0]['tag']);
		$this->assertSame('The <code>content</code> &amp; folder', (string)$title['children'][0]['html']);
	}

	public function testRenderWithoutText(): void
	{
		$render = new Item(link: false)->render();
		$title  = $render['children'][0]['children'][0]['children'][0];

		$this->assertSame(["\u{00A0}"], $title['children'][0]['children']);
	}
}
