<?php

namespace Kirby\Api;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Files;
use Kirby\Cms\Find;
use Kirby\Cms\ModelWithContent;
use Kirby\Cms\Page;
use Kirby\Cms\Pages;
use Kirby\Cms\Site;
use Kirby\Cms\User;
use Kirby\Cms\Users;
use Kirby\Exception\Exception as ExceptionException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\F;
use Kirby\Form\Form;
use Kirby\Http\Request;
use Kirby\Http\Request\Body;
use Kirby\Http\Request\Query;
use Kirby\Http\Response;
use Kirby\Http\Route;
use Kirby\Http\Router;
use Kirby\Session\Session;
use Kirby\Toolkit\Collection as BaseCollection;
use Kirby\Toolkit\HtmlString;
use Kirby\Toolkit\I18n;
use Kirby\Toolkit\Pagination;
use Throwable;

/**
 * The API class is a generic container
 * for API routes, models and collections and is used
 * to run our REST API. You can find our API setup
 * in `kirby/config/api.php`.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class Api
{
	/**
	 * Authentication callback
	 */
	protected Closure|null $authentication = null;

	/**
	 * Collection definitions
	 *
	 * @var array<string, array>
	 */
	protected array $collections = [];

	/**
	 * Injected data/dependencies
	 *
	 * @var array<string, mixed>
	 */
	protected array $data = [];

	/**
	 * Debugging flag
	 */
	protected bool $debug = false;
	protected App $kirby;

	/**
	 * Model definitions
	 *
	 * @var array<string, array>
	 */
	protected array $models = [];

	/**
	 * The request of the current API call,
	 * created from the request data and method
	 */
	protected Request|null $request = null;

	/**
	 * Request data
	 * [query, body, files]
	 */
	protected array $requestData = [];

	/**
	 * The applied request method
	 * (GET, POST, PATCH, etc.)
	 */
	protected string|null $requestMethod = null;

	/**
	 * The current route
	 */
	protected Route|null $route = null;

	/**
	 * The Router instance
	 */
	protected Router|null $router = null;

	/**
	 * Route definition
	 */
	protected array $routes = [];

	/**
	 * Creates a new API instance
	 */
	public function __construct(array $props)
	{
		$this->authentication = $props['authentication'] ?? null;
		$this->data           = $props['data'] ?? [];
		$this->kirby          = $props['kirby'] ?? App::instance();
		$this->routes         = $props['routes'] ?? [];
		$this->router         = new Router($this->routes);
		$this->debug          = $props['debug'] ?? false;

		if ($collections = $props['collections'] ?? null) {
			$this->collections = array_change_key_case($collections);
		}

		if ($models = $props['models'] ?? null) {
			$this->models = array_change_key_case($models);
		}

		$this->setRequestData($props['requestData'] ?? null);
		$this->setRequestMethod($props['requestMethod'] ?? null);
	}

	/**
	 * Magic accessor for any given data
	 *
	 * @throws NotFoundException
	 */
	public function __call(string $method, array $args = [])
	{
		return $this->data($method, ...$args);
	}

	/**
	 * Runs the authentication method
	 * if set
	 */
	public function authenticate()
	{
		return $this->authentication()?->call($this) ?? true;
	}

	/**
	 * Returns the authentication callback
	 */
	public function authentication(): Closure|null
	{
		return $this->authentication;
	}

	/**
	 * Execute an API call for the given path,
	 * request method and optional request data
	 *
	 * @throws NotFoundException
	 * @throws \Exception
	 */
	public function call(
		string|null $path = null,
		string $method = 'GET',
		array $requestData = []
	): mixed {
		$path = rtrim($path ?? '', '/');

		$this->setRequestMethod($method);
		$this->setRequestData($requestData);
		$this->setLanguage();
		$this->setTranslation();

		$this->route = $this->router->find($path, $method);
		$auth = $this->route->attributes()['auth'] ?? true;

		if ($auth !== false) {
			if (($user = $this->authenticate()) instanceof User) {
				$this->setLocale($user);
			}
		}

		// don't throw pagination errors if pagination
		// page is out of bounds
		$validate = Pagination::$validate;
		Pagination::$validate = false;

		try {
			$output = $this->route->action()->call(
				$this,
				...$this->route->arguments()
			);
		} finally {
			// restore old pagination validation mode
			Pagination::$validate = $validate;
		}

		if (
			is_object($output) === true &&
			$output instanceof Response === false
		) {
			return $this->resolve($output)->toResponse();
		}

		return $output;
	}

	/**
	 * Creates a new instance while
	 * merging initial and new properties
	 */
	public function clone(array $props = []): static
	{
		return new static([
			'authentication' => $this->authentication,
			'data'			=> $this->data,
			'collections'   => $this->collections,
			'debug'			=> $this->debug,
			'kirby'			=> $this->kirby,
			'models'		=> $this->models,
			'requestData'   => $this->requestData,
			'requestMethod' => $this->requestMethod,
			'routes'		=> $this->routes,
			...$props
		]);
	}

	/**
	 * Setter and getter for an API collection
	 *
	 * @throws NotFoundException If no collection for `$name` exists
	 * @throws \Exception
	 */
	public function collection(
		string $name,
		array|BaseCollection|null $collection = null
	): Collection {
		if (isset($this->collections[$name]) === false) {
			throw new NotFoundException(
				message: sprintf('The collection "%s" does not exist', $name)
			);
		}

		return new Collection($this, $collection, $this->collections[$name]);
	}

	/**
	 * Returns the collection definitions
	 *
	 * @return array<string, array>
	 */
	public function collections(): array
	{
		return $this->collections;
	}

	/**
	 * Returns the injected data array
	 * or certain parts of it by key
	 *
	 * @psalm-return ($key is null ? array : mixed)
	 *
	 * @throws NotFoundException If no data for `$key` exists
	 */
	public function data(string|null $key = null, ...$args): mixed
	{
		if ($key === null) {
			return $this->data;
		}

		if ($this->hasData($key) === false) {
			throw new NotFoundException(
				message: sprintf('Api data for "%s" does not exist', $key)
			);
		}

		// lazy-load data wrapped in Closures
		if ($this->data[$key] instanceof Closure) {
			return $this->data[$key]->call($this, ...$args);
		}

		return $this->data[$key];
	}

	/**
	 * Returns the debugging flag
	 */
	public function debug(): bool
	{
		return $this->debug;
	}

	/**
	 * @throws NotFoundException if the field type cannot be found or the field cannot be loaded
	 */
	public function fieldApi(
		ModelWithContent $model,
		string $name,
		string|null $path = null
	): mixed {
		$field = Form::for($model)->field($name);

		$fieldApi = $this->clone([
			'data'   => [...$this->data(), 'field' => $field],
			'routes' => $field->api(),
		]);

		return $fieldApi->call(
			$path,
			$this->request()->method(),
			$this->requestData()
		);
	}

	/**
	 * Returns the file object for the given
	 * parent path and filename
	 *
	 * @param $path Path to file's parent model
	 * @throws NotFoundException if the file cannot be found
	 */
	public function file(
		string $path,
		string $filename
	): File|null {
		return Find::file($path, $filename);
	}

	/**
	 * Returns all listable files of the parent
	 *
	 * @param $path Path to file's parent model
	 * @throws InvalidArgumentException if the parent is not a site, page or user
	 * @throws NotFoundException if the parent cannot be found
	 */
	public function files(string $path): Files
	{
		$parent = $this->parent($path);

		if (
			$parent instanceof Site === false &&
			$parent instanceof Page === false &&
			$parent instanceof User === false
		) {
			throw new InvalidArgumentException(
				message: 'Not a valid file parent: ' . $parent->id()
			);
		}

		return $parent->files()->filter('isListable', true);
	}

	/**
	 * Checks if injected data exists for the given key
	 */
	public function hasData(string $key): bool
	{
		return isset($this->data[$key]) === true;
	}

	/**
	 * Returns the Kirby instance
	 */
	public function kirby(): App
	{
		return $this->kirby;
	}

	/**
	 * Returns the language request header
	 */
	public function language(): string|null
	{
		$request = $this->request();

		return
			$request->query()->string('language') ??
			$request->header('x-language');
	}

	/**
	 * Matches an object with an array item
	 * based on the `type` field
	 *
	 * @param array<string, array> $array Model or collection definitions
	 * @return string|null Key of the matching definition
	 */
	protected function match(
		array $array,
		$object = null
	): string|null {
		foreach ($array as $definition => $model) {
			if ($object instanceof $model['type']) {
				return $definition;
			}
		}

		return null;
	}

	/**
	 * Returns an API model instance by name
	 *
	 * @throws NotFoundException If no model for `$name` exists
	 */
	public function model(
		string|null $name = null,
		$object = null
	): Model {
		// Try to auto-match object with API models
		$name ??= $this->match($this->models, $object);

		if (isset($this->models[$name]) === false) {
			throw new NotFoundException(
				message: sprintf('The model "%s" does not exist', $name ?? 'NULL')
			);
		}

		return new Model($this, $object, $this->models[$name]);
	}

	/**
	 * Returns all model definitions
	 *
	 * @return array<string, array>
	 */
	public function models(): array
	{
		return $this->models;
	}

	/**
	 * Returns the page object for the given id
	 *
	 * @param $id Page's id
	 * @throws NotFoundException if the page cannot be found
	 */
	public function page(string $id): Page|null
	{
		return Find::page($id);
	}

	/**
	 * Returns the subpages for the given
	 * parent. The subpages can be filtered
	 * by status (draft, listed, unlisted, published, all)
	 */
	public function pages(
		string|null $parentId = null,
		string|null $status = null
	): Pages {
		$parent = $parentId === null ? $this->site() : $this->page($parentId);
		$pages  = match ($status) {
			'all'             => $parent->childrenAndDrafts(),
			'draft', 'drafts' => $parent->drafts(),
			'listed'          => $parent->children()->listed(),
			'unlisted'        => $parent->children()->unlisted(),
			'published'       => $parent->children(),
			default           => $parent->children()
		};

		return $pages->filter('isListable', true);
	}

	/**
	 * Returns the model's object for the given path
	 *
	 * @param $path Path to parent model
	 * @throws InvalidArgumentException if the model type is invalid
	 * @throws NotFoundException if the model cannot be found
	 */
	public function parent(string $path): ModelWithContent|null
	{
		return Find::parent($path);
	}

	/**
	 * Returns the arguments for `Collection::query()` from the
	 * given request data, without values of the wrong type
	 * @since 6.1.0
	 */
	public function queryArguments(Body|Query $data): array
	{
		$paginate = $data->get('paginate');
		$search   = $data->get('search');

		// a limit or an array with limit and page;
		// values below 1 count as missing
		if (is_array($paginate) === true) {
			$limit    = $data->int('paginate.limit', 0);
			$page     = $data->int('paginate.page', 0);
			$paginate = array_filter([
				...$paginate,
				'limit' => $limit > 0 ? $limit : null,
				'page'  => $page > 0 ? $page : null
			], fn ($value) => $value !== null);
		} elseif (is_int($paginate) === true && $paginate < 1) {
			$paginate = null;
		}

		// a query string or an array with query and options
		if (is_array($search) === true) {
			$search['query'] = $data->string('search.query');
		}

		return array_filter([
			'limit'    => $data->int('limit'),
			'offset'   => $data->int('offset'),
			'paginate' => $paginate,
			'search'   => $search,
		], fn ($value) => $value !== null);
	}

	/**
	 * Renders the API call
	 */
	public function render(
		string $path,
		string $method = 'GET',
		array $requestData = []
	): mixed {
		try {
			$result = $this->call($path, $method, $requestData);
		} catch (Throwable $e) {
			$result = $this->responseForException($e);
		}

		$result = match ($result) {
			null    => $this->responseFor404(),
			false   => $this->responseFor400(),
			true    => $this->responseFor200(),
			default => $result
		};

		if (is_array($result) === false) {
			return $result;
		}

		$request = $this->request();

		// pretty print json data
		$pretty = $request->query()->bool('pretty', false);
		$code   = 200;

		if (($result['status'] ?? 'ok') === 'error') {
			$code = $result['code'] ?? 400;

			// sanitize the error code
			if ($code < 400 || $code > 599) {
				$code = 500;
			}
		}

		// mark trusted HTML for the Panel, but never for the public
		// API, where the marked keys would be a breaking change
		if ((bool)$request->header('x-panel') === true) {
			$result = HtmlString::resolve($result);
		}

		return Response::json($result, $code, $pretty);
	}

	/**
	 * Returns the request of the current API call; its query, body,
	 * files, headers and method never fall back to the global request
	 * @since 6.1.0
	 */
	public function request(): Request
	{
		return $this->request ??= new Request([
			'body'    => $this->requestData['body'] ?? [],
			'files'   => $this->requestData['files'] ?? [],
			'headers' => $this->requestData['headers'] ?? [],
			'method'  => $this->requestMethod,
			'query'   => $this->requestData['query'] ?? [],
		]);
	}

	/**
	 * Returns the request body if available
	 * @deprecated 6.1.0 Use `self::request()->body()` instead
	 */
	public function requestBody(
		string|null $key = null,
		mixed $default = null
	): mixed {
		return $this->requestData('body', $key, $default);
	}

	/**
	 * Getter for request data
	 * Can either get all the data
	 * or certain parts of it.
	 */
	public function requestData(
		string|null $type = null,
		string|null $key = null,
		mixed $default = null
	): mixed {
		if ($type === null) {
			return $this->requestData;
		}

		if ($key === null) {
			return $this->requestData[$type] ?? [];
		}

		$data = array_change_key_case($this->requestData($type));
		$key  = strtolower($key);

		return $data[$key] ?? $default;
	}

	/**
	 * Returns the files from the request if available
	 * @deprecated 6.1.0 Use `self::request()->files()` instead
	 */
	public function requestFiles(
		string|null $key = null,
		mixed $default = null
	): mixed {
		return $this->requestData('files', $key, $default);
	}

	/**
	 * Returns all headers from the request if available
	 * @deprecated 6.1.0 Use `self::request()->headers()` or `self::request()->header()` instead
	 */
	public function requestHeaders(
		string|null $key = null,
		mixed $default = null
	): mixed {
		return $this->requestData('headers', $key, $default);
	}

	/**
	 * Returns the request method
	 * @deprecated 6.1.0 Use `self::request()->method()` instead
	 */
	public function requestMethod(): string|null
	{
		return $this->requestMethod;
	}

	/**
	 * Returns the request query if available
	 * @deprecated 6.1.0 Use `self::request()->query()` instead
	 */
	public function requestQuery(
		string|null $key = null,
		mixed $default = null
	): mixed {
		return $this->requestData('query', $key, $default);
	}

	/**
	 * Turns a Kirby object into an
	 * API model or collection representation
	 *
	 * @throws NotFoundException If `$object` cannot be resolved
	 */
	public function resolve($object): Model|Collection
	{
		if (
			$object instanceof Model ||
			$object instanceof Collection
		) {
			return $object;
		}

		if ($model = $this->match($this->models, $object)) {
			return $this->model($model, $object);
		}

		if ($collection = $this->match($this->collections, $object)) {
			return $this->collection($collection, $object);
		}

		throw new NotFoundException(
			message: sprintf('The object "%s" cannot be resolved', $object::class)
		);
	}

	/**
	 * Returns a 200 - ok
	 * response array.
	 *
	 * @return array<string, mixed>
	 */
	public function responseFor200(): array
	{
		return [
			'status'  => 'ok',
			'message' => 'ok',
			'code'    => 200
		];
	}

	/**
	 * Returns a 400 - bad request
	 * response array.
	 *
	 * @return array<string, mixed>
	 */
	public function responseFor400(): array
	{
		return [
			'status'  => 'error',
			'message' => 'bad request',
			'code'    => 400,
		];
	}

	/**
	 * Returns a 404 - not found
	 * response array.
	 *
	 * @return array<string, mixed>
	 */
	public function responseFor404(): array
	{
		return [
			'status'  => 'error',
			'message' => 'not found',
			'code'    => 404,
		];
	}

	/**
	 * Creates the response array for
	 * an exception. Kirby exceptions will
	 * have more information
	 */
	public function responseForException(Throwable $e): array
	{
		$root = $this->kirby->environment()->get('DOCUMENT_ROOT');

		// determine which message to expose to avoid leaking
		// internal details (e.g. file paths) from PHP errors
		if ($e instanceof ExceptionException) {
			// Kirby exceptions carry safe, intentional messages
			// that can be returned as-is whether debugging or not
			$message = $e->getMessage();

		} elseif ($this->debug === true) {
			// in debug mode, expose the actual message
			// but disguise absolute file paths in it
			$message = $this->kirby->disguiseFilePath($e->getMessage());

		} else {
			// any other (PHP) error could leak internal details,
			// so only a generic message is returned
			$message = I18n::translate('error.unexpected');
		}

		// prepare the result array for all exception types
		$result = [
			'status'    => 'error',
			'message'   => $message,
			'code'      => empty($e->getCode()) === true ? 500 : $e->getCode(),
			'exception' => $e::class,
			'key'       => null,
			'file'      => F::relativepath($e->getFile(), $root),
			'line'      => $e->getLine(),
			'details'   => [],
			'route'     => $this->route?->pattern()
		];

		// extend the information for Kirby Exceptions
		if ($e instanceof ExceptionException) {
			$result['key']     = $e->getKey();
			$result['details'] = $e->getDetails();
			$result['code']    = $e->getHttpCode();
		}

		// remove critical info from the result set if
		// debug mode is switched off
		if ($this->debug !== true) {
			unset(
				$result['file'],
				$result['exception'],
				$result['line'],
				$result['route']
			);
		}

		return $result;
	}

	/**
	 * Returns all defined routes
	 */
	public function routes(): array
	{
		return $this->routes;
	}

	/**
	 * Search for direct subpages of the given parent
	 */
	public function searchPages(string|null $parent = null): Pages
	{
		$request = $this->request();
		$query   = $request->query();
		$method  = $request->method();
		$pages   = $this->pages($parent, $query->string('status'));

		if ($method === 'GET') {
			return $pages->search($query->string('q'));
		}

		return $pages->query($this->queryArguments($request->body()));
	}

	/**
	 * Returns the current Session instance
	 *
	 * @param $options Additional options, see the session component
	 */
	public function session(array $options = []): Session
	{
		return $this->kirby->session(['detect' => true, ...$options]);
	}

	/**
	 * @since 6.0.0
	 */
	protected function setLanguage(): void
	{
		$this->kirby->setCurrentLanguage($this->language());
	}

	/**
	 * Set PHP locales based on *user* language
	 * so that e.g. strftime() gets formatted correctly
	 * @since 6.0.0
	 */
	protected function setLocale(User $user): void
	{
		$language = $user->language();

		// get the locale from the translation
		$locale = $user->kirby()->translation($language)->locale();

		// provide some variants as fallbacks to be
		// compatible with as many systems as possible
		$locales = [
			$locale . '.UTF-8',
			$locale . '.UTF8',
			$locale . '.ISO8859-1',
			$locale,
			$language,
			setlocale(LC_ALL, 0) // fall back to the previously defined locale
		];

		// set the locales that are relevant for string formatting
		// *don't* set LC_CTYPE to avoid breaking other parts of the system
		setlocale(LC_MONETARY, $locales);
		setlocale(LC_NUMERIC, $locales);
		setlocale(LC_TIME, $locales);
	}

	/**
	 * Setter for the request data
	 * @return $this
	 */
	protected function setRequestData(
		array|null $requestData = []
	): static {
		$this->requestData = [
			'query' => [],
			'body'  => [],
			'files' => [],
			...$requestData ?? []
		];
		$this->request = null;
		return $this;
	}

	/**
	 * Setter for the request method
	 * @return $this
	 */
	protected function setRequestMethod(
		string|null $requestMethod = null
	): static {
		$this->requestMethod = $requestMethod ?? 'GET';
		$this->request       = null;
		return $this;
	}

	/**
	 * @since 6.0.0
	 */
	protected function setTranslation(): void
	{
		$impersonate = $this->kirby->option('api.allowImpersonation', false);

		$translation   = $this->kirby->user(null, $impersonate)?->language();
		$translation ??= $this->kirby->panelLanguage();
		$this->kirby->setCurrentTranslation($translation);
	}

	/**
	 * Returns the site object
	 *
	 * @throws NotFoundException if the site cannot be accessed
	 * @since 5.4.0
	 */
	public function site(): Site
	{
		return Find::site();
	}

	/**
	 * Upload helper method
	 *
	 * move_uploaded_file() not working with unit test
	 * Added debug parameter for testing purposes as we did in the Email class
	 *
	 * @throws \Exception If the request has no files
	 */
	public function upload(
		Closure $callback,
		bool $single = false,
		bool $debug = false,
		string|null $template = null,
		Closure|null $preflight = null
	): array {
		$upload = new Upload(
			api: $this,
			single: $single,
			debug: $debug,
			template: $template,
			preflight: $preflight
		);

		return $upload->process($callback);
	}

	/**
	 * Returns the user object for the given id or
	 * returns the current authenticated user if no
	 * id is passed
	 *
	 * @throws NotFoundException if the user for the given id cannot be found
	 */
	public function user(string|null $id = null): User|null
	{
		try {
			return Find::user($id);
		} catch (NotFoundException $e) {
			if ($id === null) {
				return null;
			}

			throw $e;
		}
	}

	/**
	 * Returns the users collection
	 */
	public function users(): Users
	{
		return Find::users();
	}

	/**
	 * Validates that the acting user has access to the given area.
	 *
	 * @throws PermissionException
	 * @since 5.4.0
	 */
	public function validateAreaAccess(string $area): void
	{
		if ($this->kirby->user()?->role()->permissions()->for('access', $area) !== true) {
			throw new PermissionException(message: 'No access');
		}
	}
}
