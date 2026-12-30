<?php

namespace Kirby\Panel\Controller\Search;

use Kirby\Cms\Collection;
use Kirby\Cms\ModelWithContent;
use Kirby\Panel\Controller\SearchController;
use Kirby\Panel\Ui\Item\ModelItem;

/**
 * Controls the search requests for a model type
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @template TModel of ModelWithContent
 */
abstract class ModelsSearchController extends SearchController
{
	/**
	 * @param TModel $model
	 */
	abstract public function item(ModelWithContent $model): ModelItem;

	public function load(): array
	{
		$models = $this->models();

		if ($this->limit !== null) {
			$models = $models->paginate($this->limit, $this->page);
		}

		return [
			'pagination' => $models->pagination()?->toArray(),
			'results'    => $models->values(
				fn ($model) => $this->item($model)->props()
			),
		];
	}

	abstract public function models(): Collection;
}
