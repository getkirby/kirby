<?php

namespace Kirby\Cms;

use Closure;
use Kirby\Content\ImmutableMemoryStorage;
use Kirby\Content\MemoryStorage;
use Kirby\Content\VersionCache;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\LogicException;
use Kirby\Filesystem\F;
use Kirby\Filesystem\File as FilesystemFile;
use Kirby\Toolkit\BlockCollectionAccess;
use Kirby\Uuid\Uuid;
use Kirby\Uuid\Uuids;

/**
 * FileActions
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 *
 * @mixin File
 */
trait FileActions
{
	protected function changeExtension(
		File $file,
		string|null $extension = null
	): File {
		return $file->changeName($file->name(), false, $extension);
	}

	/**
	 * Renames the file (optionally also the extension).
	 * The store is used to actually execute this.
	 *
	 * @throws LogicException
	 */
	#[BlockCollectionAccess]
	public function changeName(
		string $name,
		bool $sanitize = true,
		string|null $extension = null
	): static {
		if ($sanitize === true) {
			// sanitize the basename part only
			// as the extension isn't included in $name
			$name = F::safeBasename($name, false);
		}

		// if no extension is passed, make sure to maintain current one
		$extension ??= $this->extension();

		// don't rename if not necessary
		if (
			$name === $this->name() &&
			$extension === $this->extension()
		) {
			return $this;
		}

		return $this->commit(
			action:    'changeName',
			arguments: [
				'file'      => $this,
				'name'      => $name,
				'extension' => $extension
			],
			callback: function (
				File $oldFile,
				string $name,
				string $extension
			): File {
				$newFile = $oldFile->clone([
					'filename' => $name . '.' . $extension,
				]);

				// remove all public versions, lock and clear UUID cache
				$oldFile->unpublish();

				if ($oldFile->exists() === false) {
					return $newFile;
				}

				if ($newFile->exists() === true) {
					throw new LogicException(
						message: 'The new file exists and cannot be overwritten'
					);
				}

				// rename the main file
				F::move($oldFile->root(), $newFile->root());

				// hard reset for the version cache
				// to avoid broken/overlapping file references
				VersionCache::reset();

				// move the content storage versions
				$oldFile->storage()->moveAll(to: $newFile->storage());

				// update collections
				$newFile->parent()->files()->remove($oldFile->id());
				$newFile->parent()->files()->set($newFile->id(), $newFile);

				$newFile->uuid()?->populate();

				return $newFile;
			}
		);
	}

	/**
	 * Changes the file's sorting number in the meta file
	 */
	#[BlockCollectionAccess]
	public function changeSort(int $sort): static
	{
		// skip if the sort number stays the same
		if ($this->sort()->toString() === (string)$sort) {
			return $this;
		}

		return $this->commit(
			action:    'changeSort',
			arguments: [
				'file'     => $this,
				'position' => $sort
			],
			callback: function (File $file, int $sort): File {
				// make sure to update the sort in the changes version as well
				// otherwise the new sort would be lost as soon as the changes are saved
				if ($file->version('changes')->exists() === true) {
					$file->version('changes')->update(['sort' => $sort]);
				}

				return $file->save(['sort' => $sort], 'default');
			}
		);
	}

	/**
	 * @return $this|static
	 */
	#[BlockCollectionAccess]
	public function changeTemplate(string|null $template): static
	{
		if ($template === $this->template()) {
			return $this;
		}

		return $this->commit(
			action:    'changeTemplate',
			arguments: [
				'file'     => $this,
				'template' => $template ?? 'default'
			],
			callback: function (File $oldFile, string $template): File {
				// convert to new template/blueprint incl. content
				$file = $oldFile->convertTo($template);

				// resize the file if configured by new blueprint
				$create = $file->blueprint()->create();
				$file   = $file->manipulate($create);

				return $file;
			}
		);
	}

	/**
	 * Commits a file action, by following these steps
	 *
	 * 1. checks the action guards
	 * 2. applies the `before` hook
	 * 3. checks the action guards again
	 * 4. runs the action callback
	 * 5. updates the app-wide model state
	 * 6. applies the `after` hook, flushes the pages cache
	 *    and returns the result of the hook
	 */
	protected function commit(
		string $action,
		array $arguments,
		Closure $callback
	): mixed {
		$commit = new ModelCommit(
			model: $this,
			action: $action
		);

		return $commit->call($arguments, $callback);
	}

