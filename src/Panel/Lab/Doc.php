<?php

namespace Kirby\Panel\Lab;

use Kirby\Cms\App;
use Kirby\Data\Data;
use Kirby\Toolkit\A;
use Kirby\Toolkit\HtmlString;
use Kirby\Toolkit\Str;
use Throwable;

/**
 * Documentation for a single Vue component
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     5.0.0
 *
 * @internal
 * @codeCoverageIgnore
 */
class Doc
{
	protected array $data;

	public function __construct(
		public string $name,
		public string $source,
		public string|HtmlString|null $description = null,
		public string|HtmlString|null $deprecated = null,
		public array $events = [],
		public bool $isUnstable = false,
		public array $methods = [],
		public array $props = [],
		public string|null $since = null,
		public array $slots = [],
	) {
		$this->description = Doc::kt($this->description ?? '');
		$this->deprecated  = Doc::kt($this->deprecated ?? '');
	}

	/**
	 * Checks if a documentation file exists for the component
	 */
	public static function exists(string $name): bool
	{
		return
			file_exists(static::file($name, 'dist')) ||
			(Docs::isDev() === true && file_exists(static::file($name, 'dev')));
	}

	public static function factory(string $name): static|null
	{
		// protect against path traversal
		$name = basename($name);

		// read data (dev server docs are only fresh in dev mode)
		$file = static::file($name, 'dev');

		if (Docs::isDev() === false || file_exists($file) === false) {
			$file = static::file($name, 'dist');
		}

		try {
			$data = Data::read($file);
		} catch (Throwable) {
			return null;
		}

		// skip outdated files (e.g. from a dev server
		// that was started before the format changed)
		if (isset($data['source']) === false) {
			return null;
		}

		return new static(
			name:        $name,
			source:      $data['source'],
			description: $data['description'] ?? null,
			deprecated:  $data['deprecated'] ?? null,
			events:      static::texts($data['events'] ?? []),
			isUnstable:  $data['unstable'] ?? false,
			methods:     static::texts($data['methods'] ?? []),
			props:       static::texts($data['props'] ?? []),
			since:       $data['since'] ?? null,
			slots:       static::texts($data['slots'] ?? [])
		);
	}

	/**
	 * Returns the path to the documentation file for the component
	 */
	public static function file(string $name, string $context): string
	{
		$root = match ($context) {
			'dev'  => App::instance()->root('panel') . '/tmp',
			'dist' => App::instance()->root('panel') . '/dist/ui',
		};

		$name = Str::after($name, 'k-');
		$name = Str::kebabToCamel($name);
		return $root . '/' . $name . '.json';
	}

	/**
	 * Helper to resolve KirbyText
	 */
	public static function kt(string $text, bool $inline = false): HtmlString
	{
		return new HtmlString(App::instance()->kirbytext($text, [
			'markdown' => [
				'breaks' => false,
				'inline' => $inline,
			]
		]));
	}

	/**
	 * Returns the path to the Lab examples, if available
	 */
	public function lab(): string|null
	{
		$root = App::instance()->root('panel') . '/lab';

		foreach (glob($root . '/{,*/,*/*/,*/*/*/}index.php', GLOB_BRACE) as $example) {
			$props = require $example;

			if (($props['docs'] ?? null) === $this->name) {
				return Str::before(Str::after($example, $root), 'index.php');
			}
		}

		return null;
	}

	public function source(): string
	{
		return 'https://github.com/getkirby/kirby/tree/main/panel/' . $this->source;
	}

	/**
	 * Resolves KirbyText in the descriptions
	 * of the given parts and their params
	 * @since 6.1.0
	 */
	protected static function texts(array $parts, bool $inline = false): array
	{
		return A::map($parts, function (array $part) use ($inline) {
			$part['description'] = static::kt($part['description'] ?? '', $inline);
			$part['deprecated']  = static::kt($part['deprecated'] ?? '', $inline);

			foreach (['bindings', 'params', 'properties'] as $key) {
				if (isset($part[$key]) === true) {
					$part[$key] = static::texts($part[$key], true);
				}
			}

			return $part;
		});
	}

	/**
	 * Returns the data for this documentation
	 */
	public function toArray(): array
	{
		return [
			'component'   => $this->name,
			'deprecated'  => $this->deprecated,
			'description' => $this->description,
			'events'      => $this->events,
			'isUnstable'  => $this->isUnstable,
			'methods'     => $this->methods,
			'props'       => $this->props,
			'since'       => $this->since,
			'slots'       => $this->slots,
			'source'      => $this->source(),
		];
	}

	/**
	 * Returns the information to display as
	 * entry in a collection (e.g. on the Lab index view)
	 */
	public function toItem(): array
	{
		return [
			'image' => [
				'icon' => $this->isUnstable ? 'lab' : 'book',
				'back' => 'light-dark(white, var(--color-gray-800))',
			],
			'text' => $this->name,
			'link' => '/lab/docs/' . $this->name,
		];
	}
}
