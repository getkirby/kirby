<?php

namespace Kirby\Panel\Controller;

use Kirby\Cms\App;

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
abstract class SearchController extends Controller
{
	public function __construct(
		public string $query = '',
		public int|null $limit = null,
		public int $page = 1
	) {
		parent::__construct();
	}

	public static function factory(): static
	{
		$kirby   = App::instance();
		$query   = $kirby->request()->query();
		$default = $kirby->option('panel.search.limit', 10);
		$limit   = $query->int('limit', $default);
		$page    = $query->int('page', 1);

		// values below 1 fall back to the defaults as well
		return new static(
			query: $query->string('query', ''),
			limit: $limit > 0 ? $limit : $default,
			page:  $page > 0 ? $page : 1
		);
	}
}
