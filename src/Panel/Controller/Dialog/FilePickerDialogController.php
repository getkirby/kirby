<?php

namespace Kirby\Panel\Controller\Dialog;

use Kirby\Cms\File;
use Kirby\Cms\ModelWithContent;
use Kirby\Panel\Collector\FilesCollector;
use Kirby\Panel\Ui\Item\FileItem;
use Kirby\Toolkit\A;
use Kirby\Uuid\Uuids;

/**
 * Controls the Panel dialog for selecting files
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 *
 * @extends ModelPickerDialogController<File>
 */
class FilePickerDialogController extends ModelPickerDialogController
{
	protected FilesCollector|null $collector = null;

	public function __construct(
		ModelWithContent $model,
		bool $hasSearch = true,
		array|string|false|null $image = [],
		string|null $info = null,
		string $layout = 'list',
		public int|null $limit = null,
		int|null $max = null,
		bool $multiple = true,
		public string|null $query = null,
		string|null $size = null,
		string|null $text = null
	) {
		parent::__construct(
			model:     $model,
			hasSearch: $hasSearch,
			image:     $image,
			info:      $info,
			layout:    $layout,
			max:       $max,
			multiple:  $multiple,
			size:      $size,
			text:      $text,
		);
	}

	public function collector(): FilesCollector
	{
		return $this->collector ??= new FilesCollector(
			limit:  $this->limit,
			page:   $this->page,
			parent: $this->model,
			query:  $this->query(),
			search: $this->search,
		);
	}

	protected function empty(): array
	{
		return [
			'icon' => 'image',
			'text' => $this->i18n('dialog.files.empty')
		];
	}

	public function find(string $id): File|null
	{
		return $this->kirby->file($id, $this->model);
	}

	/**
	 * Returns the item data for a file
	 * @param File $model
	 */
	public function item(ModelWithContent $model): array
	{
		$parent = $model->parent();

		// only compare parent and model if they are of the same type
		// (e.g. `User::is()` only accepts users)
		$isRelative =
			$this->model instanceof $parent &&
			$parent->is($this->model) === true;

		return (new FileItem(
			file: $model,
			dragTextIsAbsolute: $isRelative === false,
			image: $this->image,
			info: $this->info,
			layout: $this->layout,
			text: $this->text
		))->props();
	}

	public function query(): string
	{
		if ($this->query !== null) {
			return $this->query;
		}

		if ($this->model instanceof File) {
			return 'file.siblings.sorted';
		}

		return $this->model::CLASS_ALIAS . '.files.sorted';
	}

	/**
	 * IDs of the currently selected files with the UUID shortcut
	 * that the Panel sends restored (e.g. `@abc` to `file://abc`)
	 */
	protected function value(): array
	{
		return A::map(parent::value(), function (string $id): string {
			if (Uuids::enabled() === true && str_starts_with($id, '@') === true) {
				return 'file://' . substr($id, 1);
			}

			return $id;
		});
	}
}
