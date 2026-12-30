<?php

namespace Kirby\Cms;

use Closure;
use Exception;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\Collection as BaseCollection;
use Kirby\Toolkit\Str;
use Kirby\Uuid\Uuid;
use Throwable;

/**
 * The Collection class serves as foundation
 * for the Pages, Files, Users and Structure
 * classes. It handles object validation and sets
 * the parent collection property for each object.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 *
 * @template TValue
 * @extends BaseCollection<TValue>
 */
class Collection extends BaseCollection
{
	use HasMethods;

	/**
	 * @var Pagination|null
	 */
	protected $pagination;

	/**
	 * Creates a new Collection with the given objects
	 *
	 * @param iterable<TValue> $objects
	 * @param $parent Stores the parent object,
	 *               which is needed in some collections
	 *               to get the finder methods right
	 */
	public function __construct(
		iterable $objects = [],
		protected object|null $parent = null
	) {
		foreach ($objects as $object) {
			$this->add($object);
		}
	}

	public function __call(string $key, array $arguments)
	{
		// collection methods
		if ($this->hasMethod($key) === true) {
			return $this->callMethod($key, $arguments);
		}
	}

	/**
	 * Internal setter for each object in the Collection;
	 * override from the Toolkit Collection is needed to
	 * make the CMS collections case-sensitive;
	 * child classes can override it again to add validation
	 * and custom behavior depending on the object type
	 *
	 * @param TValue $object
	 */
	public function __set(string $id, $object): void
	{
		$this->data[$id] = $object;
	}

	/**
	 * Internal remover for each object in the Collection;
	 * override from the Toolkit Collection is needed to
	 * make the CMS collections case-sensitive
	 */
	public function __unset(string $id)
	{
		unset($this->data[$id]);
	}

	/**
	 * Adds a single object or
	 * an entire second collection to the
	 * current collection
	 *
	 * @param Collection<TValue>|TValue $object
	 * @return $this
	 */
	public function add($object): static
	{
		if ($object instanceof self) {
			$this->data = array_replace($this->data, $object->data);
		} elseif (
			is_object($object) === true &&
			method_exists($object, 'id') === true
		) {
			$this->__set($object->id(), $object);
		} else {
			$this->append($object);
		}

		return $this;
	}

	/**
	 * Appends an element to the data array
	 *
	 * ```php
	 * $collection->append($object);
	 * $collection->append('key', $object);
	 * ```
	 *
	 * @param string|TValue ...$args
	 * @return $this
	 */
	public function append(...$args): static
	{
		// try to determine the key from the provided item
		if (
			count($args) === 1 &&
			is_object($args[0]) === true &&
			is_callable([$args[0], 'id']) === true
		) {
			try {
				$id = $args[0]->id();
			} catch (Throwable) {
				// is_callable might be true when the object implements
				// the magic __call method, but __call can still throw
				// an exception
				return parent::append($args[0]);
			}

			return parent::append($id, $args[0]);
		}

		return parent::append(...$args);
	}

	/**
	 * Find a single element by an attribute and its value
	 *
	 * @return TValue|null
	 */
	public function findBy(string $attribute, mixed $value)
	{
		// $value: cast UUID object to string to allow uses
		// like `$pages->findBy('related', $page->uuid())`
		if ($value instanceof Uuid) {
			$value = $value->toString();
		}

		return parent::findBy($attribute, $value);
	}

	/**
	 * Groups the items by a given field or callback. Returns a collection
	 * with an item for each group and a collection for each group.
	 *
	 * @param string|Closure $field
	 * @param $caseInsensitive Ignore upper/lowercase for group names
	 * @return Collection<static>
	 * @throws InvalidArgumentException If an item has no value for the `$field` name
	 * @throws Exception For an invalid `$field` or closure result
	 */
	public function group(
		$field,
		bool $caseInsensitive = true
	): self {
		$groups = new self(parent: $this->parent());

		if (is_string($field) === true) {
			foreach ($this as $key => $item) {
				$value = $this->getAttribute($item, $field);

				// make sure that there's always a proper value to group by
				if ($value === null || $value === false || $value === []) {
					throw new InvalidArgumentException(
						message: 'Invalid grouping value for key: ' . $key
					);
				}

				$value = (string)$value;

				// ignore upper/lowercase for group names
				if ($caseInsensitive === true) {
					$value = Str::lower($value);
				}

				if (isset($groups->data[$value]) === false) {
					// create a new entry for the group if it does not exist yet
					$groups->data[$value] = new static([$key => $item]);
				} else {
					// add the item to an existing group
					$groups->data[$value]->set($key, $item);
				}
			}

			return $groups;
		}

		// use the parent method but unwrap the Toolkit collection
		// and rewrap it as a Cms\Collection instance
		$groups->data = parent::group($field, $caseInsensitive)->data;
		return $groups;
	}

	/**
	 * Checks if the given object or id
	 * is in the collection
	 *
	 * @param string|TValue $key
	 */
	public function has($key): bool
	{
		if (is_object($key) === true) {
			$key = $this->keyOf($key);

			if ($key === false) {
				return false;
			}
		}

		return parent::has($key);
	}

