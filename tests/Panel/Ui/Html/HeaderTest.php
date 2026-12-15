<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use Kirby\Panel\Ui\Button\ViewButtons;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Header::class)]
class HeaderTest extends TestCase
{
	public function testButtons(): void
	{
		$header = new Header(
			title: 'System',
			buttons: new ViewButtons([['text' => 'A'], '-', ['text' => 'B']])
		);

		$buttons = $header->buttons();

		// the same keys on every render keep the tree the same
		$this->assertSame('0', $buttons[0]['key']);
		$this->assertSame('-', $buttons[1]);
		$this->assertSame('2', $buttons[2]['key']);
		$this->assertSame($buttons, $header->buttons());
	}

	public function testRender(): void
	{
		$header = new Header(
			title: 'System',
			buttons: new ViewButtons([['text' => 'A']])
		);

		$render = $header->render();

		$this->assertSame('header', $render['tag']);
		$this->assertSame(['class' => 'k-header', 'data-editable' => false], $render['attrs']);
		$this->assertSame([
			'tag'      => 'h1',
			'attrs'    => ['class' => 'k-header-title'],
			'children' => [
				['tag' => 'span', 'attrs' => ['class' => 'k-header-title-text'], 'children' => ['System']]
			]
		], $render['children'][0]);

		$buttons = $render['children'][1];
		$this->assertSame(['class' => 'k-header-buttons'], $buttons['attrs']);
		$this->assertSame('k-view-buttons', $buttons['children'][0]['component']);
		$this->assertSame('A', $buttons['children'][0]['props']['buttons'][0]['props']['text']);
	}

	public function testRenderWithoutButtons(): void
	{
		$render = new Header(title: 'System')->render();
		$this->assertCount(1, $render['children']);

		// like the buttons slot of `k-header`, even if it stays empty
		$render = new Header(title: 'System', buttons: new ViewButtons([]))->render();
		$this->assertSame('k-header-buttons', $render['children'][1]['attrs']['class']);
	}
}
