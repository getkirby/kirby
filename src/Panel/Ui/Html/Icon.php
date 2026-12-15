<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Cms\App;
use Kirby\Filesystem\F;
use Kirby\Panel\Ui\Component;
use Kirby\Panel\Ui\Element;
use Kirby\Panel\Ui\Node;

/**
 * Mirrors `k-icon` for icons of the core sprite;
 * all other icons are rendered by `k-icon` itself,
 * as only the frontend knows the icons of plugins
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Icon extends Markup
{
	/**
	 * Icon types of the core sprite
	 */
	protected static array|null $types = null;

	public function __construct(
		public string $type,
		public string|null $alt = null,
		public string|null $class = null,
		public string|null $color = null
	) {
	}

	/**
	 * Mirrors `$helper.string.hasEmoji()`
	 */
	protected function isEmoji(): bool
	{
		if (preg_match('/^[a-z0-9_-]+$/', $this->type) === 1) {
			return false;
		}

		return preg_match('/(?![#*0-9])\p{Emoji}|\x{20E3}/u', $this->type) === 1;
	}

	public function node(): Node
	{
		if ($this->isEmoji() === true) {
			return new Element('span', ['data-type' => 'emoji'], [$this->type]);
		}

		if (in_array($this->type, static::types(), true) === false) {
			return new Component(
				component: 'k-icon',
				class: $this->class,
				alt: $this->alt,
				color: $this->color,
				type: $this->type
			);
		}

		$sprite = App::instance()->panel()->assets()->icons();

		return new Element('svg', [
			'aria-label'  => $this->alt,
			'role'        => $this->alt !== null ? 'img' : null,
			'aria-hidden' => $this->alt === null,
			'data-type'   => $this->type,
			'class'       => ['k-icon', $this->class],
			'style'       => ['color' => static::color($this->color)]
		], [
			new Element('use', ['href' => $sprite . '#icon-' . $this->type])
		]);
	}

	/**
	 * Returns the icon types of the core sprite
	 */
	public static function types(): array
	{
		if (static::$types !== null) {
			return static::$types;
		}

		$root = App::instance()->panel()->assets()->iconsRoot();
		preg_match_all('/<symbol[^>]* id="icon-([^"]+)"/', F::read($root) ?: '', $matches);

		return static::$types = $matches[1];
	}
}
