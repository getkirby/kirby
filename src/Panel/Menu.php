<?php

namespace Kirby\Panel;

use Closure;
use Kirby\Cms\App;
use Kirby\Panel\Ui\Button;
use Kirby\Panel\Ui\Component;
use Kirby\Toolkit\A;
use Kirby\Toolkit\HasI18n;

/**
 * The Menu class takes care of gathering
 * all menu entries for the Panel
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 *
 * @unstable
 */
class Menu
{
	use HasI18n;

	public Areas $areas;
	public array $config;

	protected array|null $items = null;
	protected App $kirby;

	public function __construct(
		Areas|null $areas = null,
		array|null $config = null,
		public array $permissions = [],
		public string|null $current = null
	) {
		$this->kirby = App::instance();

		// If no areas are provided, use the areas from the Panel object
		$this->areas = $areas ?? $this->kirby->panel()->areas();

		// If no config is provided, use the global config
		$config ??= $this->kirby->option('panel.menu');

		// If the config is a callback, call it with the App object
		if ($config instanceof Closure) {
			$config = $config($this->kirby);
		}

		// Use the defaults as fallback
		$this->config = $config ?? $this->defaults();
	}

	/**
	 * Returns a default menu config as fallback
	 * @since 6.0.0
	 */
	public function defaults(): array
	{
		$areas = $this->areas->keys();

		// ensure that some defaults are on top in the right order
		// (but make sure the areas are actually available)
		$defaults = array_filter(
			['site', 'languages', 'users', 'system'],
			fn ($id) => in_array($id, $areas, true)
		);

		// add all other areas after that
		return [...$defaults, ...array_diff($areas, $defaults)];
	}

	/**
	 * Checks if the access permission to a specific area is granted.
	 * Defaults to allow access.
	 */
	public function hasPermission(string $id): bool
	{
		return $this->permissions['access'][$id] ?? true;
	}

	/**
	 * Whether the menu entry should receive aria-current
	 */
	public function isCurrent(
		string $id,
		bool|Closure|null $callback = null
	): bool {
		if ($callback !== null) {
			if ($callback instanceof Closure) {
				$callback = $callback($this->current);
			}

			return $callback;
		}

		return $this->current === $id;
	}

	/**
	 * Returns a menu item object for the given props
	 * @since 6.0.0
	 */
	public function item(string $id, array $props = []): Button|null
	{
		// Check if the user has access to the area
		if ($this->hasPermission($id) === false) {
			return null;
		}

		// If item is derived from an area, get the relevant properties
		$area = $this->areas->get($id)?->menuItem() ?? [];

		// Check menu setting:
		// menu setting can be a callback
		// that returns true, false or 'disabled'
		$menu = $props['menu'] ?? $area['menu'] ?? false;

		if ($menu instanceof Closure) {
			$menu = $menu($this->areas, $this->permissions, $this->current);
		}

		// false will remove the menu item entirely
		if ($menu === false) {
			return null;
		}

		/** @var array $menu */
		$menu = match ($menu) {
			'disabled' => ['disabled' => true],
			true       => [],
			default    => $menu
		};

		$props = [...$area, ...$menu, ...$props];

		// if neither link, dialog, drawer or request are set, use id as fallback
		if (
			($props['dialog'] ?? null) === null &&
			($props['drawer'] ?? null) === null &&
			($props['request'] ?? null) === null
		) {
			$props['link'] ??= $id;
		} else {
			$props['link'] = null;
		}

		return new Button(
			id: $id,
			badge: ($props['badge'] ?? null) ?: null,
			class: $props['class'] ?? null,
			current: $this->isCurrent(
				$id,
				$props['current'] ?? null
			),
			dialog: $props['dialog'] ?? null,
			disabled: $props['disabled'] ?? false,
			drawer: $props['drawer'] ?? null,
			dropdown: $props['dropdown'] ?? null,
			icon: $props['icon'] ?? null,
			link: $props['link'] ?? null,
			request: $props['request'] ?? null,
			responsive: $props['responsive'] ?? false,
			size: $props['size'] ?? null,
			style: $props['style'] ?? null,
			target: $props['target'] ?? null,
			text: $text = $props['text'] ?? $props['label'] ?? null,
			theme: $props['theme'] ?? null,
			title: $props['title'] ?? $text,
			type: $props['type'] ?? 'button',
			variant: $props['variant'] ?? null,
		);
	}

	/**
	 * Returns all menu items
	 * @since 6.0.0
	 */
	public function items(): array
	{
		if (isset($this->items) === true) {
			return $this->items;
		}

		$items = [];

		// add all menu items from the config
		foreach ($this->config as $id => $config) {
			// [0 => '-']
			if ($config === '-') {
				$items[] = '-';
				continue;
			}

			// [0 => $id]
			// simple string id references global area definition
			if (is_numeric($id) === true) {
				$items[] = $this->item($config);
				continue;
			}

			// [$id => true]
			if ($config === true) {
				$items[] = $this->item($id);
				continue;
			}

			// [$id => [ ... ] ]
			if (is_array($config) === true) {
				// force to be shown in the menu
				$items[] = $this->item($id, ['menu' => true, ...$config]);
				continue;
			}

			// [$id => UiComponent() ]
			if ($config instanceof Component) {
				$items[] = $config;
				continue;
			}
		}

		$items[] = '-';

		// add additional menu items
		$items[] = new Button(
			id: 'changes',
			icon: 'edit-line',
			text: $this->i18n('changes'),
			dialog: 'changes'
		);

		$items[] = new Button(
			id: 'account',
			icon: 'account',
			text: $this->i18n('view.account'),
			link: 'account',
			current: $this->current === 'account',
			disabled: $this->hasPermission('account') === false
		);

		$items[] = new Button(
			id: 'logout',
			icon: 'logout',
			text: $this->i18n('logout'),
			link: 'logout'
		);

		return $this->items = array_values(array_filter($items));
	}

	/**
	 * Returns an array of all rendered menu items (component-props arrays)
	 */
	public function render(): array
	{
		return A::map(
			$this->items(),
			fn (Component|string $item) => match (true) {
				$item instanceof Component => $item->render(),
				default                    => $item
			}
		);
	}
}
