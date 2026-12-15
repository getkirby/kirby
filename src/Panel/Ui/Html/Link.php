<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Http\Url;
use Kirby\Panel\Ui\Component;
use Kirby\Panel\Ui\Element;
use Kirby\Panel\Ui\Node;

/**
 * Mirrors `k-link`; links to Panel views are
 * rendered by `k-link` itself, as it routes them
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Link extends Markup
{
	/**
	 * @param $attrs Further attributes, e.g. classes of a button
	 * @param $children Content of the link
	 */
	public function __construct(
		public string|null $to = null,
		public array $attrs = [],
		array $children = [],
		public bool $disabled = false,
		public string|null $rel = null,
		public string|null $target = null,
		public string|null $title = null
	) {
		$this->slot('default', $children);
	}

	/**
	 * Mirrors the `href` that `k-link` computes
	 * for links outside of the Panel
	 */
	public function href(): string
	{
		$to = $this->to ?? '';

		if (Url::hasDangerousScheme($to) === true) {
			return '';
		}

		if (
			str_contains($to, '@') === true &&
			str_contains($to, '/') === false &&
			str_starts_with($to, 'mailto:') === false
		) {
			return 'mailto:' . $to;
		}

		return $to;
	}

	/**
	 * Whether the link opens a Panel view
	 */
	public function isRoutable(): bool
	{
		return
			str_starts_with($this->to ?? '', '/') === true &&
			str_starts_with($this->to, '//') === false &&
			$this->target === null;
	}

	public function node(): Node
	{
		$children = $this->slots['default'] ?? [];
		$class    = ['k-link', ...(array)($this->attrs['class'] ?? [])];

		if ($this->to === null || $this->to === '' || $this->disabled === true) {
			return new Element('span', [
				...$this->attrs,
				'title'         => $this->title,
				'class'         => $class,
				'aria-disabled' => ''
			], $children);
		}

		if ($this->isRoutable() === true) {
			$link = new Component(...[
				...$this->attrs,
				'component' => 'k-link',
				'class'     => Element::classes((array)($this->attrs['class'] ?? [])) ?: null,
				'rel'       => $this->rel,
				'title'     => $this->title,
				'to'        => $this->to
			]);

			return $link->slot('default', $children);
		}

		return new Element('a', [
			...$this->attrs,
			'href'   => $this->href(),
			'rel'    => $this->target === '_blank' ? 'noreferrer noopener' : $this->rel,
			'target' => $this->target,
			'title'  => $this->title,
			'class'  => $class
		], $children);
	}
}
