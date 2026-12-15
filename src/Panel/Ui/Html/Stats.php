<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;

/**
 * Mirrors `k-stats`
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Stats extends Markup
{
	/**
	 * @param $reports Props of each stat, as `Ui\Stat` renders them
	 */
	public function __construct(
		public array $reports,
		public string|null $class = null,
		public string $size = 'large'
	) {
	}

	public function node(): Element
	{
		return new Element('dl', [
			'class'     => ['k-stats', $this->class],
			'data-size' => $this->size
		], array_map(
			fn (array $report) => new Stat(...$report),
			$this->reports
		));
	}
}
