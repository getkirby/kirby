<?php

namespace Kirby\Panel\Controller\Request;

use Kirby\Cms\Page;
use Kirby\Panel\Controller\RequestController;

/**
 * Returns the UUIDs/ids for all parents of the page
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class PageTreeParentsRequestController extends RequestController
{
	protected Page|null $page;
	protected bool $root;

	public function __construct()
	{
		parent::__construct();

		$query      = $this->request->query();
		$this->page = $this->kirby->page($query->string('page'));
		$this->root = $query->bool('root', false);
	}

	public function load(): array
	{
		$parents = [];

		if ($this->page !== null) {
			$parents = $this->page->parents()->flip()->filter('isListable', true);
			$parents = $parents->values(
				fn ($parent) => $parent->uuid()?->toString() ?? $parent->id()
			);
		}

		if ($this->root === true) {
			array_unshift($parents, $this->kirby->site()->uuid()?->toString() ?? '/');
		}

		return [
			'data' => $parents
		];
	}
}
