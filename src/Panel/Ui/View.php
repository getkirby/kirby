<?php

namespace Kirby\Panel\Ui;

use Kirby\Panel\Ui\Button\ViewButtons;
use Stringable;

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class View extends Component
{
	public function __construct(
		string $component,
		public ViewButtons|array $buttons = [],
		public array $breadcrumb = [],
		string|null $class = null,
		public string|null $search = null,
		string|null $style = null,
		public string|null $title = null,
		...$attrs
	) {
		parent::__construct(...[
			...$attrs,
			'component' => $component,
			'class'     => $class,
			'style'     => $style
		]);
	}

	public function buttons(): ViewButtons
	{
		if ($this->buttons instanceof ViewButtons === false) {
			return new ViewButtons($this->buttons);
		}

		return $this->buttons;
	}

	/**
	 * Adds the main content of a view composed as UI tree
	 * @since 7.0.0
	 */
	public function default(Node|Stringable|string|array|null ...$children): static
	{
		return $this->slot('default', ...$children);
	}

	public function props(): array
	{
		// a composed view renders its buttons and title in its tree;
		// as props they would end up as attributes on the wrapper
		if ($this->slots !== []) {
			return parent::props();
		}

		return [
			...parent::props(),
			'buttons' => $this->buttons()->render(),
			'title'   => $this->title
		];
	}

	public function render(): array
	{
		$view = [
			...parent::render() ?? [],
			'breadcrumb' => $this->breadcrumb
		];

		// only set search and title if they exist;
		// this will let the vue component define
		// a proper default values
		if ($this->search) {
			$view['search'] = $this->search;
		}

		if ($this->title) {
			$view['title'] = $this->title;
		}

		return $view;
	}
}
