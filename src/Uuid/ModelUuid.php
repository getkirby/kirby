<?php

namespace Kirby\Uuid;

use Kirby\Cms\File;
use Kirby\Cms\ModelWithContent;
use Kirby\Content\PlainTextStorage;
use Kirby\Exception\NotFoundException;

/**
 * Base for UUIDs for models where id string
 * is stored in the content, such as pages and files
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     3.8.0
 *
 * @template TModel of ModelWithContent
 * @extends Uuid<TModel>
 */
abstract class ModelUuid extends Uuid
{
	/**
	 * Looks up UUID in local and global index
	 * and returns the identifiable model object
	 *
	 * @return TModel|null
	 */
	protected function findByIndex(): Identifiable|null
	{
		foreach ($this->indexes() as $model) {
			if (static::retrieveId($model) === $this->id()) {
				return $model;
			}
		}

		return null;
	}

	/**
	 * Returns the UUID's id string; if not set yet,
	 * creates a new unique ID and writes it to content file
	 */
	public function id(): string
	{
		$id = $this->uri->host();

		if ($id !== null && $id !== '') {
			return $id;
		}

		$id = static::generate();

		$this->storeId($id);
		$this->uri->host($id);

		return $id;
	}

	/**
	 * Checks whether the model actually still holds the
	 * UUID identifier that was looked up
	 *
	 * @param TModel|null $model
	 */
	protected function isFor(Identifiable|null $model): bool
	{
		if ($model === null) {
			return false;
		}

		return static::retrieveId($model) === $this->uri->host();
	}

	/**
	 * Retrieves the ID string (UUID without scheme) for the model
	 * from the content file, if it is already stored there
	 *
	 * @param ModelWithContent $model
	 */
	public static function retrieveId(Identifiable $model): string|null
	{
		return $model->content('default')->get('uuid')->value();
	}

	/**
	 * Stores the UUID for the model and makes sure
	 * to update the content file and content object cache
	 *
	 * @throws NotFoundException If the model has been moved or deleted in the meantime
	 */
	protected function storeId(string $id): void
	{
		$data = $this->model->content('default')->toArray();

		// check for an empty content array
		// and read content from file again,
		// just to be sure we don't lose content
		if ($data === []) {
			usleep(1000);
			$data = $this->model->version()->read('default');
		}

		// add the UUID to the content array
		if (empty($data['uuid']) === true) {
			$data['uuid'] = $id;
		}

		// don't recreate the old directory with a new UUID if a
		// parallel request has moved or deleted the model
		$storage = $this->model->storage();

		if (
			$storage instanceof PlainTextStorage &&
			$storage->hasLostRoot() === true
		) {
			throw match (true) {
				$this->model instanceof File => new NotFoundException(
					key: 'file.notFound',
					data: ['filename' => $this->model->filename()]
				),
				default => new NotFoundException(
					key: 'page.notFound',
					data: ['slug' => $this->model->id()]
				)
			};
		}

		// overwrite the content in the file;
		// use the most basic write method to avoid object cloning
		$this->model->version()->save($data, 'default');
	}
}
