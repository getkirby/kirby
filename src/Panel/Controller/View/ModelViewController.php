<?php

namespace Kirby\Panel\Controller\View;

use Kirby\Cms\Language;
use Kirby\Cms\ModelWithContent;
use Kirby\Form\Fields;
use Kirby\Http\Uri;
use Kirby\Panel\Controller\ViewController;
use Kirby\Panel\Model;
use Kirby\Panel\Ui\Button\ViewButtons;
use Kirby\Panel\Ui\View;

/**
 * Controls a model view
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @template TModel of ModelWithContent
 * @template TPanel of Model
 */
abstract class ModelViewController extends ViewController
{
	protected Fields|null $fields = null;

	/** @var TModel */
	protected ModelWithContent $model;

	/** @var TPanel */
	protected Model $panel;

	/**
	 * @param TModel $model
	 */
	public function __construct(ModelWithContent $model)
	{
		parent::__construct();
		$this->model = $model;
		/** @var TPanel */
		$this->panel = $this->model->panel();
	}

	public function breadcrumb(): array
	{
		return [];
	}

	public function buttons(): ViewButtons
	{
		return ViewButtons::view($this);
	}

	public function component(): string
	{
		return 'k-' . ($this->model::CLASS_ALIAS ?? 'model') . '-view';
	}

	/**
	 * All fields of the model, shared between the
	 * tab props and the content versions
	 */
	public function fields(): Fields
	{
		return $this->fields ??= Fields::for($this->model, 'current');
	}

	public function load(): View
	{
		return new View(...$this->props());
	}

	/**
	 * @return TModel
	 */
	public function model(): ModelWithContent
	{
		return $this->model;
	}

	public function next(): array|null
	{
		return null;
	}

	public function prev(): array|null
	{
		return null;
	}

	/**
	 * Returns link url and title for optional sibling model
	 * and preserves tab selection
	 */
	protected static function prevNext(
		ModelWithContent|null $model = null,
		string $title = 'title'
	): array|null {
		if ($model === null) {
			return null;
		}

		$data = $model->panel()->toLink($title);

		$tab = $model->kirby()->request()->query()->string('tab', '');

		if ($tab !== '') {
			$uri = new Uri($data['link'], [
				'query' => ['tab' => $tab]
			]);

			$data['link'] = $uri->toString();
		}

		return $data;
	}

	public function props(): array
	{
		$versions = $this->versions();

		$props = [
			'component'   => $this->component(),
			'api'         => $this->panel->url(true),
			'breadcrumb'  => $this->breadcrumb(),
			'buttons'     => $this->buttons(),
			'id'          => $this->model->id(),
			'link'        => $this->panel->url(true),
			'lock'        => $this->model->lock()->toArray(),
			'next'        => $this->next(...),
			'permissions' => $this->model->guards()->availability(),
			'prev'        => $this->prev(...),
			'tabs'        => $this->tabs(),
			'title'       => $this->title(),
			'uuid'        => $this->model->uuid()?->toString(),
			'versions'    => [
				'latest'  => (object)$versions['latest'],
				'changes' => (object)$versions['changes']
			]
		];

		// only send the tab if it exists
		// this will let the vue component define
		// a proper default value
		if ($tab = $this->tab()) {
			$props['tab'] = $tab;
		}

		return $props;
	}

	public function tab(): array|null
	{
		$blueprint = $this->model->blueprint();
		$tab       = $blueprint->tab($this->request->query()->string('tab'));

		// fall back to the first tab if the requested tab does not exist
		$tab ??= $blueprint->tabs()->first();

		if ($tab === null) {
			return null;
		}

		return $tab->toViewProps($this->fields());
	}

	/**
	 * Returns the reduced props of all tabs for the tab bar.
	 * The full props of the active tab are sent separately
	 * via `::tab()`
	 */
	public function tabs(): array
	{
		return $this->model->blueprint()->tabs()->toButtonsProps();
	}

	abstract public function title(): string;

	/**
	 * Creates an array with two versions of the content:
	 * `latest` and `changes`.
	 *
	 * The content is passed through the Fields class
	 * to ensure that the content is in the correct format
	 * for the Panel. If there's no `changes` version, the `latest`
	 * version is used for both.
	 */
	public function versions(): array
	{
		$language = Language::ensure('current');
		$fields   = $this->fields();

		$latestVersion  = $this->model->version('latest');
		$changesVersion = $this->model->version('changes');

		$latestContent = $latestVersion->content($language)->toArray();
		$latest        = $fields->reset()->fill($latestContent)->toFormValues();
		$changes       = $latest;

		// read the raw fields to find out whether the changes version really
		// holds content. `Version::content()` would not tell us: for a
		// secondary language it quietly falls back to the default language.
		$changed = $changesVersion->read($language) ?? [];

		// the lock is not content and is dropped by `Version::content()`
		unset($changed['lock']);

		if ($changed !== []) {
			$changesContent = $changesVersion->content($language)->toArray();
			$changes        = $fields->reset()->fill($changesContent)->toFormValues();
		}

		// never send values to the Panel that the user may not see
		return [
			'latest'  => $fields->accessibleValues($latest),
			'changes' => $fields->accessibleValues($changes)
		];
	}
}
