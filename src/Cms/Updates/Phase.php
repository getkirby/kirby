<?php

namespace Kirby\Cms\Updates;

/**
 * Lifecycle phase of a range of releases
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
enum Phase: string
{
	/**
	 * Receives feature and security updates
	 */
	case ActiveSupport = 'active-support';

	/**
	 * No longer receives any updates
	 */
	case EndOfLife = 'end-of-life';

	/**
	 * The latest release
	 */
	case Latest = 'latest';

	/**
	 * Only receives security updates
	 */
	case SecuritySupport = 'security-support';

	/**
	 * Newer than the latest release
	 */
	case Unreleased = 'unreleased';
}
