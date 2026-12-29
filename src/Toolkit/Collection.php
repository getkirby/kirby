<?php

namespace Kirby\Toolkit;

use Closure;
use Exception;
use InvalidArgumentException;
use Kirby\Cms\App;
use ReflectionFunction;
use ReflectionMethod;
use Stringable;

/**
 * The collection class provides a nicer
 * interface around arrays of arrays or objects,
 * with advanced filters, sorting, navigation and more.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 *
 * @template TValue
 * @extends Iterator<string, TValue>
 */
class Collection extends Iterator implements Stringable
{
	/**
	 * All registered collection filters
	 */
	public static array $filters = [];

	/**
	 * Whether the collection keys should be
	 * treated as case-sensitive
	 *
	 * @todo 7.0 Check if case-sensitive can become the
	 * default mode, see https://github.com/getkirby/kirby/pull/5635
	 */
	protected bool $caseSensitive = false;

	/**
	 * @var Pagination|null
	 */
	protected $pagination;

	/**
	 * Constructor
	 *
	 * @param array<string, TValue> $data
	 * @param $caseSensitive Whether the collection keys should be
	 *                      treated as case-sensitive
	 */
	public function __construct(
		array $data = [],
		bool $caseSensitive = false
	) {
		$this->caseSensitive = $caseSensitive;
		$this->set($data);
	}

	/**
	 * Magic getter function
	 *
	 * @return TValue|null
	 */
	public function __call(string $key, $arguments)
	{
		return $this->__get($key);
	}

	/**
	 * Improve var_dump() output
	 * @codeCoverageIgnore
	 */
	public function __debugInfo(): array
	{
		return $this->keys();
	}

	/**
	 * Low-level getter for elements
	 *
	 * @return TValue|null
	 */
	public function __get(string $key)
	{
		if ($this->caseSensitive === true) {
			return $this->data[$key] ?? null;
		}

		return $this->data[$key] ?? $this->data[strtolower($key)] ?? null;
	}

	/**
	 * Low-level setter for elements
	 *
	 * @param TValue $value
	 */
	public function __set(string $key, $value): void
	{
		if ($this->caseSensitive !== true) {
			$key = strtolower($key);
		}

		$this->data[$key] = $value;
	}

	/**
	 * Makes it possible to echo the entire object
	 */
	public function __toString(): string
	{
		return $this->toString();
	}

	/**
	 * Low-level element remover
	 */
	public function __unset(string $key)
	{
		if ($this->caseSensitive !== true) {
			$key = strtolower($key);
		}

		unset($this->data[$key]);
	}

	/**
	 * Appends an element
	 *
	 * ```php
	 * $collection->append('key', $value);
	 * $collection->append($value);
	 * ```
	 *
	 * @param string|TValue ...$args
	 * @return $this
	 */
	public function append(...$args): static
	{
		if (count($args) === 1) {
			$this->data[] = $args[0];
		} elseif (count($args) > 1) {
			$this->set($args[0], $args[1]);
		}

		return $this;
	}

	/**
	 * Splits the collection into chunks of the same size.
	 * Returns a new collection with an element for each chunk
	 * and a sub collection in each chunk. The last chunk may be smaller.
	 *
	 * @param $size Number of elements per chunk
	 */
	public function chunk(int $size): static
	{
		// create a multidimensional array that is chunked with the given
		// chunk size keep keys of the elements
		$chunks = array_chunk($this->data, $size, true);

		// convert each chunk to a sub collection
		$collection = [];

		foreach ($chunks as $items) {
			// we clone $this instead of creating a new object because
			// different objects may have different constructors
			$clone = clone $this;
			$clone->data = $items;

			$collection[] = $clone;
		}

		// convert the array of chunks to a collection
		$result = clone $this;
		$result->data = $collection;

		return $result;
	}

	/**
	 * Returns a cloned instance of the collection
	 */
	public function clone(): static
	{
		return clone $this;
	}

	/**
	 * Getter and setter for the data
	 *
	 * @return array|$this
	 */
	public function data(array|null $data = null): array|static
	{
		if ($data === null) {
			return $this->data;
		}

		// overwrite the data array
		$this->data = $data;

		return $this;
	}