	/**
	 * Copy the file to the given page
	 */
	#[BlockCollectionAccess]
	public function copy(Page $page): static
	{
		F::copy(
			$this->root(),
			$page->root() . '/' . $this->filename()
		);

		$copy = new static([
			'parent'   => $page,
			'filename' => $this->filename(),
		]);

		$this->storage()->copyAll(to: $copy->storage());

		// overwrite with new UUID (remove old, add new)
		if (Uuids::enabled() === true) {
			$copy = $copy->save(['uuid' => Uuid::generate()]);
			$copy->uuid()->populate();
		}

		return $copy;
	}

	/**
	 * Creates a new file on disk and returns the
	 * File object. The store is used to handle file
	 * writing, so it can be replaced by any other
	 * way of generating files.
	 *
	 * @param array<string, mixed> $props
	 * @param $move If set to `true`, the source will be deleted
	 * @throws InvalidArgumentException
	 * @throws LogicException
	 */
	#[BlockCollectionAccess]
	public static function create(array $props, bool $move = false): static
	{
		$props = static::normalizeProps($props);

		// create the basic file and a test upload object
		$file = File::factory([
			...$props,
			'content'      => null,
			'translations' => null,
		]);

		$upload   = new FilesystemFile(root: $props['source']);
		$existing = null;

		// check the rules before any user input is passed
		// through the field classes
		$file->guards()->ensureExecutable('create', $upload);

		// merge the content with the defaults and run it through
		// the fields to apply their save handlers
		$props['content'] = $file->createContent($props['content']);

		// reuse the existing content if the uploaded file
		// is identical to an existing file
		if ($file->exists() === true) {
			$existing = $file->parent()->file($file->filename());

			if (
				$file->sha1() === $upload->sha1() &&
				$file->template() === $existing->template()
			) {
				// read the content of the existing file and use it
				$props['content'] = $existing->content()->toArray();
			}
		}

		// make sure that a UUID gets generated
		// and added to content right away
		if (Uuids::enabled() === true) {
			$props['content']['uuid'] ??= Uuid::generate();
		}

		// keep the initial storage class
		$storage = $file->storage()::class;

		// make sure that the temporary file is stored in memory
		$file->changeStorage(
			toStorage: MemoryStorage::class,
			// when there’s already an existing file,
			// we need to make sure that the content is
			// copied to memory and the existing content
			// storage entry is not deleted by this step
			copy: $existing !== null
		);

		// inject the content
		$file->setContent($props['content']);

		// inject the translations and run their content through
		// the fields to apply their save handlers
		$file->setTranslations(
			$file->createTranslations($props['translations'] ?? null)
		);

		// resize/crop options from the blueprint for the upload
		$create = $file->blueprint()->create();

		return $file->commit(
			action:    'create',
			arguments: [
				'file'   => $file,
				'upload' => $upload
			],
			callback: function (
				File $file,
				FilesystemFile $upload
			) use ($create, $move, $storage): File {
				// remove all public versions, lock and clear UUID cache
				$file->unpublish();

				// only move the original source if intended
				$method = $move === true ? 'move' : 'copy';

				// overwrite the original
				if (F::$method($upload->root(), $file->root(), true) !== true) {
					// @codeCoverageIgnoreStart
					throw new LogicException(
						message: 'The file could not be created'
					);
					// @codeCoverageIgnoreEnd
				}

				// store the content first, manipulate() works on a fresh clone
				$file->changeStorage($storage);

				// resize the file on upload if configured
				$file = $file->manipulate($create);

				$file->uuid()?->populate();

				// return a fresh clone
				return $file->clone();
			}
		);
	}

	/**
	 * Deletes the file. The store is used to
	 * manipulate the filesystem or whatever you prefer.
	 */
	#[BlockCollectionAccess]
	public function delete(): bool
	{
		return $this->commit(
			action:    'delete',
			arguments: ['file' => $this],
			callback:  function (File $file): bool {
				$old = $file->clone();

				// keep the content in immutable memory storage
				// to still have access to it in after hooks
				$file->changeStorage(ImmutableMemoryStorage::class);

				// clear UUID cache
				$file->uuid()?->clear();

				// remove all public versions and clear the UUID cache
				$old->unpublish();

				// delete all versions
				$old->versions()->delete();

				// delete the file from disk
				F::remove($old->root());

				return true;
			}
		);
	}

