<?php

namespace Kirby\Template;

use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\LogicException;
use Kirby\Filesystem\F;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Tpl;

/**
 * The Snippet class includes shared code parts
 * in templates and allows to pass data as well as to
 * optionally pass content to various predefined slots.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class Snippet extends Tpl
{
	/**
	 * Cache for the snippet files
	 *
	 * @var array<string, string>
	 */
	public static array $cache = [];

	/**
	 * Cache for the currently active
	 * snippet. This is used to start
	 * and end slots within this snippet
	 * in the helper functions
	 */
	public static self|null $current = null;

	/**
	 * An empty dummy slots object used for snippets
	 * that were loaded without passing slots
	 */
	protected static Slots|null $dummySlots = null;

	/**
	 * Contains all slots that are opened
	 * but not yet closed
	 *
	 * @var list<Slot>
	 */
	protected array $capture = [];

	/**
	 * Keeps track of the state of the snippet
	 */
	protected bool $open = false;

	/**
	 * The parent snippet
	 */
	protected self|null $parent = null;

	/**
	 * The collection of closed slots that will be used
	 * to pass down to the template for the snippet.
	 *
	 * @var array<string, Slot>
	 */
	protected array $slots = [];

	/**
	 * Creates a new snippet
	 *
	 * @param $file Full path to the PHP file of the snippet;
	 *             can be `null` for "dummy" snippets
	 *             that don't exist
	 * @param $data Associative array with variables that
	 *             will be set inside the snippet
	 */
	public function __construct(
		protected string|null $file,
		protected array $data = []
	) {
	}

	/**
	 * Creates and opens a new snippet. This can be used
	 * directly in a template or via the `snippet()`
	 * helper with `slots: true`
	 */
	public static function begin(string|null $file, array $data = []): static
	{
		$snippet = new static($file, $data);
		return $snippet->open();
	}

	/**
	 * Closes the snippet and catches
	 * the default slot if no slots have been
	 * defined in between opening and closing.
	 *
	 * @return $this
	 */
	public function close(): static
	{
		if ($this->open === false) {
			throw new LogicException(
				message: 'The snippet has not been opened'
			);
		}

		// close slots that were left open, as their
		// buffers are on top of the snippet's buffer
		while ($this->capture !== []) {
			$this->endslot();
		}

		// create a default slot for the content
		// that has been captured between start and end
		if ($this->slots === []) {
			$this->slots['default'] = new Slot('default');
			$this->slots['default']->content = (string)ob_get_clean();
		} else {
			// swallow any "unslotted" content
			// between start and end
			ob_end_clean();
		}

		$this->open = false;

		// switch back to the parent in nested
		// snippet stacks
		static::$current = $this->parent;

		return $this;
	}

	/**
	 * Renders the current snippet;
	 * used by the `endsnippet()` helper
	 */
	public static function end(): void
	{
		echo static::$current?->render();
	}

	/**
	 * Closes the last opened slot
	 */
	public function endslot(): void
	{
		$slot = array_pop($this->capture);

		if ($slot === null) {
			throw new LogicException(
				message: '`endslot()` was called without a matching `slot()`'
			);
		}

		$slot->close();
		$this->slots[$slot->name()] = $slot;
	}

	/**
	 * Returns either an open snippet capturing slots
	 * or the template string for self-enclosed snippets
	 */
	public static function factory(
		string|array|null $name,
		array $data = [],
		bool $slots = false
	): static|string {
		// instead of returning empty string when `$name` is null,
		// allow rest of code to run, otherwise the wrong snippet would
		// be closed and potential issues for nested snippets may occur
		$file = $name !== null ? static::file($name) : null;

		// for snippets with slots, make sure to open a new
		// snippet and start capturing slots
		if ($slots === true) {
			return static::begin($file, $data);
		}

		// for snippets without slots, directly load and return
		// the snippet's template file
		return static::load($file, $data);
	}

	/**
	 * Absolute path to the file for
	 * the snippet/s taking snippets defined in plugins
	 * into account
	 */
	public static function file(string|array $name): string|null
	{
		$kirby = App::instance();
		$root  = static::root();
		$names = A::wrap($name);

		foreach ($names as $name) {
			$name = (string)$name;

			if (isset(static::$cache[$name]) === true) {
				return static::$cache[$name];
			}

			$file = $root . '/' . $name . '.php';

			if (F::exists($file, $root) === false) {
				$file = $kirby->extensions('snippets')[$name] ?? null;
			}

			if ($file) {
				return static::$cache[$name] = $file;
			}
		}

		return null;
	}

	/**
	 * Returns whether the snippet has any closed slots
	 * @since 5.5.0
	 */
	public function hasSlots(): bool
	{
		return $this->slots !== [];
	}

	/**
	 * Loads the code of the given snippet
	 *
	 * @param $file Path to the snippet file
	 * @param $data Data available inside the snippet
	 * @param $slots Slots available inside the snippet
	 */
	public static function load(
		string|null $file = null,
		array $data = [],
		Slots|null $slots = null
	): string {
		$scope = static::scope($data, $slots);

		// start a new stack rendering context
		Stack::open();

		try {
			// if the snippet is rendered inside another snippet,
			// we need to keep the "outside" snippet to compare it later
			$outside = Snippet::$current;

			$snippet = parent::load(
				file: $file,
				data: $scope
			);

			// stack captures must not be left open
			Stack::check();

			// if last `endsnippet()` inside the current template
			// has been omitted (= snippet was used as layout snippet),
			// `Snippet::$current` will point to a snippet that was
			// opened inside the template; if that snippet is the direct
			// child of the snippet that was open before this snippet was
			// rendered (which could be `null` if no snippet was open),
			// close that nested snippet and render it as final output
			if (
				Snippet::$current === null ||
				Snippet::$current->parent() !== $outside
			) {
				$output = $snippet;
			} else {
				$layout = Snippet::$current;

				// `Tpl::load()` has captured and ended the output buffer
				// of the open snippet (or of its last open slot) instead
				// of the template's own buffer: restore it, so that the
				// snippet can be closed as if `endsnippet()` was called
				ob_start();
				echo $snippet;
				$layout->close();

				// discard the template's own buffer, which only
				// holds the output before the snippet was opened
				ob_end_clean();

				$output = $layout->render($data);
			}
		} finally {
			Stack::close();
		}

		// if all stack rendering contexts have been closed,
		// replace all stack placeholders with the stack content
		if (Stack::isRendering() === false) {
			$output = Stack::replace($output);
		}

		return $output;
	}

	/**
	 * Opens the snippet and starts output
	 * buffering to catch all slots in between
	 *
	 * @return $this
	 */
	public function open(): static
	{
		if (static::$current !== null) {
			$this->parent = static::$current;
		}

		$this->open = true;
		static::$current = $this;

		ob_start();

		return $this;
	}

	/**
	 * Returns the parent snippet if it exists
	 */
	public function parent(): static|null
	{
		return $this->parent;
	}

	/**
	 * Renders the snippet and passes the scope
	 * with all slots and data
	 *
	 * @param array<string, string|null> $slots Additional slot contents by name
	 */
	public function render(array $data = [], array $slots = []): string
	{
		// always make sure that the snippet
		// is closed before it can be rendered
		if ($this->open === true) {
			$this->close();
		}

		foreach ($slots as $name => $content) {
			$this->slots[$name] = new Slot($name, $content);
		}

		// custom data overrides the data from the controller
		// as well as the data passed to the Snippet instance
		$data = array_replace_recursive($this->data, $data);

		return static::load(
			file: $this->file,
			data: $data,
			slots: $this->slots()
		);
	}

	/**
	 * Returns the root directory for all
	 * snippet templates
	 */
	public static function root(): string
	{
		/** @var string $root */
		$root = App::instance()->root('snippets');
		return $root;
	}

	/**
	 * Returns the data variables that get passed to a snippet
	 *
	 * @param $slots If null, an empty dummy object is used
	 */
	protected static function scope(
		array $data = [],
		Slots|null $slots = null
	): array {
		// initialize a dummy slots object and cache it for better performance
		$slots ??= static::$dummySlots ??= new Slots([]);
		$data    = [...App::instance()->data, ...$data];

		if (
			array_key_exists('slot', $data) === true ||
			array_key_exists('slots', $data) === true
		) {
			throw new InvalidArgumentException(
				message: 'Passing the $slot or $slots variables to snippets is not supported.'
			);
		}

		return [
			...$data,
			'slot'  => $slots->default,
			'slots' => $slots,
		];
	}

	/**
	 * Starts a new slot with the given name
	 */
	public function slot(string $name = 'default'): Slot
	{
		$slot = new Slot($name);
		$slot->open();

		$this->capture[] = $slot;

		return $slot;
	}

	/**
	 * Returns the slots collection
	 */
	public function slots(): Slots
	{
		return new Slots($this->slots);
	}
}
