<?php

namespace Kirby\Panel\Controller\View;

use Kirby\Cms\Find;
use Kirby\Cms\Page;
use Kirby\Cms\Site;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Exception\PermissionException;
use Kirby\Http\Uri;
use Kirby\Panel\Controller\ViewController;
use Kirby\Panel\Panel;
use Kirby\Panel\Redirect;
use Kirby\Panel\Ui\Button\ViewButtons;
use Kirby\Panel\Ui\View;
use Kirby\Toolkit\A;
use Kirby\Toolkit\I18n;

/**
 * Controls the preview view
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 */
class PreviewViewController extends ViewController
{
	public function __construct(
		public Page|Site $model,
		public string $mode
	) {
		parent::__construct();
	}

	public function buttons(): ViewButtons
	{
		$defaults = ['languages', $this->model::CLASS_ALIAS . '.versions'];

		if ($this->isSite() === false) {
			array_splice($defaults, 1, 0, [$this->model::CLASS_ALIAS . '.settings']);
		}

		return ViewButtons::view(view: $this->id(), model: $this->model)->defaults(...$defaults)
			->bind(['mode' => $this->mode]);
	}

	public static function factory(string $path, string $mode): static
	{
		return new static(
			model: Find::parent($path),
			mode:  $mode
		);
	}

	public function id(): string
	{
		return $this->model::CLASS_ALIAS . '.preview';
	}

	/**
	 * Checks if the path points to the Panel or the API
	 */
	protected function isPanelOrApiPath(string $path): bool
	{
		$path = trim($path, '/');

		foreach (['api', 'panel'] as $area) {
			$slug = trim($this->kirby->option($area . '.slug', $area), '/');

			if ($path === $slug || str_starts_with($path, $slug . '/') === true) {
				return true;
			}
		}

		return false;
	}

	protected function isSite(): bool
	{
		return match (true) {
			$this->model instanceof Site => true,
			$this->model instanceof Page => false
		};
	}

	public function load(): View
	{
		// handle redirect if view was reloaded with a redirect URL
		// after navigating to a different page inside the preview browser
		if ($redirect = $this->redirect()) {
			Panel::go($redirect); // @codeCoverageIgnore
		}

		$props = $this->props();
		return new View(...$props);
	}

	/**
	 * Resolves the provided URL to an existing site/page.
	 * @throws Redirect When no model can be found for the URL
	 * @throws InvalidArgumentException When the URL does not belong to the site's domain
	 * @throws NotFoundException When the model is not accessible
	 */
	protected function modelFromUri(Uri $url): Site|Page
	{
		$path = $this->pathFromUri($url);

		// only route URLs that belong to the site as `App::call()`
		// would otherwise fall back to routing the current request;
		// never route Panel or API URLs as they would recursively
		// call the Panel (and this controller) again
		$model = match (true) {
			$path === null,
			$this->isPanelOrApiPath($path) => null,
			default => $this->kirby->call(path: $path, method: 'GET')
		};

		if (
			$model instanceof Site === false &&
			$model instanceof Page === false
		) {
			// only redirect to URLs on the site's domain;
			// compare with the index URL (like the Panel frontend does)
			// as it is independent of the current language and
			// falls back to the current host for relative index URLs
			if (
				$url->domain() === null ||
				$url->domain() !== $this->kirby->url('index', true)->domain()
			) {
				throw new InvalidArgumentException(
					message: 'External URLs are not allowed for Panel redirects'
				);
			}

			throw new Redirect(location: $url->toString());
		}

		if ($model->isAccessible() === false) {
			throw new NotFoundException(
				key: $model instanceof Site ? 'site.notAccessible' : 'page.notFound',
				data: ['slug' => $model->id()]
			);
		}

		return $model;
	}

	protected function path(): string
	{
		return 'preview/' . $this->mode;
	}

	/**
	 * Returns the path of the URL relative to the
	 * site's index URL, so that it can be routed even
	 * if Kirby is installed in a subfolder. Returns `null`
	 * if the path is outside of that subfolder.
	 */
	protected function pathFromUri(Uri $url): string|null
	{
		$path = $url->path()->toString();
		$base = $this->kirby->url('index', true)->path()->toString();

		if ($base === '') {
			return $path;
		}

		if ($path === $base) {
			return '';
		}

		if (str_starts_with($path, $base . '/') === true) {
			return substr($path, strlen($base) + 1);
		}

		return null;
	}

