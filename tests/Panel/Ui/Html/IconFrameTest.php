<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(IconFrame::class)]
class IconFrameTest extends TestCase
{
	public function testRender(): void
	{
		$frame = new IconFrame(
			icon: 'alert',
			back: 'light-dark(var(--theme-color-200), var(--theme-color-900))',
			class: 'k-item-image',
			color: 'var(--theme-color-icon)',
			cover: true,
			ratio: 'auto'
		);

		$render = $frame->render();

		$this->assertSame('figure', $render['tag']);
		$this->assertSame([
			'class'      => 'k-frame k-icon-frame k-item-image',
			'data-ratio' => 'auto',
			'style'      => '--fit: cover; --ratio: auto; --back: light-dark(var(--theme-color-200), var(--theme-color-900))'
		], $render['attrs']);
		$this->assertSame('alert', $render['children'][0]['attrs']['data-type']);
		$this->assertSame('color: var(--theme-color-icon)', $render['children'][0]['attrs']['style']);
	}

	public function testRenderDefaults(): void
	{
		$render = new IconFrame(icon: 'alert', theme: 'negative')->render();

		$this->assertSame([
			'class'      => 'k-frame k-icon-frame',
			'data-theme' => 'negative',
			'style'      => '--fit: contain'
		], $render['attrs']);
	}
}