	/**
	 * Clone and remove all elements from the collection
	 */
	public function empty(): static
	{
		$collection = clone $this;
		$collection->data = [];

		return $collection;
	}

	/**
	 * Adds all elements to a cloned collection
	 */
	public function extend($items): static
	{
		$collection = clone $this;
		return $collection->set($items);
	}

	/**
	 * Filters elements by one of the
	 * predefined filter methods, by a
	 * custom filter function or an array of filters
	 */
	public function filter(string|array|Closure $field, ...$args): static
	{
		$operator = '==';
		$test     = $args[0] ?? null;
		$split    = $args[1] ?? false;

		// filter by custom filter function
		if (
			is_string($field) === false &&
			is_callable($field) === true
		) {
			$collection       = clone $this;
			$collection->data = array_filter($this->data, $field);

			return $collection;
		}

		// array of filters
		if (is_array($field) === true) {
			$collection = $this;

			foreach ($field as $filter) {
				$collection = $collection->filter(...$filter);
			}

			return $collection;
		}

		if (
			is_string($test) === true &&
			isset(static::$filters[$test]) === true
		) {
			$operator = $test;
			$test     = $args[1] ?? null;
			$split    = $args[2] ?? false;
		}

		if (
			is_object($test) === true &&
			method_exists($test, '__toString') === true
		) {
			$test = (string)$test;
		}

		// get the filter from the filters array
		$filter = static::$filters[$operator];

		if (is_array($filter) === true) {
			$collection = clone $this;
			$validator  = $filter['validator'];
			$strict     = $filter['strict'] ?? true;
			$method     = $strict ? 'filterMatchesAll' : 'filterMatchesAny';

			foreach ($collection->data as $key => $item) {
				$value = $collection->getAttribute($item, $field, $split);

				if ($split !== false) {
					if ($this->$method($validator, $value, $test) === false) {
						unset($collection->data[$key]);
					}
				} elseif ($validator($value, $test) === false) {
					unset($collection->data[$key]);
				}
			}

			return $collection;
		}

		return $filter(clone $this, $field, $test, $split);
	}

	/**
	 * @see self::filter()
	 */
	public function filterBy(...$args): static
	{
		return $this->filter(...$args);
	}

	protected function filterMatchesAll(
		callable $validator,
		array $values,
		$test
	): bool {
		foreach ($values as $value) {
			if ($validator($value, $test) === false) {
				return false;
			}
		}

		return true;
	}

	protected function filterMatchesAny(
		callable $validator,
		array $values,
		$test
	): bool {
		foreach ($values as $value) {
			if ($validator($value, $test) !== false) {
				return true;
			}
		}

		return false;
	}

	protected function filterMatchesNone(
		callable $validator,
		array $values,
		$test
	): bool {
		$matches = 0;

		foreach ($values as $value) {
			if ($validator($value, $test) !== false) {
				$matches++;
			}
		}

		return $matches === 0;
	}

	/**
	 * Find one or multiple elements by id
	 *
	 * @param string|list<string> ...$keys One or more keys, or a single array of keys
	 * @return TValue|static|null
	 * @psalm-return (func_num_args() is 1 ? ($keys is string ? TValue|null : static) : static)
	 */
	public function find(...$keys)
	{
		if (count($keys) === 1) {
			if (is_array($keys[0]) === false) {
				return $this->findByKey($keys[0]);
			}

			$keys = $keys[0];
		}

		$result = [];

		foreach ($keys as $key) {
			if ($item = $this->findByKey($key)) {
				if (is_object($item) && method_exists($item, 'id') === true) {
					$key = $item->id();
				}

				$result[$key] = $item;
			}
		}

		$collection = clone $this;
		/** @var array<string, TValue> $result */
		$collection->data = $result;
		return $collection;
	}