	public function props(): array
	{
		$view  = $this->isSite() ? SiteViewController::class : PageViewController::class;
		$view  = new $view($this->model);
		$props = $view->props();

		$title = ' | ' . $this->i18n('preview');
		$title = ($this->isSite() ? $this->i18n('view.site') : $props['title']) . $title;

		return [
			...$props,
			'component' => 'k-preview-view',
			'back'      => $props['link'],
			'buttons'   => $this->buttons(),
			'mode'      => $this->mode,
			'src'       => $this->src(),
			'sizes'     => $this->sizes(),
			'title'     => $title,
		];
	}

	public function redirect(): string|null
	{
		// Get redirect URL path
		$redirect = $this->request->query()->string('view', '');

		if ($redirect !== '') {
			$redirect = new Uri($redirect);

			// Look up new model and redirect to its preview
			$model = $this->modelFromUri($redirect);
			$url   = $model->panel()->url() . '/' . $this->path();
			$url   = new Uri($url);

			// Preserve the redirect URL's query and params
			// and inject them into the new URL
			unset(
				$redirect->query()->_token,
				$redirect->query()->_version,
				$redirect->query()->_preview
			);

			if ($redirect->query()->isNotEmpty() === true) {
				$url->query()->_query = $redirect->query()->toString();
			}

			if ($redirect->params()->isNotEmpty() === true) {
				$url->query()->_params = $redirect->params()->toString();
			}

			return $url->toString();
		}

		return null;
	}

	/**
	 * Returns the sizes of the `panel.preview.sizes`
	 * option with their labels translated
	 *
	 * @since 6.1.0
	 */
	protected function sizes(): array|null
	{
		$sizes = $this->kirby->option('panel.preview.sizes');

		if ($sizes === null) {
			return null;
		}

		return A::map($sizes, function (array $size): array {
			if (isset($size['label']) === true) {
				$size['label'] = $this->i18n($size['label']);
			}

			return $size;
		});
	}

	public function src(): array
	{
		$model = $this->model;

		// routing the browser URL and generating the preview URLs
		// can change the current translation and content language;
		// remember them to restore them afterwards so that
		// the Panel response itself isn't affected
		$locale   = I18n::$locale;
		$language = $this->kirby->language()?->code();
		$query    = $this->request->query();

		try {
			// if view is reloaded with a different browser URL,
			// find corresponding model for this URL
			// and use it for the preview URLs
			$browser = $query->string('browser');

			if ($browser !== null && $browser !== '') {
				$browser = new Uri($browser);
				$model   = $this->modelFromUri($browser);
			}

			// add the relevant preview URLs
			// depending on the preview view mode
			$src = [];

			if (
				$this->mode === 'latest' ||
				$this->mode === 'compare'
			) {
				$src['latest'] = $model->previewUrl('latest');
			}

			if (
				$this->mode === 'changes' ||
				$this->mode === 'compare' ||
				$this->mode === 'form'
			) {
				$src['changes'] = $model->previewUrl('changes');
			}

			$src = array_filter($src);

			if ($src === []) {
				throw new PermissionException('The preview is not available');
			}
		} finally {
			I18n::$locale = $locale;
			$this->kirby->setCurrentLanguage($language);
		}

		// merge required params & query into preview URLs
		return A::map(
			$src,
			function (string $url) use ($browser, $query): string {
				$uri = new Uri($url);

				// if a specific browser URL was provided,
				// copy its params and query
				if ($browser !== null) {
					$uri->inherit($browser);
				}

				// set the preview flag
				$uri->query()->_preview = 'true';

				// inject params and query from a redirect
				if ($params = $query->get('_params')) {
					$uri->params()->merge($params);
				}
				if ($redirect = $query->get('_query')) {
					$uri->query()->merge($redirect);
				}

				return $uri->toString();
			}
		);
	}
}
