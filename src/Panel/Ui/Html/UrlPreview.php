<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;

/**
 * Mirrors `k-url-field-preview`
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class UrlPreview extends Markup
{
	/**
	 * @param $value URL or `href` and `text`
	 */
	public function __construct(
		public array|string|null $value = null
	) {
	}

	public function node(): Element
	{
		$link = is_array($this->value) === true ? ($this->value['href'] ?? null) : $this->value;
		$text = is_array($this->value) === true ? ($this->value['text'] ?? null) : $link;

		return new Element('p', [
			'class'     => 'k-url-field-preview',
			'data-link' => $link !== null && $link !== ''
		], [
			new Link(to: $link, children: [new Element('span', [], [$text])])
		]);
	}
}
