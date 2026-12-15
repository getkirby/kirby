<?php

namespace Kirby\Panel\Ui;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

class EmptyComponent extends Component
{
	public function render(): array|null
	{
		return null;
	}
}

#[CoversClass(Node::class)]
class NodeTest extends TestCase
{
	public function testPath(): void
	{
		$node = new Element('div');
		$this->assertNull($node->path());

		// a node without children is no tree
		$node->render();
		$this->assertNull($node->path());

		$node->slot('default', 'Text')->render();
		$this->assertSame('root', $node->path());
	}

	public function testRenderSlotsWithEmptyChild(): void
	{
		$empty = new EmptyComponent(component: 'k-empty');
		$child = new Element('span');
		$node  = new Element('div', children: [$empty, $child]);

		$this->assertSame([
			'tag'      => 'div',
			'children' => [['tag' => 'span']]
		], $node->render());

		// no gap: the next child takes over the position
		$this->assertSame('root.default.0', $child->path());
	}

	public function testRenderSlotsWithStringable(): void
	{
		$node = new Element('div', children: [new Element('b', children: ['A']), 1]);
		$this->assertSame(['tag' => 'b', 'children' => ['A']], $node->render()['children'][0]);
	}

	public function testSlots(): void
	{
		$node = new Element('div');
		$this->assertSame([], $node->slots());

		$node->slot('default', null);
		$this->assertSame([], $node->slots());
	}
}
