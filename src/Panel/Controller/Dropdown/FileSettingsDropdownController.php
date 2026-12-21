<?php

namespace Kirby\Panel\Controller\Dropdown;

use Kirby\Cms\File;
use Kirby\Cms\Find;
use Kirby\Cms\ModelWithContent;

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 *
 * @extends ModelSettingsDropdownController<File>
 */
class FileSettingsDropdownController extends ModelSettingsDropdownController
{
	/**
	 * @param File $model
	 */
	public function __construct(
		protected ModelWithContent $model
	) {
		parent::__construct();

		$query = $this->request->query();

		$this->context     = [
			'delete' => $query->bool('delete', true),
			'sort'   => $query->bool('sort', true),
			'view'   => $query->string('view')
		];
		$this->permissions = $this->model->panel()->options(['preview']);
	}

	public static function factory(string $parent, string $filename): static
	{
		return new static(model: Find::file($parent, $filename));
	}

	/**
	 * Provides options for the page dropdown
	 */
	public function load(): array
	{
		$url     = $this->model->panel()->url(true);
		$options = [];

		if ($this->view() === 'list') {
			$options[] = [
				'link'   => $this->model->previewUrl(),
				'target' => '_blank',
				'icon'   => 'open',
				'text'   => $this->i18n('open')
			];
			$options[] = '-';
		}

		$options[] = [
			'dialog'   => $url . '/changeName',
			'icon'     => 'title',
			'text'     => $this->i18n('rename'),
			'disabled' => $this->isDisabledOption('changeName')
		];

		if ($this->view() === 'list') {
			$options[] = [
				'dialog'   => $url . '/changeSort',
				'icon'     => 'sort',
				'text'     => $this->i18n('file.sort'),
				'disabled' => $this->isDisabledOption('sort')
			];
		}

		$options[] = [
			'dialog'   => $url . '/changeTemplate',
			'icon'     => 'template',
			'text'     => $this->i18n('file.changeTemplate'),
			'disabled' => $this->isDisabledOption('changeTemplate')
		];

		$options[] = '-';

		$options[] = [
			'click'    => 'replace',
			'icon'     => 'upload',
			'text'     => $this->i18n('replace'),
			'disabled' => $this->isDisabledOption('replace')
		];

		$options[] = '-';
		$options[] = [
			'dialog'   => $url . '/delete',
			'icon'     => 'trash',
			'text'     => $this->i18n('delete'),
			'disabled' => $this->isDisabledOption('delete')
		];

		return $options;
	}
}
