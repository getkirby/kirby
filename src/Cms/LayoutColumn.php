<?php

namespace Kirby\Cms;

use Kirby\Toolkit\Str;

/**
 * Represents a single layout column with
 * multiple blocks
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     3.5.0
 *
 * @extends Item<LayoutColumns>
 */
class LayoutColumn extends Item
{
	use HasMethods;

	public const string ITEMS_CLASS = LayoutColumns::class;

	protected Blocks $blocks;
	protected string $width;

	/**
	 * Creates a new LayoutColumn object
	 *
	 * @param array<string, mixed> $params
	 */
	public function __construct(array $params = [])
	{
		parent::__construct($params);

		$this->blocks = Blocks::factory($params['blocks'] ?? [], [
			'field'  => $this->field,
			'parent' => $this->parent
		]);

		$this->width = $params['width'] ?? '1/1';
	}

	/**
	 * Magic getter function
	 */
	public function __call(string $method, mixed $args): mixed
	{
		// layout column methods
		if ($this->hasMethod($method) === true) {
			return $this->callMethod($method, $args);
		}

		return null;
	}

	/**
	 * Returns the blocks collection
	 *
	 * @param $includeHidden Sets whether to include hidden blocks
	 */
	public function blocks(bool $includeHidden = false): Blocks
	{
		if ($includeHidden === false) {
			return $this->blocks->filter('isHidden', false);
		}

		return $this->blocks;
	}

	/**
	 * Checks if the column is empty
	 * @since 3.5.2
	 */
	public function isEmpty(): bool
	{
		return $this->blocks()->isEmpty();
	}

	/**
	 * Checks if the column is not empty
	 * @since 3.5.2
	 */
	public function isNotEmpty(): bool
	{
		return $this->isEmpty() === false;
	}

	/**
	 * Returns the number of columns this column spans
	 */
	public function span(int $columns = 12): int
	{
		$fraction = Str::split($this->width, '/');
		$a = $fraction[0] ?? 1;
		$b = $fraction[1] ?? 1;

		// invalid widths span all columns
		if (
			is_numeric($a) === false ||
			is_numeric($b) === false ||
			(float)$b === 0.0
		) {
			return $columns;
		}

		return (int)($columns * $a / $b);
	}

	/**
	 * The result is being sent to the editor
	 * via the API in the panel
	 *
	 * @return array{blocks: list<mixed>, id: string, width: string}
	 */
	public function toArray(): array
	{
		return [
			'blocks' => $this->blocks(true)->toArray(),
			'id'     => $this->id(),
			'width'  => $this->width(),
		];
	}

	/**
	 * Returns the width of the column
	 */
	public function width(): string
	{
		return $this->width;
	}
}
