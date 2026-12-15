<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;
use Kirby\Toolkit\I18n;

/**
 * Mirrors `k-label` as used for section headlines
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Label extends Markup
{
	public function __construct(
		public string $text,
		public string|null $link = null,
		public string|null $title = null,
		public string $type = 'section'
	) {
	}

	public function node(): Element
	{
		$text    = new Element('span', ['class' => 'k-label-text'], [$this->text]);
		$invalid = $this->type . '.invalid';

		return new Element('h2', [
			'class'         => ['k-label', 'k-' . $this->type . '-label'],
			'data-has-diff' => false,
			'title'         => $this->title
		], [
			$this->link !== null ? new Link(to: $this->link, children: [$text]) : $text,
			new Element('abbr', [
				// like `$t()`, a missing key falls back to the key
				'title'      => I18n::translate($invalid, $invalid),
				'data-theme' => 'negative',
				'class'      => 'k-label-invalid'
			], ['×'])
		]);
	}
}
