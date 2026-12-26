<?php

namespace Kirby\Template;

use Kirby\Exception\LogicException;
use Kirby\Toolkit\Str;
use Stringable;

/**
 * Simple stack storage for template output
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 */
class Stack
{
	/**
	 * Stacks currently capturing output
	 *
	 * @var list<array{name: string, unique: bool, level: int}>
	 */
	protected static array $active = [];

	/**
	 * Number of active captures at the start
	 * of each render cycle that is open
	 *
	 * @var list<int>
	 */
	protected static array $cycles = [];

	/**
	 * Deferred stack placeholders by their token
	 *
	 * @var array<string, array{name: string, glue: string, clear: bool}>
	 */
	protected static array $placeholders = [];

	/**
	 * Stored stack contents
	 *
	 * @var array<string, list<string>>
	 */
	protected static array $stacks = [];

	/**
	 * Starts capturing output for a stack
	 */
	public static function begin(string $name, bool $unique = false): void
	{
		ob_start();

		static::$active[] = [
			'name'   => $name,
			'unique' => $unique,
			'level'  => ob_get_level()
		];
	}

	/**
	 * Throws if the current render cycle left captures open
	 * @internal
	 * @since 6.0.5
	 *
	 * @throws LogicException
	 */
	public static function check(): void
	{
		$start = static::$cycles === [] ? 0 : end(static::$cycles);
		$open  = static::$active[$start] ?? null;

		if ($open !== null) {
			throw new LogicException(
				message: 'The "' . $open['name'] . '" stack has not been closed with `endpush()`'
			);
		}
	}

	/**
	 * Marks the end of a render cycle and discards
	 * captures it left open, e.g. after an exception
	 */
	public static function close(): void
	{
		$start = array_pop(static::$cycles);

		if ($start === null) {
			return;
		}

		// `Tpl::load()` has ended the buffer of the innermost capture,
		// so one buffer of the template is left over for each
		foreach (array_splice(static::$active, $start) as $capture) {
			ob_end_clean();
		}
	}

	/**
	 * Ends the last started stack capture
	 */
	public static function end(): void
	{
		$active = array_pop(static::$active);

		if ($active === null) {
			return;
		}

		// otherwise the stack would capture or close the wrong buffer
		if (ob_get_level() > $active['level']) {
			throw new LogicException(
				message: 'The "' . $active['name'] . '" stack cannot be closed: an output buffer started inside of it with `ob_start()` is still open'
			);
		}

		if (ob_get_level() < $active['level']) {
			throw new LogicException(
				message: 'The "' . $active['name'] . '" stack cannot be closed: its output was already ended inside of it, e.g. with `ob_end_clean()`'
			);
		}

		static::push(
			$active['name'],
			ob_get_clean(),
			$active['unique']
		);
	}

	/**
	 * Returns whether stacks are currently rendered
	 */
	public static function isRendering(): bool
	{
		return static::$cycles !== [];
	}

	/**
	 * Marks the beginning of a render cycle
	 */
	public static function open(): void
	{
		static::$cycles[] = count(static::$active);
	}

	/**
	 * Creates a placeholder for deferred rendering
	 */
	public static function placeholder(
		string $name,
		string $glue = PHP_EOL,
		bool $clear = true
	): string {
		$token = '<!--kirby-stack:' . Str::uuid() . '-->';

		static::$placeholders[$token] = [
			'name'  => $name,
			'glue'  => $glue,
			'clear' => $clear
		];

		return $token;
	}

	/**
	 * Pushes content to a stack
	 */
	public static function push(
		string $name,
		string|Stringable $content,
		bool $unique = false
	): void {
		$content = (string)$content;

		if (
			$unique === true &&
			in_array($content, static::$stacks[$name] ?? [], true) === true
		) {
			return;
		}

		static::$stacks[$name][] = $content;
	}

	/**
	 * Renders a stack and optionally clears it
	 */
	public static function render(
		string $name,
		string $glue = PHP_EOL,
		bool $clear = true
	): string {
		$content = implode($glue, static::$stacks[$name] ?? []);

		if ($clear === true) {
			unset(static::$stacks[$name]);
		}

		return $content;
	}

	/**
	 * Replaces placeholders with rendered stack contents
	 */
	public static function replace(string $content): string
	{
		if (static::$placeholders === []) {
			return $content;
		}

		foreach (static::$placeholders as $token => $config) {
			$content = str_replace(
				$token,
				static::render(...$config),
				$content
			);
		}

		static::$placeholders = [];

		return $content;
	}

	/**
	 * Resets all stacks
	 */
	public static function reset(): void
	{
		static::$active       = [];
		static::$cycles       = [];
		static::$placeholders = [];
		static::$stacks       = [];
	}
}
