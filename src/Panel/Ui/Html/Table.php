<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;

/**
 * Mirrors `k-table` without index, options,
 * selection or sorting
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Table extends Markup
{
	/**
	 * @param $columns Column definitions by id
	 * @param $rows Cell nodes by column id
	 */
	public function __construct(
		public array $columns,
		public array $rows,
		public string|null $class = null,
		public string|null $empty = null,
		public bool $responsive = true
	) {
	}

	public function node(): Element
	{
		$rows = array_map(
			fn (array $row) => new Element('tr', [
				'data-selecting'  => false,
				'data-selectable' => false,
				'data-sortable'   => false
			], array_map(
				fn (string $id) => new Element('td', [
					'class'          => ['k-table-cell', 'k-table-column'],
					'data-align'     => $this->columns[$id]['align'] ?? null,
					'data-column-id' => $id,
					'data-mobile'    => $this->columns[$id]['mobile'] ?? false,
					'style'          => ['width' => static::width($this->columns[$id]['width'] ?? null)]
				], [$row[$id] ?? null]),
				array_keys($this->columns)
			)),
			$this->rows
		);

		if ($rows === []) {
			$rows[] = new Element('tr', [], [
				new Element('td', [
					'colspan' => count($this->columns),
					'class'   => 'k-table-empty'
				], [$this->empty ?? ''])
			]);
		}

		$head = [];

		foreach ($this->columns as $id => $column) {
			$head[] = new Element('th', [
				'data-align'      => $column['align'] ?? null,
				'data-column-id'  => $id,
				'data-has-button' => false,
				'data-mobile'     => $column['mobile'] ?? null,
				'style'           => ['width' => static::width($column['width'] ?? null)],
				'class'           => 'k-table-column'
			], [$column['label'] ?? ucfirst($id)]);
		}

		return new Element('div', [
			'aria-disabled'   => false,
			'class'           => ['k-table', $this->class],
			'data-responsive' => $this->responsive
		], [
			new Element('table', [
				'data-disabled'  => false,
				'data-indexed'   => false,
				'data-selecting' => false
			], [
				new Element('thead', [], [new Element('tr', [], $head)]),
				new Element('tbody', [], $rows)
			])
		]);
	}

	/**
	 * Mirrors the column widths of `k-table`,
	 * e.g. `1/3` as `33.33%`
	 */
	protected static function width(mixed $width): string
	{
		if (is_string($width) === false) {
			return 'auto';
		}

		if (str_contains($width, '/') === false) {
			return $width;
		}

		[$a, $b] = array_map(floatval(...), explode('/', $width, 2));

		if ($a === 0.0 || $b === 0.0) {
			return '100%';
		}

		return round(100 / $b * $a, 2) . '%';
	}
}
