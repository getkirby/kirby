<?php

namespace Kirby\Panel\Controller\Dialog;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Panel\Ui\Dialog;
use Kirby\Panel\Ui\Dialog\FormDialog;
use Kirby\Panel\Ui\Dialog\RemoveDialog;

/**
 * Controls the Panel dialog for deleting a page
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class PageDeleteDialogController extends PageDialogController
{
	public function load(): Dialog
	{
		$text = $this->i18nHtml('page.delete.confirm', [
			'title' => $this->page->title()->value()
		]);

		if ($this->page->childrenAndDrafts()->count() === 0) {
			return new RemoveDialog(text: $text);
		}

		return new FormDialog(
			fields: [
				'info' => [
					'type'  => 'info',
					'theme' => 'negative',
					'text'  => $this->i18nHtml('page.delete.confirm.subpages')
				],
				'check' => [
					'label'   => $this->i18n('page.delete.confirm.title'),
					'type'    => 'text',
					'counter' => false
				]
			],
			size: 'medium',
			submitButton: [
				'text'  => $this->i18n('delete'),
				'theme' => 'negative'
			],
			text: $text
		);
	}

	public function submit(): array
	{
		$referrer = $this->kirby->panel()->referrer();
		$url      = $this->page->panel()->url(true);

		if (
			$this->page->childrenAndDrafts()->count() > 0 &&
			$this->request->body()->string('check') !== $this->page->title()->value()
		) {
			throw new InvalidArgumentException(key: 'page.delete.confirm');
		}

		// collect the identifiers before deletion,
		// so that fields can remove the page from their value
		$page = [
			'id'   => $this->page->id(),
			'uuid' => $this->page->uuid()?->toString()
		];

		$this->page->delete(true);

		// redirect to the parent model URL
		// if the dialog has been opened in the page view
		if ($referrer === $url) {
			$redirect = $this->page->parentModel()->panel()->url(true);
		}

		return [
			'event'    => 'page.delete',
			'page'     => $page,
			'redirect' => $redirect ?? null
		];
	}
}
