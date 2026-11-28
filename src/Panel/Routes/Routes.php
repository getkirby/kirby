<?php

namespace Kirby\Panel\Routes;

use Closure;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Panel\Area;
use Kirby\Panel\Controller\Controller;
use Kirby\Toolkit\A;

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 */
abstract class Routes
{
	protected static string $prefix = '/';
	protected static string $type = '';

	public function __construct(
		protected Area $area,
		protected array $routes,
	) {
	}

	/**
	 * Resolves a route's action controller
	 */
	public function controller(array $params): array
	{
		if ($controller = $params['action'] ?? null) {
			if (is_string($controller) === true) {
				$controller = $this->controllerFromClass($controller);
			}

			$params['load']   ??= $this->controllerHandler($controller, 'load');
			$params['submit'] ??= $this->controllerHandler($controller, 'submit', false);
		}

		return $params;
	}

	/**
	 * Creates a controller closure from a Controller class name
	 *
	 * @param class-string<Controller> $class
	 */
	protected function controllerFromClass(string $class): Closure
	{
		// resolve the class lazily to not autoload
		// every controller of every area
		return function (...$args) use ($class) {
			// Ensure controller uses the correct interface
			$expect = 'Kirby\Panel\Controller\\' . ucfirst(static::$type) . 'Controller';

			if (is_subclass_of($class, $expect) === false) {
				throw new InvalidArgumentException(
					message: 'Invalid controller class "' . $class . '" expected child of"' . $expect . '"'
				);
			}

			// Use factory method if available
			$factory = [$class, 'factory'];

			if (is_callable($factory) === true) {
				return $factory(...$args);
			}

			return new $class(...$args);
		};
	}

	/**
	 * Creates a route handler closure which handles
	 * array results as well as resolving a controller object
	 */
	protected function controllerHandler(
		Closure|Controller|array $controller,
		string $method,
		bool $preserve = true
	): Closure {
		return function (...$args) use ($controller, $method, $preserve) {
			if ($controller instanceof Closure) {
				$controller = $controller(...$args);
			}

			if ($controller instanceof Controller) {
				return $controller->$method();
			}

			if ($preserve === true) {
				return $controller;
			}

			return true;
		};
	}

	public function params(
		Closure|string|array $params,
		string|null $action = null
	): array {
		// support direct handler
		if ($params instanceof Closure || is_string($params) === true) {
			$params = [
				'action' => $params
			];
		}

		// support old action handler
		if ($action && isset($params[$action]) === true) {
			$params['action'] ??= $params[$action];
		}

		// add controller from class name
		$params = $this->controller($params);

		// map action to load handler
		$params['load'] ??= $params['action'] ?? null;

		return $params;
	}

	/**
	 * Builds the full routing pattern with the given prefix
	 */
	public function pattern(
		string|array $pattern
	): string|array {
		if (is_array($pattern) === true) {
			return A::map($pattern, $this->pattern(...));
		}

		return trim(static::$prefix . '/' . $pattern, '/');
	}

	/**
	 * Creates a single route and injects
	 * type and a area id
	 */
	public function route(
		array|string $pattern,
		Closure $action,
		string $method = 'GET',
		bool $auth = true,
	) {
		return [
			'auth'    => $auth,
			'pattern' => $pattern,
			'type'    => static::$type,
			'area'    => $this->area->id(),
			'method'  => $method,
			'action'  => $action
		];
	}

	abstract public function toArray(): array;
}
