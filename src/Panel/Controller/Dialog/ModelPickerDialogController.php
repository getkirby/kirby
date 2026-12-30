<?php

namespace Kirby\Panel\Controller\Dialog;

use Kirby\Cms\ModelWithContent;
use Kirby\Panel\Collector\ModelsCollector;
use Kirby\Panel\Controller\DialogController;
use Kirby\Panel\Ui\Dialog;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;
use Kirby\Uuid\Permalink;

/**
 * Controls a Panel dialog for selecting
 * models (pages, files, users)
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 *
 * @template TModel of ModelWithContent
 */
abstract class ModelPickerDialogController extends DialogController
{
	public int $page = 1;
	public string|null $search = null;

	public function __construct(
		public ModelWithContent $model,
		public bool $hasSearch = true,
		public array|string|false|null $image = [],
		public string|null $info = null,
		public string $layout = 'list',
		public int|null $max = null,
		public bool $multiple = true,
		public string|null $size = null,
		public string|null $text = null,
	) {
		parent::__construct();

		$query = $this->request->query();
		$page  = $query->int('page', 1);

		// values below 1 fall back to the first page
		$this->page   = $page > 0 ? $page : 1;
		$this->search = $query->string('search');
	}

	/**
	 * Returns the collector to retrieve the
	 * queried, searched, sorted and paginated models
	 */
	abstract public function collector(): ModelsCollector;

	abstract protected function empty(): array;

	/**
	 * Finds a model by its ID
	 *
	 * @return TModel|null
	 */
	abstract public function find(string $id): ModelWithContent|null;

	/**
	 * Returns the picker data for a model
	 *
	 * @param TModel $model
	 */
	abstract public function item(ModelWithContent $model): array;

	/**
	 * Fetches all items for the picker
	 */
	public function items(): array
	{
		return $this->collector()->models(paginated: true)->values($this->item(...));
	}

	/**
	 * Load the picker dialog
	 */
	public function load(): Dialog
	{
		return new Dialog(...$this->props());
	}

	/**
	 * Returns the props for the dialog
	 */
	public function props(): array
	{
		return [
			'component'  => 'k-model-picker-dialog',
			'empty'      => $this->empty(),
			'hasSearch'  => $this->hasSearch,
			'items'      => $this->items(),
			'layout'     => $this->layout,
			'max'        => $this->max,
			'multiple'   => $this->multiple,
			'pagination' => $this->collector()->pagination()->toArray(),
			'size'       => $this->size,
			'value'      => $this->value()
		];
	}

	/**
	 * IDs of the currently selected models
	 */
	protected function value(): array
	{
		// the Panel sends the selection in the body,
		// as many IDs would make the URL too long
		$ids =
			$this->request->body()->get('value') ??
			$this->request->query()->get('value', '');

		return A::map(Str::split($ids), Permalink::toUuid(...));
	}
}
