<?php

namespace Kirby\Api;

use Closure;
use Exception;
use Kirby\Exception\NotFoundException;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Collection as BaseCollection;
use Kirby\Toolkit\Str;

/**
 * The Collection class is a wrapper
 * around our Kirby Collections and handles
 * stuff like pagination and proper JSON output
 * for collections in REST calls.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class Collection
{
	protected BaseCollection|array $data;
	protected string|null $model;
	protected array|null $select = null;
	protected string|null $view;

	/**
	 * Collection constructor
	 *
	 * @throws Exception
	 */
	public function __construct(
		protected Api $api,
		BaseCollection|array|null $data,
		array $schema
	) {
		$this->model = $schema['model'] ?? null;
		$this->view  = $schema['view'] ?? null;

		if ($data === null) {
			if (($schema['default'] ?? null) instanceof Closure === false) {
				throw new Exception(message: 'Missing collection data');
			}

			$data = $schema['default']->call($this->api);
		}

		if (
			isset($schema['type']) === true &&
			$data instanceof $schema['type'] === false
		) {
			throw new Exception(message: 'Invalid collection type');
		}

		$this->data = $data ?? throw new Exception(message: 'Missing collection data');
	}

	/**
	 * @param $keys Comma-separated string or array of keys,
	 *             `null` for all keys, `false` to keep the selection
	 * @return $this
	 * @throws Exception
	 */
	public function select(mixed $keys = null): static
	{
		if ($keys === false) {
			return $this;
		}

		if (is_string($keys)) {
			$keys = Str::split($keys);
		}

		if ($keys !== null && is_array($keys) === false) {
			throw new Exception(message: 'Invalid select keys');
		}

		$this->select = $keys;
		return $this;
	}

	/**
	 * @return list<array<string, mixed>>
	 * @throws NotFoundException
	 * @throws Exception
	 */
	public function toArray(): array
	{
		$result = [];

		foreach ($this->data as $item) {
			$model = $this->api->model($this->model, $item);

			if ($this->view !== null) {
				$model = $model->view($this->view);
			}

			if ($this->select !== null) {
				$model = $model->select($this->select);
			}

			$result[] = $model->toArray();
		}

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 * @throws NotFoundException
	 * @throws Exception
	 */
	public function toResponse(): array
	{
		$query     = $this->api->request()->query();
		$arguments = $query->array('query');

		if (is_array($this->data) === true) {
			$this->data = new BaseCollection($this->data, caseSensitive: true);
		}

		if ($arguments !== null) {
			$this->data = $this->data->query(
				A::get($arguments, ['limit', 'offset', 'paginate', 'search'])
			);
		}

		if ($this->data->pagination() === null) {
			$limit = $query->int('limit', 100);
			$page  = $query->int('page', 1);

			// values below 1 fall back to the defaults as well
			$this->data = $this->data->paginate([
				'page'  => $page > 0 ? $page : 1,
				'limit' => $limit > 0 ? $limit : 100
			]);
		}

		$pagination = $this->data->pagination();

		// a comma-separated string or an array of keys
		$select = $query->array('select') ?? Str::split($query->string('select', ''));

		if ($select !== []) {
			$this->select($select);
		}

		$view = $query->string('view', '');

		if ($view !== '') {
			$this->view($view);
		}

		return [
			'code'       => 200,
			'data'       => $this->toArray(),
			'pagination' => [
				'page'   => $pagination->page(),
				'total'  => $pagination->total(),
				'offset' => $pagination->offset(),
				'limit'  => $pagination->limit(),
			],
			'status' => 'ok',
			'type'   => 'collection'
		];
	}

	/**
	 * @return $this
	 */
	public function view(string $view): static
	{
		$this->view = $view;
		return $this;
	}
}