	/**
	 * Find a single element by an attribute and its value
	 *
	 * @return TValue|null
	 */
	public function findBy(string $attribute, $value)
	{
		foreach ($this as $item) {
			if ($this->getAttribute($item, $attribute) == $value) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Find a single element by key (id)
	 *
	 * @return TValue|null
	 */
	public function findByKey(string $key)
	{
		return $this->get($key);
	}

	/**
	 * Returns the first element
	 *
	 * @return TValue|null
	 */
	public function first()
	{
		$array = $this->data;
		return array_shift($array);
	}

	/**
	 * Returns the elements in reverse order
	 */
	public function flip(): static
	{
		$collection = clone $this;
		$collection->data = array_reverse($this->data, true);
		return $collection;
	}

	/**
	 * Getter
	 *
	 * @template TDefault
	 * @param TDefault $default
	 * @return TValue|TDefault|null
	 */
	public function get(string $key, mixed $default = null)
	{
		return $this->__get($key) ?? $default;
	}

	/**
	 * Extracts an attribute value from the given element
	 * in the collection. This is useful if elements in the collection
	 * might be objects, arrays or anything else and you need to
	 * get the value independently from that. We use it for `filter`.
	 */
	public function getAttribute(
		array|object $item,
		string $attribute,
		bool|string $split = false,
		$related = null
	) {
		$value = $this->{'getAttributeFrom' . gettype($item)}(
			$item,
			$attribute
		);

		if ($split !== false) {
			return Str::split($value, $split === true ? ',' : $split);
		}

		if ($related !== null) {
			return Str::toType((string)$value, $related);
		}

		return $value;
	}

	protected function getAttributeFromArray(
		array $array,
		string $attribute
	): mixed {
		return $array[$attribute] ?? null;
	}

	/**
	 * Blocks access to methods that are marked with the
	 * #[BlockCollectionAccess] attribute to prevent sensitive data
	 * exposure (e.g. password hashes) or unintended write actions
	 * through collection operations driven by user input.
	 *
	 * This applies to both explicit PHP methods and closures registered
	 * via HasMethods::$methods. Attributes resolved via __call() that
	 * have no matching PHP method or registered closure (i.e. content
	 * fields) are always allowed through.
	 */
	protected function getAttributeFromObject(
		object $object,
		string $attribute
	): mixed {
		static $cache = [];
		$key = $object::class . '::' . strtolower($attribute);

		if (isset($cache[$key]) === false) {
			if (method_exists($object, $attribute) === true) {
				// explicit PHP method: check for #[BlockCollectionAccess] via reflection
				$cache[$key] = (new ReflectionMethod($object, $attribute))
					->getAttributes(BlockCollectionAccess::class) === [];
			} elseif (method_exists($object, 'hasMethod') === true && $object->hasMethod($attribute) === true) {
				// closure registered via HasMethods::$methods: check the closure's attributes
				$closure = $object->getMethod($attribute);
				$cache[$key] = $closure === null ||
					(new ReflectionFunction($closure))
						->getAttributes(BlockCollectionAccess::class) === [];
			} else {
				// no PHP method and no registered closure (e.g. a CMS content field
				// resolved via __call()): always allow through
				$cache[$key] = true;
			}
		}

		if ($cache[$key] === false) {
			// throw in debug mode so developers get a clear signal instead of a silent null
			if (
				class_exists('Kirby\Cms\App', false) === true &&
				App::instance(lazy: true)?->option('debug') === true
			) {
				throw new InvalidArgumentException(
					'The "' . $attribute . '" method is not accessible in collection operations.'
				);
			}

			return null;
		}

		return $object->{$attribute}();
	}

	/**
	 * Groups the elements by a given field or callback function.
	 * Returns a new collection with an element for each group
	 * and a subcollection in each group
	 *
	 * @param string|Closure $field
	 * @throws Exception if $field is not a string nor a callback function
	 */
	public function group(
		$field,
		bool $caseInsensitive = true
	): self {
		// group by field name
		if (is_string($field) === true) {
			return $this->group(function ($item) use ($field, $caseInsensitive) {
				$value = $this->getAttribute($item, $field);

				// ignore upper/lowercase for group names
				if ($caseInsensitive) {
					return Str::lower($value);
				}

				return (string)$value;
			});
		}

		// group via callback function
		if (is_callable($field) === true) {
			$groups = [];

			foreach ($this as $key => $item) {
				// get the value to group by
				$value = $field($item);

				// make sure that there's always a proper value to group by
				if ($value === null || $value === false) {
					throw new Exception(
						message: 'Invalid grouping value for key: ' . $key
					);
				}

				// make sure we have a proper key for each group
				if (is_array($value) === true) {
					throw new Exception(
						message: 'You cannot group by arrays or objects'
					);
				}

				if (is_object($value) === true) {
					if (method_exists($value, '__toString') === false) {
						throw new Exception(
							message: 'You cannot group by arrays or objects'
						);
					}

					$value = (string)$value;
				}

				if (isset($groups[$value]) === false) {
					// create a new entry for the group if it does not exist yet
					$groups[$value] = new static([$key => $item]);
				} else {
					// add the element to an existing group
					$groups[$value]->set($key, $item);
				}
			}

			return new self($groups, !$caseInsensitive);
		}

		throw new Exception(
			message: 'Can only group by string values or by providing a callback function'
		);
	}

	/**
	 * @see self::group()
	 */
	public function groupBy(...$args)
	{
		return $this->group(...$args);
	}

	/**
	 * Returns a Collection with the intersection of the given elements
	 * @since 3.3.0
	 */
	public function intersection(Collection $other): static
	{
		return $other->find($this->keys());
	}

	/**
	 * Checks if there is an intersection between
	 * the given collection and this collection
	 * @since 3.3.0
	 */
	public function intersects(Collection $other): bool
	{
		foreach ($this->keys() as $key) {
			if ($other->has($key) === true) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks if the number of elements is zero
	 */
	public function isEmpty(): bool
	{
		return $this->count() === 0;
	}

	/**
	 * Checks if the number of elements is even
	 */
	public function isEven(): bool
	{
		return $this->count() % 2 === 0;
	}

	/**
	 * Checks if the number of elements is more than zero
	 */
	public function isNotEmpty(): bool
	{
		return $this->count() > 0;
	}

	/**
	 * Checks if the number of elements is odd
	 */
	public function isOdd(): bool
	{
		return $this->count() % 2 !== 0;
	}

	/**
	 * Joins the collection elements into a string,
	 * optionally using a Closure to transform the elements
	 * @since 5.1.0
	 */
	public function join(
		string $separator = ', ',
		Closure|null $as = null
	): string {
		return implode($separator, $this->toArray($as));
	}

	/**
	 * Returns the last element
	 *
	 * @return TValue|null
	 */
	public function last()
	{
		$array = $this->data;
		return array_pop($array);
	}

	/**
	 * Returns a new object with a limited number of elements
	 *
	 * @param $limit The number of elements to return
	 */
	public function limit(int $limit): static
	{
		return $this->slice(0, $limit);
	}

	/**
	 * Maps a function to each element of a cloned collection
	 */
	public function map(callable $callback): static
	{
		$collection = clone $this;
		$collection->data = array_map($callback, $this->data);
		return $collection;
	}

	/**
	 * Returns a Collection without the given element(s)
	 *
	 * @param ...$keys any number of keys, passed as individual arguments
	 */
	public function not(string ...$keys): static
	{
		$collection = clone $this;

		foreach ($keys as $key) {
			// `unset($collection->{$key})` would remove a property
			// instead of the element for keys like `data`
			$collection->remove($key);
		}

		return $collection;
	}

	/**
	 * Returns the nth element from the collection
	 *
	 * @return TValue|null
	 */
	public function nth(int $n)
	{
		return array_values($this->data)[$n] ?? null;
	}

	/**
	 * Returns a new object starting from the given offset
	 *
	 * @param $offset The index to start from
	 * @return static|$this
	 */
	public function offset(int $offset): static
	{
		return $this->slice($offset);
	}

	/**
	 * Add pagination and return a sliced set of data
	 *
	 * @return $this|static
	 */
	public function paginate(...$arguments): static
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
	 * Extracts all values for a single field
	 * into a new array
	 */
	public function pluck(
		string $field,
		string|null $split = null,
		bool $unique = false
	): array {
		$result = [];

		foreach ($this as $item) {
			$row = $this->getAttribute($item, $field);

			if ($split !== null) {
				array_push($result, ...Str::split($row, $split));
			} else {
				$result[] = $row;
			}
		}

		if ($unique) {
			$result = array_unique($result);
		}

		return array_values($result);
	}

	/**
	 * Prepends an element to the data array
	 *
	 * ```php
	 * $collection->prepend('key', $value);
	 * $collection->prepend($value);
	 * ```
	 *
	 * @param string|TValue ...$args
	 * @return $this
	 */
	public function prepend(...$args): static
	{
		if (count($args) === 1) {
			array_unshift($this->data, $args[0]);
		} elseif (count($args) > 1) {
			$data = $this->data;
			$this->data = [];
			$this->set($args[0], $args[1]);
			$this->data += $data;
		}

		return $this;
	}

	/**
	 * Runs a combination of filter, sort, not,
	 * offset, limit and paginate on the collection.
	 * Any part of the query is optional; an offset,
	 * limit or pagination of the wrong type is ignored.
	 */
	public function query(array $arguments = []): static
	{
		$result = clone $this;

		if (isset($arguments['not']) === true) {
			$result = $result->not(...$arguments['not']);
		}

		if ($filters = $arguments['filterBy'] ?? $arguments['filter'] ?? null) {
			foreach ($filters as $filter) {
				if (
					isset($filter['field']) === true &&
					isset($filter['value']) === true
				) {
					$result = $result->filter(
						$filter['field'],
						$filter['operator'] ?? '==',
						$filter['value']
					);
				}
			}
		}

		$offset = filter_var($arguments['offset'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
		$limit  = filter_var($arguments['limit'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);

		if ($offset !== null) {
			$result = $result->offset($offset);
		}

		if ($limit !== null) {
			$result = $result->limit($limit);
		}

		if ($sort = $arguments['sortBy'] ?? $arguments['sort'] ?? null) {
			if (is_array($sort) === true) {
				$sort = explode(' ', implode(' ', $sort));
			} else {
				// if there are commas in the sort argument, removes it
				if (Str::contains($sort, ',') === true) {
					$sort = Str::replace($sort, ',', '');
				}

				$sort = explode(' ', $sort);
			}

			$result = $result->sort(...$sort);
		}

		$paginate = $this->queryPaginate($arguments['paginate'] ?? null);

		if ($paginate !== null) {
			$result = $result->paginate($paginate);
		}

		return $result;
	}

	/**
	 * Returns the `paginate` argument for `query()`
	 * without a limit or page below 1 or of the wrong type
	 * @since 6.1.0
	 */
	protected function queryPaginate(mixed $paginate): array|int|null
	{
		$options = [
			'options' => ['min_range' => 1],
			'flags'   => FILTER_NULL_ON_FAILURE
		];

		// a limit
		if (is_array($paginate) === false) {
			return filter_var($paginate, FILTER_VALIDATE_INT, $options);
		}

		// an array with limit, page and further options
		return array_filter([
			...$paginate,
			'limit' => filter_var($paginate['limit'] ?? null, FILTER_VALIDATE_INT, $options),
			'page'  => filter_var($paginate['page'] ?? null, FILTER_VALIDATE_INT, $options)
		], fn ($value): bool => $value !== null);
	}

	/**
	 * Returns a new collection consisting of random elements,
	 * from the original collection, shuffled or ordered
	 */
	public function random(int $count = 1, bool $shuffle = false): static
	{
		if ($shuffle) {
			return $this->shuffle()->slice(0, $count);
		}

		$collection = clone $this;
		$collection->data = A::random($collection->data, $count);
		return $collection;
	}

	/**
	 * Removes an element from the array by key
	 *
	 * @param $key the name of the key
	 * @return $this
	 */
	public function remove(string $key): static
	{
		$this->__unset($key);
		return $this;
	}

	/**
	 * Adds a new element to the collection
	 *
	 * @param TValue|null $value
	 * @return $this
	 */
	public function set(string|array $key, $value = null): static
	{
		if (is_array($key) === true) {
			foreach ($key as $k => $v) {
				$this->__set($k, $v);
			}
		} else {
			$this->__set($key, $value);
		}

		return $this;
	}

	/**
	 * Shuffle all elements
	 */
	public function shuffle(): static
	{
		$data = $this->data;
		$keys = $this->keys();
		shuffle($keys);

		$collection = clone $this;
		$collection->data = [];

		foreach ($keys as $key) {
			$collection->data[$key] = $data[$key];
		}

		return $collection;
	}

	/**
	 * Returns a slice of the object
	 *
	 * @param $offset The optional index to start the slice from
	 * @param $limit The optional number of elements to return
	 * @return $this|static
	 */
	public function slice(
		int $offset = 0,
		int|null $limit = null
	): static {
		if ($offset === 0 && $limit === null) {
			return $this;
		}

		$collection = clone $this;
		$collection->data = array_slice(
			$this->data,
			offset: $offset,
			length: $limit,
			preserve_keys: true
		);
		return $collection;
	}

	/**
	 * Sorts the elements by any number of fields
	 *
	 * ```php
	 * $collection->sort('fieldName');
	 * $collection->sort('fieldName', 'desc');
	 * $collection->sort('fieldName', 'asc', SORT_REGULAR);
	 * $collection->sort(fn ($a) => ...);
	 * ```
	 *
	 * @param string|callable|int ...$args Field names or value callbacks to sort by, each
	 *                                     optionally followed by asc/desc and a sort flag (SORT_REGULAR etc.)
	 * @return $this|static
	 */
	public function sort(...$args): static
	{
		// there is no need to sort empty collections
		if ($this->data === []) {
			return $this;
		}

		$array      = $this->data;
		$collection = $this->clone();

		// loop through all method arguments and find sets of fields to sort by
		$fields = [];

		foreach ($args as $arg) {
			// get the index of the latest field array inside $fields
			$field = array_key_last($fields);

			// normalize $arg
			$arg = is_string($arg) === true ? strtolower($arg) : $arg;

			// $arg defines sorting direction
			if (
				$arg === 'asc'  || $arg === SORT_ASC ||
				$arg === 'desc' || $arg === SORT_DESC
			) {
				$fields[$field]['direction'] = match ($arg) {
					'asc'   => SORT_ASC,
					'desc'  => SORT_DESC,
					default => $arg
				};

			// other string: the field name
			} elseif (is_string($arg) === true) {
				$fields[] = [
					'field'  => $arg,
					'values' => A::map($array, function ($value) use ($collection, $arg) {
						$value = $collection->getAttribute($value, $arg);

						// make sure that we return something sortable
						// but don't convert other scalars (especially numbers)
						// to strings!
						return is_scalar($value) === true ? $value : (string)$value;
					})
				];

			// callable: custom field values
			} elseif (is_callable($arg) === true) {
				$fields[] = [
					'field'  => null,
					'values' => A::map($array, function ($value) use ($arg) {
						$value = $arg($value);

						// make sure that we return something sortable
						// but don't convert other scalars (especially numbers)
						// to strings!
						return is_scalar($value) === true ? $value : (string)$value;
					})
				];

			// flags
			} else {
				$fields[$field]['flags'] = $arg;
			}
		}

		// build the multisort params in the right order
		$params = [];

		foreach ($fields as $field) {
			$params[] = $field['values']    ?? [];
			$params[] = $field['direction'] ?? SORT_ASC;
			$params[] = $field['flags']     ?? SORT_NATURAL | SORT_FLAG_CASE;
		}

		// check what kind of collection items we have;
		// only check for the first item for better performance
		// (we assume that all collection items are of the same type)
		$firstItem = $collection->first();

		if (is_object($firstItem) === false) {
			// collection items are scalar or array; no correction necessary
			$params[] = $array;
		} elseif (method_exists($firstItem, '__toString') === true) {
			// avoid the "Nesting level too deep - recursive dependency?" error
			// when PHP tries to sort by the objects directly (in case all other
			// fields are 100 % equal for some elements);
			// PHP can easily convert the objects to strings,
			// so it should compare them as strings instead of
			// as objects to avoid the recursion
			$params[] = $array;
			$params[] = SORT_STRING;
		}

		// objects that cannot be converted to strings are
		// never compared directly; instead, the original position
		// of each element is always the last sort criterion:
		// it is unique and keeps the order of otherwise equal elements
		$positions = range(0, count($array) - 1);
		$params[]  = &$positions;

		// array_multisort receives $params as separate params
		array_multisort(...$params);

		// rebuild the data from the sorted positions as
		// array_multisort would renumber numeric keys
		// (e.g. of pages with numeric slugs)
		$keys = array_keys($array);
		$data = [];

		foreach ($positions as $position) {
			$key        = $keys[$position];
			$data[$key] = $array[$key];
		}

		$collection->data = $data;

		return $collection;
	}

	/**
	 * Get sort arguments from a string
	 */
	public static function sortArgs(string $sort): array
	{
		// if there are commas in the sortBy argument, removes it
		if (Str::contains($sort, ',') === true) {
			$sort = Str::replace($sort, ',', '');
		}

		$args = Str::split($sort, ' ');

		// fill in PHP constants
		array_walk($args, function (string &$value): void {
			if (
				Str::startsWith($value, 'SORT_') === true &&
				defined($value) === true
			) {
				$value = constant($value);
			}
		});

		return $args;
	}

	/**
	 * @see self::sort()
	 *
	 * @param string|callable|int ...$args Field names or value callbacks to sort by, each
	 *                                     optionally followed by asc/desc and a sort flag (SORT_REGULAR etc.)
	 * @return $this|static
	 */
	public function sortBy(...$args): static
	{
		return $this->sort(...$args);
	}

	/**
	 * Converts the object into an array
	 */
	public function toArray(Closure|null $map = null): array
	{
		return match ($map) {
			null    => $this->data,
			default => array_map($map, $this->data)
		};
	}

	/**
	 * Converts the object into a JSON string
	 *
	 * @throws \JsonException for invalid JSON
	 */
	public function toJson(): string
	{
		return json_encode($this->toArray(), JSON_THROW_ON_ERROR);
	}

	/**
	 * Converts the object to a string
	 */
	public function toString(): string
	{
		return implode('<br />', $this->keys());
	}

	/**
	 * Returns a non-associative array
	 * with all values. If a mapping Closure is passed,
	 * all values are processed by the Closure.
	 */
	public function values(Closure|null $map = null): array
	{
		$data = match ($map) {
			null    => $this->data,
			default => array_map($map, $this->data)
		};

		return array_values($data);
	}

	/**
	 * The when method only executes the given Closure when the first parameter
	 * is true. If the first parameter is false, the Closure will not be executed.
	 * You may pass another Closure as the third parameter to the when method.
	 * This Closure will execute if the first parameter evaluates as false
	 *
	 * @since 3.3.0
	 * @param $condition a truthy or falsy value
	 */
	public function when(
		$condition,
		Closure $callback,
		Closure|null $fallback = null
	) {
		if ($condition) {
			return $callback->call($this, $condition);
		}

		return $fallback?->call($this, $condition) ?? $this;
	}

	/**
	 * @see self::not()
	 */
	public function without(string ...$keys): static
	{
		return $this->not(...$keys);
	}
}

/**
 * Equals Filter
 */
Collection::$filters['=='] = function (
	Collection $collection,
	string $field,
	$test,
	bool|string $split = false
): Collection {
	foreach ($collection->data as $key => $item) {
		$value = $collection->getAttribute($item, $field, $split, $test);

		if ($split !== false) {
			if (in_array($test, $value) === false) {
				unset($collection->data[$key]);
			}
		} elseif ($value !== $test) {
			unset($collection->data[$key]);
		}
	}

	return $collection;
};

/**
 * Not Equals Filter
 */
Collection::$filters['!='] = function (
	Collection $collection,
	string $field,
	$test,
	bool|string $split = false
): Collection {
	foreach ($collection->data as $key => $item) {
		$value = $collection->getAttribute($item, $field, $split, $test);

		if ($split !== false) {
			if (in_array($test, $value) === true) {
				unset($collection->data[$key]);
			}
		} elseif ((string)$value == $test) {
			unset($collection->data[$key]);
		}
	}

	return $collection;
};

/**
 * In Filter
 */
Collection::$filters['in'] = [
	'validator' => fn ($value, $test): bool => in_array($value, $test) === true,
	'strict'    => false
];

/**
 * Not In Filter
 */
Collection::$filters['not in'] = [
	'validator' => fn ($value, $test): bool => in_array($value, $test) === false
];

/**
 * Contains Filter
 */
Collection::$filters['*='] = [
	'validator' => fn ($value, $test): bool => $value !== null && str_contains($value, $test) === true,
	'strict'    => false
];

/**
 * Not Contains Filter
 */
Collection::$filters['!*='] = [
	'validator' => fn ($value, $test): bool => $value === null || str_contains($value, $test) === false
];

/**
 * More Filter
 */
Collection::$filters['>'] = [
	'validator' => fn ($value, $test): bool => $value > $test
];

/**
 * Min Filter
 */
Collection::$filters['>='] = [
	'validator' => fn ($value, $test): bool => $value >= $test
];

/**
 * Less Filter
 */
Collection::$filters['<'] = [
	'validator' => fn ($value, $test): bool => $value < $test
];

/**
 * Max Filter
 */
Collection::$filters['<='] = [
	'validator' => fn ($value, $test): bool => $value <= $test
];

/**
 * Ends With Filter
 */
Collection::$filters['$='] = [
	'validator' => 'V::endsWith',
	'strict'    => false,
];

/**
 * Not Ends With Filter
 */
Collection::$filters['!$='] = [
	'validator' => fn ($value, $test): bool => V::endsWith($value, $test) === false
];

/**
 * Starts With Filter
 */
Collection::$filters['^='] = [
	'validator' => 'V::startsWith',
	'strict'    => false
];

/**
 * Not Starts With Filter
 */
Collection::$filters['!^='] = [
	'validator' => fn ($value, $test): bool => V::startsWith($value, $test) === false
];

/**
 * Between Filter
 */
Collection::$filters['between'] = Collection::$filters['..'] = [
	'validator' => fn ($value, $test): bool => V::between($value, ...$test) === true,
	'strict'    => false
];

/**
 * Match Filter
 */
Collection::$filters['*'] = [
	'validator' => 'V::match',
	'strict'    => false
];

/**
 * Not Match Filter
 */
Collection::$filters['!*'] = [
	'validator' => fn ($value, $test): bool => V::match($value, $test) === false
];

/**
 * Max Length Filter
 */
Collection::$filters['maxlength'] = [
	'validator' => 'V::maxLength',
];

/**
 * Min Length Filter
 */
Collection::$filters['minlength'] = [
	'validator' => 'V::minLength'
];

/**
 * Max Words Filter
 */
Collection::$filters['maxwords'] = [
	'validator' => 'V::maxWords',
];

/**
 * Min Words Filter
 */
Collection::$filters['minwords'] = [
	'validator' => 'V::minWords',
];

/**
 * Date Equals Filter
 */
Collection::$filters['date =='] = [
	'validator' => fn ($value, $test): bool => V::date($value, '==', $test)
];

/**
 * Date Not Equals Filter
 */
Collection::$filters['date !='] = [
	'validator' => fn ($value, $test): bool => V::date($value, '!=', $test)
];

/**
 * Date More Filter
 */
Collection::$filters['date >'] = [
	'validator' => fn ($value, $test): bool => V::date($value, '>', $test)
];

/**
 * Date Min Filter
 */
Collection::$filters['date >='] = [
	'validator' => fn ($value, $test): bool => V::date($value, '>=', $test)
];

/**
 * Date Less Filter
 */
Collection::$filters['date <'] = [
	'validator' => fn ($value, $test): bool => V::date($value, '<', $test)
];

/**
 * Date Max Filter
 */
Collection::$filters['date <='] = [
	'validator' => fn ($value, $test): bool => V::date($value, '<=', $test)
];

/**
 * Date Between Filter
 */
Collection::$filters['date between'] = Collection::$filters['date ..'] = [
	'validator' => fn ($value, $test): bool =>
			V::date($value, '>=', $test[0]) &&
			V::date($value, '<=', $test[1])
];
