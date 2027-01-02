<?php

namespace Kirby\Cms;

use WeakMap;

/**
 * The ModelState class is used to update app-wide model states.
 * It's mainly used in the `ModelCommit` class to update the
 * state of the given model after the action has been
 * executed.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class ModelState
{
	/**
	 * The models that replaced their outdated counterparts
	 *
	 * @var WeakMap<ModelWithContent, ModelWithContent>|null
	 */
	protected static WeakMap|null $next = null;

	/**
	 * Follows all tracked changes of the given
	 * model and returns its current state
	 * @since 6.1.0
	 */
	public static function follow(ModelWithContent $model): ModelWithContent
	{
		while ($next = static::$next[$model] ?? null) {
			$model = $next;
		}

		return $model;
	}

	/**
	 * Keeps track of the model that replaces the given one
	 * @since 6.1.0
	 */
	public static function track(
		ModelWithContent $current,
		ModelWithContent $next
	): void {
		if ($current === $next) {
			return;
		}

		static::$next ??= new WeakMap();
		unset(static::$next[$current]);

		// avoid endless loops if an older model is used again
		if (static::follow($next) === $current) {
			unset(static::$next[$next]);
		}

		static::$next[$current] = $next;
	}

	/**
	 * Updates the state of the given model.
	 *
	 * @template TModel of ModelWithContent
	 * @param TModel $current
	 * @param TModel|bool|null $next
	 */
	public static function update(
		string $method,
		ModelWithContent $current,
		ModelWithContent|bool|null $next = null,
		ModelWithContent|Site|null $parent = null
	): void {
		// normalize the method
		$method = match ($method) {
			'append', 'create' => 'append',
			'remove', 'delete' => 'remove',
			'duplicate'        => false, // The models need to take care of this
			default            => 'update'
		};

		if ($method === false) {
			return;
		}

		if ($next instanceof ModelWithContent) {
			static::track($current, $next);
		}

		match (true) {
			$current instanceof File => static::updateFile($method, $current, $next),
			$current instanceof Page => static::updatePage($method, $current, $next, $parent),
			$current instanceof Site => static::updateSite($current, $next),
			$current instanceof User => static::updateUser($method, $current, $next),
		};
	}

	/**
	 * Updates the state of the given file.
	 *
	 * @param 'append'|'remove'|'update' $method
	 */
	protected static function updateFile(
		string $method,
		File $current,
		File|bool|null $next = null
	): void {
		$next = $next instanceof File ? $next : $current;

		// update the files collection
		$next->parent()->files()->$method($next);
	}

	/**
	 * Updates the state of the given page.
	 *
	 * @param 'append'|'remove'|'update' $method
	 */
	protected static function updatePage(
		string $method,
		Page $current,
		Page|bool|null $next = null,
		Page|Site|null $parent = null
	): void {
		$next     = $next instanceof Page ? $next : $current;
		$parent ??= $next->parentModel();

		if ($next->isDraft() === true) {
			$parent->drafts()->$method($next);
		} else {
			$parent->children()->$method($next);
		}

		// update the childrenAndDrafts() cache
		$parent->childrenAndDrafts()->$method($next);
	}

	/**
	 * Updates the state of the given site.
	 */
	protected static function updateSite(
		Site $current,
		Site|bool|null $next = null
	): void {
		$next = $next instanceof Site ? $next : $current;
		App::instance()->setSite($next);
	}

	/**
	 * Updates the state of the given user.
	 *
	 * @param 'append'|'remove'|'update' $method
	 */
	protected static function updateUser(
		string $method,
		User $current,
		User|bool|null $next = null
	): void {
		$next = $next instanceof User ? $next : $current;

		// update the users collection
		App::instance()->users()->$method($next);
	}
}
