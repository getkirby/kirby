<?php

namespace Kirby\Panel;

use Kirby\Cms\App;
use Kirby\Cms\Url as CmsUrl;
use Kirby\Http\Response;
use Kirby\Http\Uri;
use Kirby\Http\Url;
use Kirby\Toolkit\HtmlString;
use Kirby\Toolkit\Str;

/**
 * The Panel class is only responsible to create
 * a working panel view with all the right URLs
 * and other panel options. The view template is
 * located in `kirby/views/panel.php`
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     3.6.0
 */
class Panel
{
	protected Access|null $access = null;

	/**
	 * Areas cached per user id, since the available
	 * areas change when the user logs in or out
	 */
	protected array $areas = [];
	protected Assets|null $assets = null;
	protected Home|null $home = null;
	protected Router|null $router = null;

	public function __construct(
		protected App $kirby
	) {
	}

	/**
	 * Returns the Panel Access object
	 * @since 6.0.0
	 */
	public function access(): Access
	{
		return $this->access ??= new Access($this);
	}

	/**
	 * Collect all registered areas for the current user
	 */
	public function areas(): Areas
	{
		$key = $this->kirby->user()?->id() ?? '';
		return $this->areas[$key] ??= Areas::for($this->kirby);
	}

	/**
	 * Returns the Panel Assets object
	 * @since 6.0.0
	 */
	public function assets(): Assets
	{
		return $this->assets ??= new Assets();
	}

	/**
	 * Minimum supported browser versions, read from
	 * the browserslist config the Panel is built against
	 * @since 6.0.0
	 */
	public function browsers(): array
	{
		$file = $this->kirby->root('panel') . '/.browserslistrc';

		if (is_file($file) === false) {
			return [];
		}

		$browsers = [];
		$lines    = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

		foreach ($lines as $line) {
			// strip comments, browserslist allows them at the end of a line
			$line = trim(preg_replace('!#.*$!', '', $line));

			if (preg_match('!^(\w+)\s*>=\s*([\d.]+)$!', $line, $match) === 1) {
				$browsers[$match[1]] = $match[2];
			}
		}

		return $browsers;
	}

	/**
	 * Redirect to a Panel url
	 *
	 * @throws Redirect
	 * @codeCoverageIgnore
	 */
	public static function go(string|null $url = null, int $code = 302, int|false $refresh = false): never
	{
		throw new Redirect(App::instance()->panel()->url($url), $code, $refresh);
	}

	/**
	 * Returns the Panel home instance
	 * @since 6.0.0
	 */
	public function home(): Home
	{
		return $this->home ??= new Home($this);
	}

	/**
	 * Checks if the given URL is a Panel Url
	 * @since 6.0.0
	 */
	public function isPanelUrl(string $url): bool
	{
		return Str::startsWith($url, $this->kirby->url('panel'));
	}

	/**
	 * Checks for a Panel request via get parameters or headers
	 */
	public function isStateRequest(): bool
	{
		$request = $this->kirby->request();

		if ($request->method() === 'GET') {
			return
				$request->query()->bool('_json') ??
				(bool)$request->header('X-Panel');
		}

		return false;
	}

	/**
	 * Returns a JSON response
	 * for State calls
	 */
	public static function json(array $data, int $code = 200): Response
	{
		$request = App::instance()->request();

		return Response::json(HtmlString::resolve($data), $code, $request->query()->bool('_pretty', false), [
			'X-Panel'       => 'true',
			'Cache-Control' => 'no-store, private'
		]);
	}

	/**
	 * Returns the Kirby instance
	 * @since 6.0.0
	 */
	public function kirby(): App
	{
		return $this->kirby;
	}

	/**
	 * Returns the Panel menu object
	 * @since 6.0.0
	 */
	public function menu(string|null $current = null): Menu
	{
		return new Menu(
			areas: $this->areas(),
			permissions: $this->kirby->user()?->role()->permissions()->toArray() ?? [],
			current: $current
		);
	}

	/**
	 * Checks for a multilanguage installation
	 */
	public function multilang(): bool
	{
		return $this->kirby->option('languages') || $this->kirby->multilang();
	}

	/**
	 * Returns the path after /panel/ which can then
	 * be used in the router or to find a matching view
	 * @since 6.0.0
	 */
	public function path(string $url): string|null
	{
		$after = Str::after($url, $this->kirby->url('panel'));
		return trim($after, '/');
	}

	/**
	 * Returns the referrer path if present
	 */
	public function referrer(): string
	{
		$request = $this->kirby->request();

		$referrer = $request->header('X-Panel-Referrer')
				 ?? $request->query()->string('_referrer')
				 ?? '';

		return '/' . trim($referrer, '/');
	}

	/**
	 * Router for the Panel views
	 */
	public function router(): Router|null
	{
		if ($this->kirby->option('panel') === false) {
			return null;
		}

		return $this->router ??= new Router($this);
	}

	/**
	 * Creates an absolute Panel URL
	 * independent of the Panel slug config
	 */
	public function url(string|null $url = null, array $options = []): string
	{
		// only touch relative paths
		if (Url::isAbsolute($url) === true) {
			return $url;
		}

		$slug = $this->kirby->option('panel.slug', 'panel');
		$path = trim($url ?? '', '/');

		$baseUri  = new Uri($this->kirby->url());
		$basePath = trim($baseUri->path()->toString(), '/');

		// removes base path if relative path contains it
		if (
			$basePath !== '' &&
			Str::startsWith($path, $basePath) === true
		) {
			$path = Str::after($path, $basePath);
		}
		// add the panel slug prefix if it it's not
		// included in the path yet
		elseif (Str::startsWith($path, $slug . '/') === false) {
			$path = $slug . '/' . $path;
		}

		// create an absolute URL
		return CmsUrl::to($path, $options);
	}
}
