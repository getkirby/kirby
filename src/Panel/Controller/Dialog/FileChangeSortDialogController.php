<?php

namespace Kirby\Panel\Controller\Dialog;

use Kirby\Panel\Field;
use Kirby\Panel\Ui\Dialog;
use Kirby\Panel\Ui\Dialog\FormDialog;

/**
 * Controls the Panel dialog for changing the sorting number of a file
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class FileChangeSortDialogController extends FileDialogController
{
	public function load(): Dialog
	{
		return new FormDialog(
			fields: [
				'position' => Field::filePosition($this->file)
			],
			submitButton: $this->i18n('change'),
			value: [
				'position' => $this->file->sort()->isEmpty() ?
					$this->file->siblings(false)->count() + 1 :
					$this->file->sort()->toInt(),
			]
		);
	}

	public function submit(): array
	{
		$files    = $this->file->siblings()->sorted();
		$ids      = $files->keys();
		$newIndex = $this->request->body()->int('position', 0) - 1;
		$oldIndex = $files->indexOf($this->file);

		array_splice($ids, $oldIndex, 1);
		array_splice($ids, $newIndex, 0, $this->file->id());

		$files->changeSort($ids);

		return [
			'event' => 'file.sort',
		];
	}
}
