<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;
use Kirby\Panel\Ui\Node;
use Kirby\Toolkit\HtmlString;

/**
 * UI component that renders as HTML elements, mirroring the
 * markup of the matching Vue component. It falls back to a
 * Vue component node wherever behaviour is needed.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
abstract class Markup extends Node
{
	/**
	 * Mirrors `$helper.color()`; names only become `--color-*`
	 * variables when they look like one, as the server cannot
	 * ask the browser which variables exist
	 */
	protected static function color(string|null $value): string|null
	{
		if ($value === null) {
			return null;
		}

		$value = strtolower($value);

		if ($value === 'pattern') {
			return 'var(--pattern)';
		}

		if (preg_match('/^[a-z]+(-[0-9]+)?$/', $value) === 1) {
			return 'var(--color-' . $value . ')';
		}

		return $value;
	}

	/**
	 * Returns an element with trusted HTML,
	 * or with the value as text
	 */
	protected static function html(
		string $tag,
		array $attrs,
		HtmlString|string|null $value
	): Element {
		if ($value instanceof HtmlString) {
			return new Element($tag, $attrs, html: $value);
		}

		return new Element($tag, $attrs, [$value ?? '']);
	}

	/**
	 * Returns the node tree the component renders as
	 */
	abstract public function node(): Node|null;

	public function render(): array|null
	{
		$node = $this->node();

		if ($node === null) {
			return null;
		}

		// the tree takes the place of this component
		$node->path = $this->path;

		return $node->render();
	}
}
