<?php

namespace Kirby\Panel\Controller\Dialog;

use Kirby\Panel\Field;
use Kirby\Panel\Ui\Dialog;
use Kirby\Panel\Ui\Dialog\FormDialog;
use Kirby\Toolkit\Str;

/**
 * Controls the Panel dialog for changing the title of a page
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class PageChangeTitleDialogController extends PageDialogController
{
	public function load(): Dialog
	{
		$guards = $this->page->guards();
		$select = $this->request->query()->string('select', 'title');

		return new FormDialog(
			fields: [
				'title' => Field::title([
					'required'  => true,
					'preselect' => $select === 'title',
					'disabled'  => $guards->isAvailable('changeTitle') === false
				]),
				'slug' => Field::slug([
					'required'  => true,
					'preselect' => $select === 'slug',
					'path'      => $this->path(),
					'disabled'  => $guards->isAvailable('changeSlug') === false,
					'wizard'    => [
						'text'  => $this->i18n('page.changeSlug.fromTitle'),
						'field' => 'title'
					]
				])
			],
			submitButton: $this->i18n('change'),
			value: [
				'title' => $this->page->title()->value(),
				'slug'  => $this->page->slug(),
			]
		);
	}

	/**
	 * Returns the path prefix
	 */
	public function path(): string
	{
		$path = '/';

		if ($this->kirby->multilang() === true) {
			$site = $this->kirby->site()->url();
			$url  = $this->kirby->url();
			$path = Str::after($site, $url) . '/';
		}

		if ($parent = $this->page->parent()) {
			$path .= $parent->uri() . '/';
		}

		return $path;
	}

	public function submit(): array|true
	{
		$body    = $this->request->body();
		$title   = trim($body->string('title', ''));
		$slug    = trim($body->string('slug', ''));

		// basic input validation before we move on
		$validators = $this->page->guards()->validators();
		$validators->validateTitle($title);
		$validators->validateSlugLength($slug);

		// prepare the response
		$response = [
			'event' => []
		];

		// the page title changed
		if ($this->page->title()->value() !== $title) {
			$this->page = $this->page->changeTitle($title);
			$response['event'][] = 'page.changeTitle';
		}

		// the slug changed
		if ($this->page->slug() !== $slug) {
			$response['event'][] = 'page.changeSlug';

			$oldUrl     = $this->page->panel()->url(true);
			$this->page = $this->page->changeSlug($slug);
			$newUrl     = $this->page->panel()->url(true);

			// check for a necessary redirect after the slug has changed
			if (
				$this->kirby->panel()->referrer() === $oldUrl &&
				$oldUrl !== $newUrl
			) {
				$response['redirect'] = $newUrl;
			}
		}

		return $response;
	}
}
