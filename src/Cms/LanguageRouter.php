<?php

namespace Kirby\Cms;

use Exception;
use Kirby\Exception\NotFoundException;
use Kirby\Http\Router;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;
use Kirby\Uuid\Permalink;

/**
 * The language router is used internally
 * to handle language-specific (scoped) routes
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class LanguageRouter
{
	protected Router|null $router = null;

	/**
	 * Creates a new language router instance
	 * for the given language
	 */
	public function __construct(
		protected Language $language
	) {
	}

	/**
	 * Wrapper around the Router::call method
	 * that injects the Language instance and
	 * if needed also the Page as arguments.
	 */
	public function call(string|null $path = null): mixed
	{
		$language       = $this->language;
		$kirby          = $language->kirby();
		$this->router ??= new Router($this->routes());

		try {
			return $this->router->call($path, $kirby->request()->method(), function ($route) use ($kirby, $language) {
				$kirby->setCurrentTranslation($language);
				$kirby->setCurrentLanguage($language);

				if ($page = $route->page()) {
					return $route->action()->call(
						$route,
						$language,
						$page,
						...$route->arguments()
					);
				}

				return $route->action()->call(
					$route,
					$language,
					...$route->arguments()
				);
			});
		} catch (Exception) {
			return $kirby->resolve($path, $language->code());
		}
	}

	/**
	 * Fetches all scoped routes for the
	 * current language from the Kirby instance
	 *
	 * @return list<array<string, mixed>>
	 * @throws NotFoundException If the page of a page-scoped route does not exist
	 */
	public function routes(): array
	{
		$language = $this->language;
		$kirby    = $language->kirby();
		$routes   = $kirby->routes();

		// only keep the scoped language routes
		$routes = array_values(array_filter($routes, function ($route) use ($language): bool {
			// no language scope
			if (empty($route['language']) === true) {
				return false;
			}

			// wildcard
			if ($route['language'] === '*') {
				return true;
			}

			// get all applicable languages
			$languages = Str::split(strtolower($route['language']), '|');

			// validate the language
			return in_array($language->code(), $languages, true) === true;
		}));

		// add the page-scope if necessary
		foreach ($routes as $index => $route) {
			if ($pageId = ($route['page'] ?? null)) {
				$page = $kirby->page($pageId);

				if ($page === null) {
					throw new NotFoundException(
						message: 'The page "' . $pageId . '" does not exist'
					);
				}

				// convert string patterns to arrays
				$patterns = A::wrap($route['pattern']);

				// prefix all patterns with the page slug
				$patterns = A::map(
					$patterns,
					fn ($pattern) => $page->uri($language) . '/' . $pattern
				);

				// re-inject the pattern and the full page object
				$routes[$index]['pattern'] = $patterns;
				$routes[$index]['page']    = $page;
			}
		}

		// Language-specific UUID URLs
		$routes[] = [
			'pattern' => '@/(page|file)/(:all)',
			'method'  => 'ALL',
			'env'     => 'site',
			'action'  => function (string $languageCode, string $type, string $id) use ($kirby, $language): Responder|false {
				$permalink = Permalink::for($type . '://' . $id);

				// try to resolve to model, but only from UUID cache;
				// this ensures that only existing UUIDs can be queried
				// and attackers can't force Kirby to go through the whole
				// site index with a non-existing UUID
				if ($model = $permalink?->model(true)) {
					// files point to the media folder, so only pages keep
					// the query and params of the request
					return $kirby
						->response()
						->redirect(
							$model->url($language->code()),
							inherit: $type === 'page'
						);
				}

				return false;
			}
		];

		return $routes;
	}
}
