<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Button\ViewButtons;
use Kirby\Panel\Ui\Component;
use Kirby\Panel\Ui\Element;

/**
 * Mirrors `k-header` with the view buttons
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Header extends Markup
{
	public function __construct(
		public string $title,
		public ViewButtons|null $buttons = null
	) {
	}

	/**
	 * Renders the view buttons with their position as key,
	 * so that the tree stays the same from render to render
	 */
	public function buttons(): array
	{
		$buttons = $this->buttons?->render() ?? [];

		foreach ($buttons as $index => $button) {
			if (is_array($button) === true) {
				$buttons[$index]['key'] = (string)$index;
			}
		}

		return $buttons;
	}

	public function node(): Element
	{
		$buttons = $this->buttons();

		return new Element('header', ['class' => 'k-header', 'data-editable' => false], [
			new Element('h1', ['class' => 'k-header-title'], [
				new Element('span', ['class' => 'k-header-title-text'], [$this->title])
			]),
			$this->buttons !== null ? new Element('div', ['class' => 'k-header-buttons'], [
				new Component(component: 'k-view-buttons', buttons: $buttons)
			]) : null
		]);
	}
}
