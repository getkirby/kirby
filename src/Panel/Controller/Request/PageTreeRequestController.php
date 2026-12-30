<?php

namespace Kirby\Panel\Controller\Request;

use Kirby\Cms\Find;
use Kirby\Cms\Page;
use Kirby\Cms\Pages;
use Kirby\Cms\Site;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Panel\Controller\RequestController;
use Kirby\Toolkit\Pagination;

/**
 * Returns children for the parent as entries
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class PageTreeRequestController extends RequestController
{
	protected Page|null $current;
	protected int $limit;
	protected Page|null $move;
	protected int $page;
	protected Site|Page|null $parent;

	public function __construct()
	{
		parent::__construct();

		$query   = $this->request->query();
		$current = $query->string('current', '');
		$parent  = $query->string('parent', '');
		$move    = $query->string('move', '');

		$this->current = $current !== '' ? $this->kirby->page($current) : null;
		$this->limit   = max(1, $query->int('limit', 50));
		$this->page    = max(1, $query->int('page', 1));

		$parent = $parent !== '' ? Find::parent($parent) : null;
		$move   = $move !== '' ? Find::parent($move) : null;

		$this->parent = match (true) {
			$parent === null,
			$parent instanceof Site,
			$parent instanceof Page => $parent,
			default                 => throw new InvalidArgumentException(
				message: 'The parent must be the site or a page'
			)
		};

		$this->move = match (true) {
			$move === null,
			$move instanceof Page => $move,
			default               => throw new InvalidArgumentException(
				message: 'Only pages can be moved'
			)
		};
	}

	/**
	 * Returns the properties to display the site or page
	 * as an entry in the page tree component
	 */
	public function entry(Site|Page $entry): array
	{
		$panel = $entry->panel();
		$id    = $entry->id() ?? '/';
		$uuid  = $entry->uuid()?->toString();
		$url   = $entry->url();
		$value = $uuid ?? $id;

		return [
			'children'    => $panel->url(true),
			'disabled'    => $this->move?->isMovableTo($entry) === false,
			'hasChildren' =>
				$entry->children()->findBy('isListable', true) !== null ||
				$entry->drafts()->findBy('isListable', true) !== null,
			'icon'        => match (true) {
				$entry instanceof Site => 'home',
				default                => $panel->image('icon')['icon'] ?? null
			},
			'id'          => $id,
			'open'        => false,
			'label'       => match (true) {
				$entry instanceof Site => $this->i18n('view.site'),
				default                => $entry->title()->value()
			},
			'url'         => $url,
			'uuid'        => $uuid,
			'value'       => $value
		];
	}

	/**
	 * Returns the position of the current page,
	 * or of its parent on the way to it, among the children
	 * @since 7.0.0
	 */
	protected function index(Pages $children): int|null
	{
		$page = $this->current;

		while ($page !== null) {
			$index = $children->indexOf($page);

			if ($index !== false) {
				return $index;
			}

			$page = $page->parent();
		}

		return null;
	}

	/**
	 * Returns the requested page of children and, if later,
	 * all pages up to the one leading to the current page
	 */
	public function load(): array
	{
		if ($this->parent === null) {
			return [
				'items' => [
					$this->entry(Find::site())
				]
			];
		}

		$children   = $this->parent->childrenAndDrafts()->filterBy('isListable', true);
		$offset     = ($this->page - 1) * $this->limit;
		$index      = max($offset, $this->index($children) ?? 0);
		$pagination = new Pagination([
			'limit' => $this->limit,
			'page'  => intdiv($index, $this->limit) + 1,
			'total' => $children->count()
		]);

		$children = $children->slice($offset, $pagination->end() - $offset);

		return [
			'items'      => $children->values(fn ($child) => $this->entry($child)),
			'pagination' => $pagination->toArray()
		];
	}
}
