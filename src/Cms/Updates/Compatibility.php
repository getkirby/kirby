<?php

namespace Kirby\Cms\Updates;

use Kirby\Toolkit\I18n;

/**
 * Result of the check whether a plugin
 * supports a newer Kirby version
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
enum Compatibility: string
{
	/**
	 * The installed version supports the Kirby version
	 */
	case Compatible = 'compatible';

	/**
	 * No known version supports the Kirby version
	 */
	case Incompatible = 'incompatible';

	/**
	 * The update data cannot tell
	 */
	case Unknown = 'unknown';

	/**
	 * A newer version supports the Kirby version
	 */
	case Update = 'update';

	/**
	 * Returns the Panel icon for the result
	 */
	public function icon(): string
	{
		return match ($this) {
			static::Compatible   => 'check',
			static::Incompatible => 'alert',
			static::Unknown      => 'question',
			static::Update       => 'info'
		};
	}

	/**
	 * Returns the translated label for the result
	 *
	 * @param $version Version that supports the Kirby version
	 */
	public function label(
		string $plugin,
		string $kirby,
		string|null $version = null
	): string {
		return I18n::template(
			'system.upgrade.plugin.' . $this->value,
			'?',
			[
				'kirby'   => $kirby,
				'plugin'  => $plugin,
				'version' => $version ?? '?'
			]
		);
	}

	/**
	 * Returns the Panel theme for the result
	 */
	public function theme(): string
	{
		return match ($this) {
			static::Compatible   => 'positive',
			static::Incompatible => 'negative',
			static::Unknown      => 'passive',
			static::Update       => 'info'
		};
	}
}
