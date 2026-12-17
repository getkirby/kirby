<?php

namespace Kirby\Cms\Updates;

use Kirby\Toolkit\I18n;

/**
 * Result of the update check
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
enum Status: string
{
	/**
	 * The update data is missing or
	 * doesn't cover the installed version
	 */
	case Error = 'error';

	/**
	 * No known vulnerabilities; other updates are
	 * not checked when limited to security updates
	 */
	case NotVulnerable = 'not-vulnerable';

	/**
	 * A free update fixes all known vulnerabilities
	 */
	case SecurityUpdate = 'security-update';

	/**
	 * Only a paid upgrade fixes all known vulnerabilities
	 */
	case SecurityUpgrade = 'security-upgrade';

	/**
	 * The installed version is newer than the latest release
	 */
	case Unreleased = 'unreleased';

	/**
	 * A free update is available
	 */
	case Update = 'update';

	/**
	 * Only a paid upgrade is available
	 */
	case Upgrade = 'upgrade';

	/**
	 * The installed version is the latest release
	 */
	case UpToDate = 'up-to-date';

	/**
	 * Returns the Panel icon for the status
	 */
	public function icon(): string
	{
		return match ($this) {
			static::UpToDate, static::NotVulnerable         => 'check',
			static::SecurityUpdate, static::SecurityUpgrade => 'alert',
			static::Update, static::Upgrade                 => 'info',
			default                                         => 'question'
		};
	}

	/**
	 * Returns the translated label for the status
	 */
	public function label(string|null $version = null): string
	{
		return I18n::template(
			'system.updateStatus.' . $this->value,
			'?',
			['version' => $version ?? '?']
		);
	}

	/**
	 * Returns the Panel theme for the status
	 */
	public function theme(): string
	{
		return match ($this) {
			static::UpToDate, static::NotVulnerable         => 'positive',
			static::SecurityUpdate, static::SecurityUpgrade => 'negative',
			static::Update, static::Upgrade                 => 'info',
			default                                         => 'passive'
		};
	}
}
