<?php

use Kirby\Form\Fields;

/**
 * Site Routes
 */
return [
	// @codeCoverageIgnoreStart
	[
		'pattern' => 'site',
		'action'  => function () {
			return $this->site();
		}
	],
	[
		'pattern' => 'site',
		'method'  => 'PATCH',
		'action'  => function () {
			$site  = $this->site();
			$input = Fields::for($site, $this->language())->updatableValues(
				$this->request()->body()->toArray()
			);

			return $site->update($input, $this->language(), true);
		}
	],
	[
		'pattern' => 'site/children',
		'method'  => 'GET',
		'action'  => function () {
			return $this->pages(null, $this->request()->query()->string('status'));
		}
	],
	[
		'pattern' => 'site/children',
		'method'  => 'POST',
		'action'  => function () {
			return $this->site()->createChild($this->request()->body()->toArray());
		}
	],
	[
		'pattern' => 'site/children/search',
		'method'  => 'GET|POST',
		'action'  => function () {
			return $this->searchPages();
		}
	],
	[
		'pattern' => 'site/blueprint',
		'method'  => 'GET',
		'action'  => function () {
			return $this->site()->blueprint();
		}
	],
	[
		'pattern' => 'site/blueprints',
		'method'  => 'GET',
		'action'  => function () {
			return $this->site()->blueprints($this->request()->query()->string('field'));
		}
	],
	[
		'pattern' => 'site/find',
		'method'  => 'POST',
		'action'  => function () {
			// a list of page ids
			$ids = array_filter(
				$this->request()->body()->toArray(),
				fn ($id) => is_string($id) === true || is_int($id) === true
			);

			return $this->site()->find($ids)->filter('isAccessible', true);
		}
	],
	[
		'pattern' => 'site/title',
		'method'  => 'PATCH',
		'action'  => function () {
			return $this->site()->changeTitle($this->request()->body()->string('title', ''));
		}
	],
	[
		'pattern' => 'site/search',
		'method'  => 'GET|POST',
		'action'  => function () {
			$pages = $this
				->site()
				->index(true)
				->filter('isListable', true);

			if ($this->request()->method() === 'GET') {
				return $pages->search($this->request()->query()->string('q'));
			}

			return $pages->query($this->request()->body()->get(['limit', 'offset', 'paginate', 'search']));
		}
	],
	[
		'pattern' => 'site/fields/(:any)/(:all?)',
		'method'  => 'ALL',
		'action'  => function (string $fieldName, string|null $path = null) {
			return $this->fieldApi($this->site(), $fieldName, $path);
		}
	],
	// @codeCoverageIgnoreEnd
];
