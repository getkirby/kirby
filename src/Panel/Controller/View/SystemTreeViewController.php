<?php

namespace Kirby\Panel\Controller\View;

use Kirby\Panel\Ui\Component;
use Kirby\Panel\Ui\Element;
use Kirby\Panel\Ui\Html\Button;
use Kirby\Panel\Ui\Html\Header;
use Kirby\Panel\Ui\Html\Item;
use Kirby\Panel\Ui\Html\Items;
use Kirby\Panel\Ui\Html\Section;
use Kirby\Panel\Ui\Html\Stats;
use Kirby\Panel\Ui\Html\Table;
use Kirby\Panel\Ui\Html\TextPreview;
use Kirby\Panel\Ui\Html\UrlPreview;
use Kirby\Panel\Ui\Node;
use Kirby\Panel\Ui\View;

/**
 * Controls the system view composed as UI tree,
 * behind the `panel.experimental.ssrSystem` option
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class SystemTreeViewController extends SystemViewController
{
	/**
	 * Data for the "Copy" button, in the shape
	 * the Vue view has always copied
	 */
	public function copy(): array
	{
		return [
			'info'     => $this->system->info(),
			'security' => array_map(
				fn ($issue) => (string)$issue['text'],
				$this->security()
			),
			'plugins'  => array_map(
				fn ($plugin) => array_filter([
					'name'    => $plugin['name']['text'],
					'version' => $plugin['version']['currentVersion'] ?? null
				], fn ($value) => $value !== null),
				$this->plugins()
			)
		];
	}

	public function load(): View
	{
		$view = new View(component: 'k-panel-inside', class: 'k-system-view');

		return $view->default(
			new Header(
				title: $this->i18n('view.system'),
				buttons: $this->buttons()
			),
			$this->section('environment'),
			$this->section('security'),
			$this->section('plugins')
		);
	}

	/**
	 * Returns the cells of a plugin's table row
	 */
	protected function row(array $plugin): array
	{
		$license = $plugin['license'];
		$status  = $plugin['status'];
		$version = $plugin['version'];

		return [
			'name'    => new UrlPreview(value: $plugin['name']),
			'author'  => new TextPreview(value: $plugin['author']),
			'license' => match ($license['link'] ?? null) {
				null    => new TextPreview(value: $license['name']),
				default => new UrlPreview(value: [
					'href' => $license['link'],
					'text' => $license['name']
				])
			},
			// license states that open a dialog or drawer need the Vue cell
			'status'  => match ($status['dialog'] ?? $status['drawer'] ?? null) {
				null    => new Element('div', ['class' => 'k-table-license-status-cell'], [
					new Button(
						element: ($status['link'] ?? null) === null ? 'span' : null,
						icon: $status['icon'] ?? null,
						link: $status['link'] ?? null,
						size: 'xs',
						target: '_blank',
						theme: $status['theme'] ?? null,
						children: [$status['label'] ?? '']
					)
				]),
				default => new Component(
					component: 'k-table-license-status-cell',
					value: $status
				)
			},
			// update data comes with a dropdown
			'version' => match (is_array($version)) {
				true  => new Component(
					component: 'k-table-update-status-cell',
					value: $version
				),
				false => new Element('div', ['class' => 'k-table-update-status-cell'], [
					new Element('span', ['class' => 'k-table-update-status-cell-version'], [$version])
				])
			}
		];
	}

	/**
	 * Returns a section of the view or `null`
	 * if it has nothing to show
	 */
	public function section(string $id): Node|null
	{
		if ($id === 'environment') {
			$exceptions = $this->exceptions();

			return new Section(
				headline: $this->i18n('environment'),
				buttons: [
					new Component(
						component: 'k-system-copy-button',
						icon: 'copy',
						responsive: true,
						size: 'xs',
						text: $this->i18n('system.info.copy'),
						value: $this->copy(),
						variant: 'filled'
					)
				],
				children: [
					new Stats(
						reports: $this->stats()->reports(),
						class: 'k-system-info',
						size: 'medium'
					),
					$exceptions !== [] ? new Component(
						component: 'k-system-exceptions',
						exceptions: $exceptions
					) : null
				]
			);
		}

		if ($id === 'security') {
			$issues = $this->security();
			$urls   = $this->urls();

			// exposed URLs can only be checked by the browser
			if ($urls !== []) {
				return new Component(
					component: 'k-system-security',
					security: $issues,
					urls: $urls
				);
			}

			if ($issues === []) {
				return null;
			}

			return new Section(
				headline: $this->i18n('security'),
				buttons: [
					new Button(
						icon: 'refresh',
						link: '/system',
						size: 'xs',
						title: $this->i18n('retry'),
						variant: 'filled'
					)
				],
				children: [
					new Items(items: array_map(fn (array $issue) => new Item(
						text: $issue['text'],
						image: [
							'back'  => 'light-dark(var(--theme-color-200), var(--theme-color-900))',
							'icon'  => $issue['icon'] ?? 'alert',
							'color' => 'var(--theme-color-icon)'
						],
						link: $issue['link'] ?? null,
						target: '_blank',
						theme: $issue['theme'] ?? 'negative'
					), $issues))
				]
			);
		}

		if ($id === 'plugins' && $this->plugins() !== []) {
			return new Section(
				headline: $this->i18n('plugins'),
				link: 'https://getkirby.com/plugins',
				children: [
					new Table(
						columns: [
							'name'    => ['label' => $this->i18n('name'), 'mobile' => true],
							'author'  => ['label' => $this->i18n('author')],
							'license' => ['label' => $this->i18n('license')],
							'status'  => ['label' => $this->i18n('license.status')],
							'version' => ['label' => $this->i18n('version'), 'mobile' => true, 'width' => '10rem']
						],
						rows: array_map($this->row(...), $this->plugins())
					)
				]
			);
		}

		return null;
	}
}
