<?php

namespace Kirby\Panel\Ui;

use Stringable;

/**
 * Node of a Panel UI tree: a Vue component,
 * an HTML element or a component made of either
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
abstract class Node
{
	/**
	 * Position in the tree, e.g. `root.default.1`;
	 * set by the parent while the tree renders
	 */
	protected string|null $path = null;

	/**
	 * Child nodes and texts per slot name
	 */
	protected array $slots = [];

	/**
	 * Returns the position in the tree
	 * once the tree has been rendered
	 */
	public function path(): string|null
	{
		return $this->path;
	}

	abstract public function render(): array|null;

	/**
	 * Renders all slots and gives each child its position
	 */
	protected function renderSlots(): array
	{
		if ($this->slots === []) {
			return [];
		}

		// a node with children roots a tree,
		// unless a parent has already placed it in one
		$this->path ??= 'root';

		$slots = [];

		foreach ($this->slots as $name => $children) {
			foreach ($children as $child) {
				if ($child instanceof Node === false) {
					$slots[$name][] = (string)$child;
					continue;
				}

				// children that render nothing leave no gap,
				// so the next one takes over the position
				$child->path = $this->path . '.' . $name . '.' . count($slots[$name] ?? []);

				if ($node = $child->render()) {
					$slots[$name][] = $node;
				}
			}
		}

		return $slots;
	}

	/**
	 * Adds child nodes or texts to a slot;
	 * `null` children are skipped, so conditions can stay inline
	 */
	public function slot(
		string $name,
		Node|Stringable|string|array|null ...$children
	): static {
		foreach ($children as $child) {
			foreach (is_array($child) === true ? $child : [$child] as $node) {
				if ($node !== null) {
					$this->slots[$name][] = $node;
				}
			}
		}

		return $this;
	}

	/**
	 * Returns the children of all filled slots
	 */
	public function slots(): array
	{
		return $this->slots;
	}
}