	/**
	 * Correct position detection for objects.
	 * The method will automatically detect objects
	 * or ids and then search accordingly.
	 *
	 * @param string|TValue $needle
	 */
	public function indexOf($needle): int|false
	{
		if (is_string($needle) === true) {
			return array_search($needle, $this->keys());
		}

		$key = $this->keyOf($needle);

		if ($key === false) {
			return false;
		}

		return array_search($key, $this->keys());
	}

	/**
	 * Tries to find the key for the given element
	 *
	 * @param TValue $needle
	 */
	public function keyOf(mixed $needle): int|string|false
	{
		if (is_object($needle) === false) {
			return parent::keyOf($needle);
		}

		try {
			$id = $needle->id();
		} catch (Throwable) {
			$id = null;
		}

		if ($id !== null && parent::has((string)$id) === true) {
			return (string)$id;
		}

		// strict, as different items can have equal values
		return array_search($needle, $this->data, true);
	}

	/**
	 * Returns a Collection without the given element(s)
	 *
	 * @param ...$keys Any number of keys, objects or collections,
	 *                as individual arguments or in arrays
	 */
	public function not(string|array|object ...$keys): static
	{
		$collection = $this->clone();

		foreach ($keys as $key) {
			if (is_array($key) === true) {
				$collection = $collection->not(...$key);
				continue;
			}

			if ($key instanceof BaseCollection) {
				$collection = $collection->not(...$key->keys());
				continue;
			}

			// `unset($collection->{$key})` would remove a property
			// instead of the element for keys like `data`
			$collection->remove($key);
		}

		return $collection;
	}

	/**
	 * Add pagination and return a sliced set of data.
	 *
	 * @return $this|static
	 */
	public function paginate(mixed ...$arguments): static
	{
		$this->pagination = Pagination::for($this, ...$arguments);

		// slice and clone the collection according to the pagination
		return $this->slice(
			$this->pagination->offset(),
			$this->pagination->limit()
		);
	}

	/**
	 * Get the previously added pagination object
	 */
	public function pagination(): Pagination|null
	{
		return $this->pagination;
	}

	/**
	 * Returns the parent model
	 */
	public function parent(): object|null
	{
		return $this->parent;
	}

	/**
	 * Prepends an element to the data array
	 *
	 * ```php
	 * $collection->prepend($object);
	 * $collection->prepend('key', $object);
	 * ```
	 *
	 * @param string|TValue ...$args
	 * @return $this
	 */
	public function prepend(...$args): static
	{
		if (count($args) === 1) {
			// try to determine the key from the provided item
			if (
				is_object($args[0]) === true &&
				is_callable([$args[0], 'id']) === true
			) {
				try {
					$id = $args[0]->id();
				} catch (Throwable) {
					// see `::append()`
					return parent::prepend($args[0]);
				}

				return parent::prepend($id, $args[0]);
			}

			return parent::prepend($args[0]);
		}

		return parent::prepend(...$args);
	}

	/**
	 * Runs a combination of filter, sort, not,
	 * offset, limit, search and paginate on the collection.
	 * Any part of the query is optional; an offset, limit,
	 * search query or pagination of the wrong type is ignored.
	 */
	public function query(array $arguments = []): static
	{
		$paginate = $this->queryPaginate($arguments['paginate'] ?? null);
		$search   = $arguments['search'] ?? null;

		unset($arguments['paginate']);

		$result = parent::query($arguments);

		if (empty($search) === false) {
			$result = match (true) {
				is_array($search) => $result->search(
					is_string($search['query'] ?? null) === true ? $search['query'] : null,
					$search['options'] ?? []
				),
				default => $result->search($search)
			};
		}

		if (empty($paginate) === false) {
			$result = $result->paginate($paginate);
		}

		return $result;
	}

	/**
	 * Removes an object
	 *
	 * @param string|TValue $key Key or object to remove
	 * @return $this
	 */
	public function remove(string|object $key): static
	{
		if (is_object($key) === true) {
			$key = $this->keyOf($key);

			if ($key === false) {
				return $this;
			}
		}

		return parent::remove((string)$key);
	}

	/**
	 * Searches the collection
	 */
	public function search(
		string|null $query = null,
		string|array $params = []
	): static {
		return Search::collection($this, $query, $params);
	}

	/**
	 * Converts all objects in the collection
	 * to an array. This can also take a callback
	 * function to further modify the array result.
	 */
	public function toArray(Closure|null $map = null): array
	{
		return parent::toArray(
			$map ?? fn ($object) => $object->toArray()
		);
	}

	/**
	 * Updates an object in the collection
	 *
	 * @param string|TValue $key Key or object to update
	 * @param TValue|null $object New object for the key
	 * @return $this
	 */
	public function update(string|object $key, $object = null): static
	{
		if (is_object($key) === true) {
			$object = $key;
			$key    = $this->keyOf($object);

			if ($key === false) {
				return $this->append($object);
			}

			$key = (string)$key;
		}

		return $this->set($key, $object);
	}
}
