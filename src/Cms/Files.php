<?php

namespace Kirby\Cms;

use Closure;
use Kirby\Exception\Exception;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\F;
use Kirby\Filesystem\File as FilesystemFile;
use Kirby\Filesystem\Zip;
use Kirby\Uuid\HasUuids;
use Throwable;

/**
 * The `$files` object extends the general
 * `Collection` class and refers to a
 * collection of files, i.e. images, documents
 * etc. Files can be filtered, searched,
 * converted, modified or evaluated.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 *
 * @template TValue of File
 * @extends Collection<TValue>
 */
class Files extends Collection
{
	use HasUuids;

	/**
	 * All registered files methods
	 *
	 * @var array<string, Closure>
	 */
	public static array $methods = [];

	/**
	 * @var Page|Site|User|null
	 */
	protected object|null $parent = null;

	/**
	 * Adds a single file or
	 * an entire second collection to the
	 * current collection
	 *
	 * @param Files<TValue>|TValue|string|null $object
	 * @return $this
	 * @throws InvalidArgumentException When no `File` or `Files` object or an ID of an existing file is passed
	 */
	public function add($object): static
	{
		// add a files collection
		if ($object instanceof self) {
			$this->data = array_replace($this->data, $object->data);

		// add a file by id
		} elseif (
			is_string($object) === true &&
			$file = App::instance()->file($object)
		) {
			$this->__set($file->id(), $file);

		// add a file object
		} elseif ($object instanceof File) {
			$this->__set($object->id(), $object);

		// give a useful error message on invalid input;
		// silently ignore "empty" values for compatibility with existing setups
		} elseif (in_array($object, [null, false, true], true) !== true) {
			throw new InvalidArgumentException(
				message: 'You must pass a Files or File object or an ID of an existing file to the Files collection'
			);
		}

		return $this;
	}

	/**
	 * Sort all given files by the
	 * order in the array
	 *
	 * @param list<string> $files List of file ids
	 * @param $offset Sorting offset
	 * @return $this
	 */
	public function changeSort(array $files, int $offset = 0): static
	{
		foreach ($files as $id) {
			if ($file = $this->get($id)) {
				$offset++;
				$file->changeSort($offset);
			}
		}

		return $this;
	}

	/**
	 * Deletes the files with the given IDs
	 * if they exist in the collection
	 *
	 * @throws Exception If not all files could be deleted
	 */
	public function delete(array $ids): void
	{
		$exceptions = [];

		// delete all files and collect errors
		foreach ($ids as $id) {
			try {
				// resolve the id or UUID and make sure
				// the file is part of this collection
				$model = $this->get($id) ?? $this->find($id);

				if (
					$model instanceof File === false ||
					$this->has($model) === false
				) {
					throw new NotFoundException(
						key: 'file.undefined'
					);
				}

				$model->delete();
			} catch (Throwable $e) {
				$exceptions[$id] = $e;
			}
		}

		if ($exceptions !== []) {
			throw new Exception(
				key: 'file.delete.multiple',
				details: $exceptions
			);
		}
	}

	/**
	 * Creates a files collection from an array of props
	 *
	 * @param array<array<string, mixed>> $files
	 */
	public static function factory(
		array $files,
		Page|Site|User $parent
	): static {
		$collection = new static([], $parent);

		foreach ($files as $props) {
			$props['collection'] = $collection;
			$props['parent']     = $parent;

			$file = File::factory($props);

			$collection->data[$file->id()] = $file;
		}

		return $collection;
	}

	/**
	 * Finds a file by its filename
	 * @internal Use `$files->find()` instead
	 * @return TValue|null
	 */
	public function findByKey(string $key): File|null
	{
		if ($file = $this->findByUuid($key, 'file')) {
			return $file;
		}

		return $this->get(ltrim($this->parent?->id() . '/' . $key, '/'));
	}

	/**
	 * Returns the file size for all
	 * files in the collection in a
	 * human-readable format
	 * @since 3.6.0
	 *
	 * @param $locale Locale for number formatting,
	 *               `null` for the current locale,
	 *               `false` to disable number formatting
	 */
	public function niceSize(string|false|null $locale = null): string
	{
		return F::niceSize($this->size(), $locale);
	}

	/**
	 * Returns the raw size for all
	 * files in the collection
	 * @since 3.6.0
	 */
	public function size(): int
	{
		return F::size($this->values(fn ($file) => $file->root()));
	}

	/**
	 * Returns the collection sorted by
	 * the sort number and the filename
	 * @return static<TValue>
	 */
	public function sorted(): static
	{
		return $this->sort('sort', 'asc', 'filename', 'asc');
	}

	/**
	 * Filter all files by the given template
	 *
	 * @param string|list<string>|null $template
	 * @return $this|static
	 */
	public function template(string|array|null $template): static
	{
		if (empty($template) === true) {
			return $this;
		}

		if ($template === 'default') {
			$template = ['default', ''];
		}

		return $this->filter(
			'template',
			is_array($template) ? 'in' : '==',
			$template
		);
	}

	/**
	 * Creates a zip archive from the files in this collection.
	 * They are stored uncompressed by default, as most uploads
	 * (images, videos, PDFs) are compressed already.
	 *
	 * @throws InvalidArgumentException If two files share a filename
	 * @throws Exception If the archive could not be created
	 * @since 6.1.0
	 */
	public function zip(
		string $to,
		bool $overwrite = false,
		bool $compress = false
	): FilesystemFile {
		$zip = new Zip($to);

		foreach ($this->data as $file) {
			$zip->add($file->root());
		}

		if ($zip->save($overwrite, $compress) !== true) {
			throw new Exception(
				message: 'The archive "' . $to . '" could not be created'
			);
		}

		return new FilesystemFile(['root' => $to]);
	}
}
