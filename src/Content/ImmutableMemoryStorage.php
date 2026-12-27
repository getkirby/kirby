<?php

namespace Kirby\Content;

use Kirby\Cms\Language;
use Kirby\Cms\ModelState;
use Kirby\Cms\ModelWithContent;
use Kirby\Exception\LogicException;

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class ImmutableMemoryStorage extends MemoryStorage
{
	public function __construct(
		protected ModelWithContent $model,
		ModelWithContent|null $nextModel = null
	) {
		parent::__construct($model);

		if ($nextModel !== null) {
			ModelState::track($model, $nextModel);
		}
	}

	/**
	 * Immutable storage entries cannot be deleted
	 *
	 * @throws LogicException
	 */
	public function delete(VersionId $versionId, Language $language): void
	{
		$this->preventMutation('deleted');
	}

	/**
	 * Immutable storage entries cannot be moved
	 *
	 * @throws LogicException
	 */
	public function move(
		VersionId $fromVersionId,
		Language $fromLanguage,
		VersionId|null $toVersionId = null,
		Language|null $toLanguage = null,
		Storage|null $toStorage = null
	): void {
		$this->preventMutation('moved');
	}

	/**
	 * Returns the current state of the model
	 * if it has been replaced
	 */
	public function nextModel(): ModelWithContent|null
	{
		$next = ModelState::follow($this->model);

		return $next === $this->model ? null : $next;
	}

	/**
	 * Throws an exception to avoid the mutation of storage data
	 *
	 * @throws LogicException
	 */
	protected function preventMutation(string $mutation): void
	{
		throw new LogicException(
			message: 'Storage for the ' . $this->model::CLASS_ALIAS . ' is immutable and cannot be ' . $mutation . '. Make sure to use the last alteration of the object.'
		);
	}

	/**
	 * Immutable storage entries cannot be touched
	 *
	 * @throws LogicException
	 */
	public function touch(VersionId $versionId, Language $language): void
	{
		$this->preventMutation('touched');
	}

	/**
	 * Immutable storage entries cannot be updated
	 *
	 * @throws LogicException
	 */
	public function update(VersionId $versionId, Language $language, array $fields): void
	{
		$this->preventMutation('updated');
	}
}
