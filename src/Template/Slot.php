<?php

namespace Kirby\Template;

use Kirby\Exception\LogicException;
use Stringable;

/**
 * The slot class catches all content
 * between the beginning and the end of
 * a slot. Slot content is then stored
 * in the Slots collection.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class Slot implements Stringable
{
	/**
	 * The captured slot content
	 */
	public string|null $content;

	/**
	 * Output buffer level of the opened slot
	 */
	protected int $level = 0;

	/**
	 * The name that was declared during
	 * the definition of the slot
	 */
	protected string $name;

	/**
	 * Keeps track of the slot state
	 */
	protected bool $open = false;

	/**
	 * Creates a new slot
	 */
	public function __construct(string $name, string|null $content = null)
	{
		$this->name    = $name;
		$this->content = $content;
	}

	/**
	 * Renders the slot content or an empty string
	 * if the slot is empty.
	 */
	public function __toString(): string
	{
		return $this->render() ?? '';
	}

	/**
	 * Opens a slot in the current snippet;
	 * used by the `slot()` helper
	 */
	public static function begin(string $name = 'default'): static|null
	{
		return Snippet::$current?->slot($name);
	}

	/**
	 * Closes a slot and catches all the content
	 * that has been printed since the slot has
	 * been opened
	 */
	public function close(): void
	{
		if ($this->open === false) {
			throw new LogicException(message: 'The slot has not been opened');
		}

		// otherwise the slot would capture or close the wrong buffer
		if (ob_get_level() > $this->level) {
			throw new LogicException(
				message: 'The "' . $this->name . '" slot cannot be closed: an output buffer started inside of it, e.g. with `ob_start()` or `push()`, is still open'
			);
		}

		if (ob_get_level() < $this->level) {
			throw new LogicException(
				message: 'The "' . $this->name . '" slot cannot be closed: its output was already ended inside of it, e.g. with `ob_end_clean()`'
			);
		}

		$this->content = (string)ob_get_clean();
		$this->open    = false;
	}

	/**
	 * Closes the last opened slot of the current
	 * snippet; used by the `endslot()` helper
	 */
	public static function end(): void
	{
		Snippet::$current?->endslot();
	}

	/**
	 * Returns whether the slot is currently
	 * open and being buffered
	 */
	public function isOpen(): bool
	{
		return $this->open;
	}

	/**
	 * Returns the slot name
	 */
	public function name(): string
	{
		return $this->name;
	}

	/**
	 * Opens the slot and starts output buffering
	 */
	public function open(): void
	{
		if ($this->open === true) {
			throw new LogicException(
				message: 'The slot has already been opened'
			);
		}

		$this->open = true;

		ob_start();

		$this->level = ob_get_level();
	}

	/**
	 * Returns the slot content
	 */
	public function render(): string|null
	{
		return $this->content;
	}
}