	/**
	 * Resizes/crops the original file with Kirby's thumb handler;
	 * without re-encoding it if only its EXIF tags change
	 * or no driver can change its pixels
	 *
	 * @param array<string, mixed>|null $options
	 */
	#[BlockCollectionAccess]
	public function manipulate(array|null $options = []): static
	{
		// nothing to process
		if ($options === null || $options === []) {
			return $this;
		}

		// originals ignore the `thumbs` defaults
		$darkroom = $this->kirby()->darkroom(defaults: false);

		// planned from the file on disk, which
		// may have been replaced since it was read
		$root   = $this->root();
		$source = $darkroom->open($root);
		$plan   = $darkroom->tryPlan($source, $options);

		// nothing but the EXIF tags change, e.g. a width above the
		// image's own or without a driver, which stripping doesn't need
		if ($plan === null || $plan->isCopy() === true) {
			if ($darkroom->tryStrip($source, $root, $options['strip'] ?? null) === false) {
				return $this;
			}

			return $this->clone();
		}

		// the same format keeps the file's name;
		// the plan's options leave nothing to the defaults
		if ($plan->format === $plan->source->format()) {
			$this->kirby()->thumb($root, $root, [
				...$plan->toArray(),
				'format' => null
			]);

			return $this->clone();
		}

		// another format replaces the bytes, then the extension
		$extension = $plan->format->extension();
		$tmp       = dirname($root) . '/.' . basename($root) . '.' . $extension;

		$this->kirby()->thumb($root, $tmp, $plan->toArray());
		F::move($tmp, $root, true);

		$file = $this->clone();

		return $file->changeExtension($file, $extension);
	}

	/**
	 * Removes props that must not be injected
	 * and fills in the defaults for a new file
	 *
	 * @param array<string, mixed> $props
	 * @return array<string, mixed>
	 */
	protected static function normalizeProps(array $props): array
	{
		// Prevent injecting blueprint as this always must be derived from
		// the template/model name and blueprint object in the app,
		// never directly be supplied by the caller
		unset($props['blueprint']);

		if (isset($props['source'], $props['parent']) === false) {
			throw new InvalidArgumentException(
				message: 'Please provide the "source" and "parent" props for the File'
			);
		}

		$content  = (array)($props['content']  ?? []);
		$template = $props['template'] ?? 'default';

		// prefer the filename from the props
		$filename = $props['filename'] ?? basename($props['source']);
		$filename = F::safeName($filename);

		return [
			...$props,
			'content'  => $content,
			'filename' => $filename,
			'model'    => $props['model'] ?? $template,
			'template' => $template,
		];
	}

	/**
	 * Move the file to the public media folder
	 * if it's not already there.
	 *
	 * @return $this
	 */
	#[BlockCollectionAccess]
	public function publish(): static
	{
		Media::publish($this, $this->mediaRoot());
		return $this;
	}

	/**
	 * Replaces the file. The source must
	 * be an absolute path to a file or a Url.
	 * The store handles the replacement so it
	 * finally decides what it will support as
	 * source.
	 *
	 * @param $move If set to `true`, the source will be deleted
	 * @throws LogicException
	 */
	#[BlockCollectionAccess]
	public function replace(string $source, bool $move = false): static
	{
		$file = $this->clone();

		return $this->commit(
			action:    'replace',
			arguments: [
				'file'   => $file,
				'upload' => new FilesystemFile(root: $source)
			],
			callback: function (
				File $file,
				FilesystemFile $upload
			) use ($move): File {
				// delete all public versions
				$file->unpublish(true);

				// only move the original source if intended
				$method = $move === true ? 'move' : 'copy';

				// overwrite the original
				if (F::$method($upload->root(), $file->root(), true) !== true) {
					throw new LogicException(
						message: 'The file could not be created'
					);
				}

				// apply the resizing/crop options from the blueprint
				$create = $file->blueprint()->create();
				$file   = $file->manipulate($create);

				// return a fresh clone
				return $file->clone();
			}
		);
	}

	/**
	 * Remove all public versions of this file
	 *
	 * @return $this
	 */
	#[BlockCollectionAccess]
	public function unpublish(bool $onlyMedia = false): static
	{
		// unpublish media files
		Media::unpublish($this->parent()->mediaRoot(), $this);

		if ($onlyMedia === false) {
			// clear UUID cache
			$this->uuid()?->clear();
		}

		return $this;
	}

	/**
	 * Updates the file's data and ensures that
	 * media files get wiped if `focus` changed
	 *
	 * @throws InvalidArgumentException If the input array contains invalid values
	 */
	#[BlockCollectionAccess]
	public function update(
		array|null $input = null,
		string|null $languageCode = null,
		bool $validate = false
	): static {
		// delete all public media versions when focus field gets changed
		if (
			$input !== null &&
			array_key_exists('focus', $input) === true &&
			$input['focus'] !== $this->focus()->value()
		) {
			$this->unpublish(true);
		}

		return parent::update($input, $languageCode, $validate);
	}
}
