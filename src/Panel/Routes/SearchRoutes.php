<?php

namespace Kirby\Panel\Routes;

use Closure;
use Kirby\Cms\App;

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 */
class SearchRoutes extends Routes
{
	protected static string $prefix = 'search';
	protected static string $type = 'search';

	/**
	 * Wraps the given query action with additional
	 * controller code to fetch arguments from the request
	 */
	public function action(Closure $action): Closure
	{
		return function () use ($action) {
			$kirby   = App::instance();
			$request = $kirby->request();
			$query   = $request->string('query', '');
			$default = $kirby->option('panel.search.limit', 10);
			$limit   = $request->int('limit', $default);
			$page    = $request->int('page', 1);

			// values below 1 fall back to the defaults as well
			return $action(
				$query,
				$limit > 0 ? $limit : $default,
				$page > 0 ? $page : 1
			);
		};
	}

	public function toArray(): array
	{
		$routes = [];

		foreach ($this->routes as $name => $params) {
			$params   = $this->params($params, 'query');
			$routes[] = $this->route(
				pattern: $this->pattern($name),
				action:  $this->action($params['load'])
			);
		}

		return $routes;
	}
}
