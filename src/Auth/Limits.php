<?php

namespace Kirby\Auth;

use Kirby\Auth\Exception\RateLimitException;
use Kirby\Cms\App;
use Kirby\Data\Data;
use Kirby\Filesystem\F;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;

/**
 * Handler to enforce the auth rate limits
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 */
class Limits
{
	public function __construct(
		protected App $kirby
	) {
	}

	/**
	 * Normalizes the log structure and removes
	 * entries whose timeout has expired
	 *
	 * @return array<'by-ip'|'by-email', array<string, array{time: int, trials: int}>>
	 */
	protected function clean(array $log): array
	{
		// ensure that the category arrays are defined
		$log['by-ip']    ??= [];
		$log['by-email'] ??= [];

		// remove all elements on the top level
		// with different keys (old structure)
		$log = array_intersect_key(
			$log,
			array_flip(['by-ip', 'by-email'])
		);

		// remove entries that are no longer needed
		$time = time() - $this->kirby->option('auth.timeout', 3600);

		return A::map(
			$log,
			fn ($category): array => A::filter(
				$category,
				fn ($entry): bool => $entry['time'] > $time
			)
		);
	}

	/**
	 * Fails if the visitor's IP or the given email is blocked
	 *
	 * @throws RateLimitException
	 */
	public function ensure(string|null $email = null): void
	{
		if ($this->isBlocked($email) === true) {
			$this->kirby->trigger('user.login:failed', ['email' => $email]);

			// count the ip even if only the account is blocked,
			// otherwise the ip counter reveals that the account exists
			if ($email !== null && $this->isBlocked() === false) {
				$this->track(null, triggerHook: false);
			}

			throw new RateLimitException();
		}
	}

	public function file(): string
	{
		return $this->kirby->root('accounts') . '/.logins';
	}

	/**
	 * Checks whether the current visitor's IP or the given email
	 * has exceeded the allowed number of trials. The email is
	 * optional so that identity-unknown flows (e.g. passwordless
	 * passkey login) can still enforce the IP-based limit.
	 */
	public function isBlocked(string|null $email = null): bool
	{
		$log    = $this->log();
		$ip     = $this->kirby->visitor()->ip(hash: true);
		$trials = $this->kirby->option('auth.trials', 10);

		if (($log['by-ip'][$ip]['trials'] ?? 0) >= $trials) {
			return true;
		}

		// check the email-based rate limit without a prior
		// user lookup so that the timing difference of the lookup
		// does not leak whether an email address actually exists
		if (
			$email !== null &&
			($log['by-email'][Str::lower($email)]['trials'] ?? 0) >= $trials
		) {
			return true;
		}

		return false;
	}

	/**
	 * Returns the cleaned log of failed login attempts
	 * and updates the log file if needed
	 *
	 * @return array<'by-ip'|'by-email', array<string, array{time: int, trials: int}>>
	 */
	public function log(): array
	{
		$log     = Data::read($this->file(), 'json', fail: false);
		$updated = $this->clean($log);

		// write new log to the file system if it changed
		if ($updated['by-ip'] === [] && $updated['by-email'] === []) {
			F::remove($this->file());
		} elseif ($updated !== $log) {
			Data::write($this->file(), $updated, 'json');
		}

		return $updated;
	}

	/**
	 * Tracks a failed login attempt
	 * for the visitor's IP and the email
	 */
	public function track(
		string|null $email,
		bool $triggerHook = true
	): bool {
		if ($triggerHook === true) {
			$this->kirby->trigger('user.login:failed', ['email' => $email]);
		}

		$ip      = $this->kirby->visitor()->ip(hash: true);
		$time    = time();
		$byEmail = $email !== null && $this->kirby->users()->findByEmail($email) !== null;

		// serialize the whole read-modify-write under an exclusive
		// lock so that concurrent failed logins cannot lose each
		// other's increments (which would soften the rate limit)
		return F::update(
			$this->file(),
			function (string $contents) use ($ip, $email, $time, $byEmail): string {
				$data = Data::decode($contents, 'json', fail: false);
				$log  = $this->clean($data);

				$log['by-ip'][$ip]          ??= ['trials' => 0];
				$log['by-ip'][$ip]['time']    = $time;
				$log['by-ip'][$ip]['trials'] += 1;

				if ($byEmail === true) {
					// count all spellings of the email against the same account
					$key = Str::lower($email);

					$log['by-email'][$key]          ??= ['trials' => 0];
					$log['by-email'][$key]['time']    = $time;
					$log['by-email'][$key]['trials'] += 1;
				}

				return Data::encode($log, 'json');
			}
		);
	}
}
