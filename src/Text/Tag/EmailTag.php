<?php

namespace Kirby\Text\Tag;

use Kirby\Cms\Html;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Text\KirbyTag;

/**
 * Renders the `(email: …)` tag.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     7.0.0
 */
class EmailTag extends KirbyTag
{
	/**
	 * Class name(s) for the link
	 */
	#[Prop]
	public string|array|null $class = null;

	/**
	 * The `rel` attribute of the link
	 */
	#[Prop]
	public string|null $rel = null;

	/**
	 * The `target` attribute of the link, e.g. `_blank`
	 */
	#[Prop]
	public string|null $target = null;

	/**
	 * Link text, defaults to the email address
	 */
	#[Prop]
	public string|null $text = null;

	/**
	 * The `title` attribute of the link
	 */
	#[Prop]
	public string|null $title = null;

	public function render(): string
	{
		return Html::email($this->value, $this->text, [
			'class'  => $this->class,
			'rel'    => $this->rel,
			'target' => $this->target,
			'title'  => $this->title,
		]);
	}
}
