<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;
use Kirby\Toolkit\HtmlString;

/**
 * Mirrors `k-item` with an icon image,
 * without options, selection or sorting
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Item extends Markup
{
	/**
	 * @param $image Props of the icon frame
	 */
	public function __construct(
		public HtmlString|string|null $text = null,
		public array|false $image = [],
		public HtmlString|string|null $info = null,
		public string $layout = 'list',
		public string|false|null $link = null,
		public string|null $target = null,
		public string|null $theme = null
	) {
	}

	public function node(): Element
	{
		$hasImage = $this->image !== false && $this->image !== [];
		$text     = static::html('span', [], $this->text ?? "\u{00A0}");

		return new Element('div', [
			'class'           => ['k-item', 'k-' . $this->layout . '-item'],
			'data-has-image'  => $hasImage,
			'data-layout'     => $this->layout,
			'data-selecting'  => false,
			'data-selectable' => true,
			'data-theme'      => $this->theme
		], [
			new Element('div', ['class' => 'k-item-box'], [
				$hasImage === true ? new IconFrame(...[
					'cover' => true,
					...$this->image,
					'class' => 'k-item-image',
					'ratio' => $this->layout === 'list' ? 'auto' : ($this->image['ratio'] ?? null)
				]) : null,
				new Element('div', ['class' => 'k-item-content'], [
					new Element('h3', [
						'class' => 'k-item-title',
						'title' => static::title($this->text)
					], [
						$this->link === false ? $text : new Link(
							to: $this->link,
							children: [$text],
							target: $this->target
						)
					]),
					$this->info !== null && $this->info !== '' ? static::html('p', [
						'class' => 'k-item-info',
						'title' => static::title($this->info)
					], $this->info) : null
				])
			])
		]);
	}

	/**
	 * Mirrors the title that `k-item` gives its text
	 */
	protected static function title(HtmlString|string|null $text): string
	{
		if ($text instanceof HtmlString) {
			$text = html_entity_decode(strip_tags((string)$text), ENT_QUOTES | ENT_HTML5);
		}

		return trim($text ?? '');
	}
}
