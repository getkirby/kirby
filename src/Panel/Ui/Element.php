<?php

namespace Kirby\Panel\Ui;

use Kirby\Toolkit\HtmlString;

/**
 * HTML element in a Panel UI tree, rendered as plain
 * element by the frontend without a Vue component
 *
 * ```php
 * new Element('dl', ['class' => 'k-stats'], [
 *     new Element('dt', children: ['Pages'])
 * ]);
 * ```
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Element extends Node
{
	/**
	 * @param $attrs Class lists and style maps get joined, `null` values are dropped
	 * @param $children Child nodes and texts
	 * @param $html Trusted HTML in place of children
	 */
	public function __construct(
		public string $tag,
		public array $attrs = [],
		array $children = [],
		public HtmlString|null $html = null
	) {
		$this->slot('default', $children);
	}

	/**
	 * Returns the attributes in the shape
	 * that the frontend renders them
	 */
	public function attrs(): array
	{
		$attrs = [];

		foreach ($this->attrs as $name => $value) {
			$attrs[$name] = match (true) {
				$name === 'class' && is_array($value) => static::classes($value),
				$name === 'style' && is_array($value) => static::styles($value),
				default                               => $value
			};
		}

		// an empty class or style list is no attribute at all
		if (($attrs['class'] ?? null) === '') {
			unset($attrs['class']);
		}

		if (($attrs['style'] ?? null) === '') {
			unset($attrs['style']);
		}

		return array_filter($attrs, fn ($value) => $value !== null);
	}

	/**
	 * Joins a class list; keys with a boolean value
	 * are conditional classes
	 */
	protected static function classes(array $classes): string
	{
		$list = [];

		foreach ($classes as $key => $value) {
			if (is_string($key) === true) {
				if ($value === true) {
					$list[] = $key;
				}

				continue;
			}

			if ($value !== null && $value !== '') {
				$list[] = $value;
			}
		}

		return implode(' ', $list);
	}

	public function render(): array
	{
		$node  = ['tag' => $this->tag];
		$attrs = $this->attrs();
		$slots = $this->renderSlots();

		if ($attrs !== []) {
			$node['attrs'] = $attrs;
		}

		if ($this->html !== null) {
			$node['html'] = $this->html;
		}

		if (isset($slots['default']) === true) {
			$node['children'] = $slots['default'];
		}

		return $node;
	}

	/**
	 * Joins a style map; `null` values are dropped
	 */
	protected static function styles(array $styles): string
	{
		$list = [];

		foreach ($styles as $property => $value) {
			if ($value !== null && $value !== '') {
				$list[] = $property . ': ' . $value;
			}
		}

		return implode('; ', $list);
	}
}
