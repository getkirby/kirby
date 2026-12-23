<?php

namespace Kirby\Cms;

use Kirby\Filesystem\F;
use Kirby\Http\Route;

/**
 * Generates the language routes for the Kirby router
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class LanguageRoutes
{
	/**
	 * Creates the routes for all languages
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function create(App $kirby): array
	{
		// start with the route for the home page
		$routes = [static::home($kirby)];

		// Kirby's base url
		$baseurl = $kirby->url();

		foreach ($kirby->languages() as $language) {
			// ignore languages with a different base url
			if ($language->baseUrl() !== $baseurl) {
				continue;
			}

			// redirect the home page folder to the home page
			$routes[] = [
				'pattern' => ltrim($language->path() . '/' . $kirby->option('home', 'home'), '/'),
				'method'  => 'ALL',
				'env'     => 'site',
				'action'  => fn () => $kirby
					->response()
					->redirect($language->url(), inherit: true)
			];

			$routes[] = [
				'pattern' => $language->pattern(),
				'method'  => 'ALL',
				'env'     => 'site',
				'action'  => function ($path = null) use ($kirby, $language, $baseurl) {
					$result = $language->router()->call($path);

					// explicitly test for null as $result can
					// contain falsy values that should still be returned
					if ($result !== null) {
						return $result;
					}

					// a language without URL prefix matches any path;
					// if the path belongs to the URL prefix of another
					// language, that language stays the current one
					if ($language->path() === '') {
						$matched = $kirby->languages()
							->filter('baseurl', $baseurl)
							->findByPath($path);

						if ($matched !== null) {
							$kirby->setCurrentTranslation($matched->code());
							$kirby->setCurrentLanguage($matched->code());
						}
					}

					// jump through to the fallback if nothing
					// can be found for this language
					/** @var Route $this */
					$this->next();
				}
			];
		}

		$routes[] = static::fallback($kirby);

		return $routes;
	}

	/**
	 * Create the fallback route
	 * for unprefixed default language URLs.
	 *
	 * @return array<string, mixed>
	 */
	public static function fallback(App $kirby): array
	{
		return [
			'pattern' => '(:all)',
			'method'  => 'ALL',
			'env'     => 'site',
			'action'  => function (string $path) use ($kirby) {
				// check for content representations or files
				$extension = F::extension($path);

				// try to redirect prefixed pages
				if (
					$extension === '' &&
					$page = $kirby->page($path)
				) {
					$url = $kirby->request()->url([
						'query'    => null,
						'params'   => null,
						'fragment' => null
					]);

					if ($url->toString() !== $page->url()) {
						// redirect to the translated page directly if the
						// translation exists and language detection is enabled
						$lang = $kirby->detectedLanguage()->code();

						if (
							$kirby->option('languages.detect') !== true ||
							$page->translation($lang)->exists() === false
						) {
							$lang = null;
						}

						return $kirby
							->response()
							->redirect($page->url($lang), inherit: true);
					}
				}

				return $kirby->language()->router()->call($path);
			}
		];
	}

	/**
	 * Create the home page route
	 *
	 * @return array<string, mixed>
	 */
	public static function home(App $kirby): array
	{
		return [
			'pattern' => '',
			'method'  => 'ALL',
			'env'     => 'site',
			'action'  => function () use ($kirby) {
				// find all languages with the same base url as the current installation
				$languages = $kirby->languages()->filter(
					'baseurl',
					$kirby->url()
				);

				// if there's no language with a matching base url,
				// redirect to the default language
				if ($languages->count() === 0) {
					return $kirby
						->response()
						->redirect($kirby->defaultLanguage()->url(), inherit: true);
				}

				// if there's just one language,
				// we take that to render the home page
				$currentLanguage = match ($languages->count()) {
					1       => $languages->first(),
					default => $kirby->defaultLanguage()
				};

				// language detection on the home page with / as URL
				if ($kirby->url() !== $currentLanguage->url()) {
					$language = match ($kirby->option('languages.detect')) {
						true    => $kirby->detectedLanguage(),
						default => $currentLanguage
					};

					return $kirby
						->response()
						->redirect($language->url(), inherit: true);
				}

				// render the home page of the current language
				return $currentLanguage->router()->call();
			}
		];
	}
}
