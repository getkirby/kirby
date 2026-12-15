<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Stat::class)]
#[CoversClass(Stats::class)]
class StatTest extends TestCase
{
	public function testRender(): void
	{
		$render = new Stat(label: 'PHP', value: '8.5.0', icon: 'code', info: 'Info')->render();

		$this->assertSame('div', $render['tag']);
		$this->assertSame(['class' => 'k-stat'], $render['attrs']);

		[$label, $value, $info] = $render['children'];
		$this->assertSame('k-stat-label', $label['attrs']['class']);
		$this->assertSame('code', $label['children'][0]['attrs']['data-type']);
		$this->assertSame('PHP', $label['children'][1]);
		$this->assertSame(['tag' => 'dd', 'attrs' => ['class' => 'k-stat-value'], 'children' => ['8.5.0']], $value);
		$this->assertSame(['tag' => 'dd', 'attrs' => ['class' => 'k-stat-info'], 'children' => ['Info']], $info);
	}

	public function testRenderStats(): void
	{
		$stats = new Stats(
			reports: [['label' => 'PHP', 'value' => '8.5.0']],
			class: 'k-system-info',
			size: 'medium'
		);

		$render = $stats->render();

		$this->assertSame('dl', $render['tag']);
		$this->assertSame(['class' => 'k-stats k-system-info', 'data-size' => 'medium'], $render['attrs']);
		$this->assertSame('k-stat', $render['children'][0]['attrs']['class']);
	}

	public function testRenderWithDialog(): void
	{
		// stats that act need `k-stat`
		$stats = new Stats(reports: [
			['label' => 'License', 'value' => 'Basic', 'dialog' => 'license', 'link' => null]
		]);

		$this->assertSame([
			'component' => 'k-stat',
			'props'     => ['dialog' => 'license', 'label' => 'License', 'value' => 'Basic']
		], $stats->render()['children'][0]);
	}

	public function testRenderWithLink(): void
	{
		$render = new Stat(label: 'Version', value: '7.0.0', link: 'https://getkirby.com', theme: 'positive')->render();

		$this->assertSame('a', $render['tag']);
		$this->assertSame('k-link k-stat', $render['attrs']['class']);
		$this->assertSame('positive', $render['attrs']['data-theme']);
	}
}
