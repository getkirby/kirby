<?php

namespace Kirby\Panel\Ui;

use Kirby\Cms\App;
use Kirby\Http\Router as BaseRouter;
use Kirby\Toolkit\I18n;

/**
 * Rebuilds the UI tree of a Panel view and finds
 * the smallest set of nodes that changed between two renders
 *
 * Nodes carry no ids: a node's path is its position,
 * e.g. `root.default.1.default.0`, which both sides
 * derive while they walk the tree. Only patches name paths.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Tree
{
	/**
	 * Renders the view at the given Panel path, e.g. `system?tab=x`,
	 * as the client would get it; `null` without a signed-in user
	 * or if the view isn't a tree
	 */
	public static function build(string $path): array|null
	{
		[$path, $query] = [...explode('?', $path, 2), ''];
		parse_str($query, $query);

		$app  = App::instance();
		$user = $app->user();

		// only views of signed-in users are composed
		if ($user === null) {
			return null;
		}

		$locale = I18n::locale();
		$kirby  = $app->clone(['request' => ['query' => $query]]);

		// a clone does not inherit the signed-in user,
		// the Panel translation or the content language
		$kirby->impersonate($user->id());
		$kirby->setCurrentTranslation($locale);
		$kirby->setCurrentLanguage($app->language()?->code());

		try {
			$view = BaseRouter::execute(
				path: trim($path, '/'),
				method: 'GET',
				routes: $kirby->panel()->router()->routes(),
				callback: function ($route) use ($kirby) {
					$auth = $route->attributes()['auth'] ?? true;
					$area = $route->attributes()['area'] ?? null;
					$type = $route->attributes()['type'] ?? 'view';

					// the header must not open any other route,
					// nor any view the user cannot access
					if ($type !== 'view') {
						return null;
					}

					if ($auth !== false) {
						$kirby->panel()->access()->area($area, throws: true);
					}

					return $route->action()->call($route, ...$route->arguments());
				}
			);

			if ($view instanceof View === false || $view->slots() === []) {
				return null;
			}

			return $view->render();
		} finally {
			// the clone made itself the global instance
			// and reset the translation
			App::instance($app);
			$app->setCurrentTranslation($locale);
		}
	}

	/**
	 * Returns the child nodes of a rendered node per slot;
	 * element children count as `default` slot
	 */
	protected static function children(array|string $node): array
	{
		if (is_string($node) === true) {
			return [];
		}

		if (isset($node['children']) === true) {
			return ['default' => $node['children']];
		}

		return $node['slots'] ?? [];
	}

	/**
	 * Collects the nodes that differ between two renders as
	 * `path => node`. A node is replaced as a whole when anything
	 * but its children changed, or their number; otherwise
	 * the walk descends into its children.
	 */
	public static function compare(
		array|string $before,
		array|string $after,
		string $path = 'root'
	): array {
		if ($before === $after) {
			return [];
		}

		if (
			static::identity($before) !== static::identity($after) ||
			static::own($before) !== static::own($after) ||
			static::layout($before) !== static::layout($after)
		) {
			return [$path => $after];
		}

		$patch  = [];
		$before = static::children($before);

		foreach (static::children($after) as $slot => $children) {
			foreach ($children as $index => $child) {
				$patch = [
					...$patch,
					...static::compare(
						$before[$slot][$index],
						$child,
						$path . '.' . $slot . '.' . $index
					)
				];
			}
		}

		return $patch;
	}

	/**
	 * Returns what kind of node it is
	 */
	protected static function identity(array|string $node): string
	{
		if (is_string($node) === true) {
			return '#text';
		}

		return $node['component'] ?? $node['tag'];
	}

	/**
	 * Returns the slots of a node with the number of their
	 * children; any other change is found further down
	 */
	protected static function layout(array|string $node): array
	{
		return array_map(count(...), static::children($node));
	}

	/**
	 * Returns everything of a node but its children,
	 * encoded the way the client receives it
	 */
	protected static function own(array|string $node): string
	{
		if (is_string($node) === true) {
			return $node;
		}

		unset($node['children'], $node['slots']);

		return json_encode($node);
	}
}
