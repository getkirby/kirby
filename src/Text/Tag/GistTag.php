<?php

namespace Kirby\Text\Tag;

use Kirby\Cms\Html;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Text\KirbyTag;

/**
 * Renders the `(gist: …)` tag.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     7.0.0
 */
class GistTag extends KirbyTag
{
	/**
	 * Name of a single file of the gist to embed
	 */
	#[Prop]
	public string|null $file = null;

	public function render(): string
	{
		return Html::gist($this->value, $this->file);
	}
}
