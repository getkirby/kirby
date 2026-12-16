<?php

namespace Kirby\Text;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\ModelWithContent;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Reflection\Props;
use Kirby\Uuid\Uri as UuidUri;
use Kirby\Uuid\Uuid;
use TypeError;

/**
 * Represents and parses a single KirbyTag.
 *
 * Each tag type is implemented as a subclass.
 * Its attributes are declared as `#[Prop]` properties.
 * Custom tags registered in the legacy array form
 * are wrapped in a `Kirby\Text\LegacyKirbyTag` instance.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
abstract class KirbyTag
{
	/**
	 * Alias names and the tag types they point to
	 *
	 * @var array<string, string>
	 */
	public static array $aliases = [];

	/**
	 * Registry of all available tag types: legacy definitions
	 * with their `attr` list and `html` callback or tag classes
	 *
	 * @var array<string, array<string, mixed>|class-string<self>>
	 */
	public static array $types = [];

	/**
	 * All attributes, incl. those the tag type doesn't declare
	 *
	 * @var array<string, mixed>
	 */
	public array $attrs = [];

	/**
	 * Custom constructors need to pass
	 * all arguments on to `parent::__construct()`
	 *
	 * @param array<string, mixed> $attrs
	 * @param array<string, mixed> $data
	 */
	public function __construct(
		public string $type,
		public string|null $value = null,
		array $attrs = [],
		public array $data = []
	) {
		// merge the per-type option defaults and map the attribute
		// keys onto the names the tag type declares
		$defaults    = $this->kirby()->option('kirbytext.' . $type, []);
		$this->attrs = static::normalizeAttrs(
			array_replace($defaults, $attrs),
			$this->declaredAttrs()
		);

		$this->register($this->attrs);
	}

	/**
	 * Magic data and property getter
	 */
	public function __call(string $name, array $arguments = [])
	{
		return $this->data[$name] ?? $this->$name ?? null;
	}

	/**
	 * Magic call `KirbyTag::myType($parameter1, $parameter2)`
	 */
	public static function __callStatic(
		string $type,
		array $arguments = []
	): string {
		return static::factory($type, ...$arguments)->render();
	}

	public function attr(string $name, $default = null)
	{
		$name = static::normalizeAttr($name, $this->declaredAttrs());
		$name = new Props($this)->name($name) ?? $name;
		return $this->$name ?? $default;
	}

	/**
	 * Returns the names and aliases of all `#[Prop]`
	 * properties, which the tag supports as attributes
	 *
	 * @return list<string>
	 * @since 7.0.0
	 */
	public static function attrs(): array
	{
		$props = new Props(static::class);
		$attrs = [];

		foreach (array_keys($props->all()) as $name) {
			$attrs = [...$attrs, ...$props->names($name)];
		}

		return $attrs;
	}

	/**
	 * Returns the supported attribute names for a type or alias
	 * before an instance exists (used while parsing the raw tag).
	 *
	 * @throws InvalidArgumentException if the type is not defined
	 * @since 7.0.0
	 */
	protected static function attrsFor(string $type): array
	{
		$definition = static::$types[static::resolve($type)];

		if (is_array($definition) === true) {
			return $definition['attr'] ?? [];
		}

		return $definition::attrs();
	}

	/**
	 * Returns the attribute names this tag instance supports
	 * @since 7.0.0
	 */
	protected function declaredAttrs(): array
	{
		return static::attrs();
	}

	/**
	 * Creates a new tag instance for the given type
	 */
	final public static function factory(
		string $type,
		string|null $value = null,
		array $attrs = [],
		array $data = []
	): self {
		$type = static::resolve($type);
		$tag  = static::$types[$type];

		// legacy array definitions are wrapped
		if (is_array($tag) === true) {
			return new LegacyKirbyTag($tag, $type, $value, $attrs, $data);
		}

		return new $tag($type, $value, $attrs, $data);
	}

	/**
	 * Finds a file for the given path or UUID.
	 * UUIDs are looked up in the files of the parent first.
	 * Paths are searched in the parent, then in the page of
	 * a file parent and finally with Kirby's global file finder.
	 */
	public function file(string $path): File|null
	{
		$parent = $this->parent();

		if (Uuid::is($path, 'file') === true) {
			if ($parent !== null && method_exists($parent, 'files') === true) {
				$context = $parent->files();
			}

			return Uuid::from($path, context: $context ?? null)->model();
		}

		if (
			$parent !== null &&
			method_exists($parent, 'file') === true &&
			$file = $parent->file($path)
		) {
			return $file;
		}

		if (
			$parent instanceof File &&
			$file = $parent->page()?->file($path)
		) {
			return $file;
		}

		return $this->kirby()->file($path);
	}

	/**
	 * Returns the current Kirby instance
	 */
	public function kirby(): App
	{
		return $this->data['kirby'] ?? App::instance();
	}

	/**
	 * Maps an attribute name onto the name the tag type declares
	 * @since 7.0.0
	 */
	protected static function normalizeAttr(string $name, array $names): string
	{
		$name = strtolower($name);

		foreach ($names as $declared) {
			if (strtolower($declared) === $name) {
				return $declared;
			}
		}

		return $name;
	}

	/**
	 * Maps all parsed attribute keys onto the names
	 * the tag type declares
	 * @since 7.0.0
	 */
	protected static function normalizeAttrs(array $attrs, array $names): array
	{
		$normalized = [];

		foreach ($attrs as $name => $value) {
			$normalized[static::normalizeAttr($name, $names)] = $value;
		}

		return $normalized;
	}

	/**
	 * Returns the parent model
	 */
	public function parent(): ModelWithContent|null
	{
		return $this->data['parent'] ?? null;
	}

	public static function parse(
		string $string,
		array $data = []
	): self {
		// remove the brackets, extract the first attribute (the tag type)
		$tag = trim(ltrim($string, '('));

		// use substr instead of rtrim to keep non-tagged brackets
		// (link: file.pdf text: Download (PDF))
		if (str_ends_with($tag, ')') === true) {
			$tag = substr($tag, 0, -1);
		}

		$pos   = strpos($tag, ':');
		$type  = trim(substr($tag, 0, $pos ?: null));
		$type  = strtolower($type);
		$attrs = static::attrsFor($type);

		// the type should be parsed as an attribute, so we add it here
		// to the list of possible attributes
		array_unshift($attrs, $type);

		// ensure that UUIDs protocols aren't matched as attributes
		$uuids = sprintf('(?!(%s):\/\/)', implode('|', UuidUri::$schemes));

		$regex  = sprintf('/%s(%s):/i', $uuids, implode('|', $attrs));
		$search = preg_split($regex, $tag, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

		// $search is now an array with alternating keys and values
		// convert it to arrays of keys and values
		$chunks = array_chunk($search, 2);
		$keys   = array_column($chunks, 0);
		$values = array_map(trim(...), array_column($chunks, 1));

		// ensure that there is a value for each key
		// otherwise combining won't work
		if (count($values) < count($keys)) {
			$values[] = '';
		}

		$attrs = array_combine($keys, $values);

		// the first attribute is the type attribute
		// extract and pass its value separately
		$value = array_shift($attrs);

		return static::factory($type, $value, $attrs, $data);
	}

	/**
	 * Sets the `#[Prop]` properties from the attributes
	 *
	 * @param array<string, mixed> $attrs
	 * @throws InvalidArgumentException if a value has the wrong type
	 * @since 7.0.0
	 */
	protected function register(array $attrs): void
	{
		$props = new Props($this);

		foreach ($attrs as $key => $value) {
			$name = $props->name($key);

			if ($name === null) {
				continue;
			}

			try {
				$props->set($name, $value);
			} catch (TypeError $e) {
				throw new InvalidArgumentException(
					message: 'The "' . $key . '" attribute of the "' . $this->type . '" tag must be of type ' . $props->type($name),
					previous: $e
				);
			}
		}
	}

	abstract public function render(): string;

	/**
	 * Returns the tag type for a type or alias;
	 * a defined type wins over an alias of the same name
	 *
	 * @throws InvalidArgumentException if the type is not defined
	 * @since 7.0.0
	 */
	protected static function resolve(string $type): string
	{
		if (isset(static::$types[$type]) === true) {
			return $type;
		}

		return static::$aliases[$type] ?? throw new InvalidArgumentException(
			message: 'Undefined tag type: ' . $type
		);
	}

	public function type(): string
	{
		return $this->type;
	}
}
