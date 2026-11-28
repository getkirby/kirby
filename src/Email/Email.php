<?php

namespace Kirby\Email;

use Closure;
use Kirby\Exception\InvalidArgumentException;

/**
 * Wrapper for email libraries
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class Email
{
	/**
	 * If set to `true`, the debug mode is enabled
	 * for all emails
	 */
	public static bool $debug = false;

	/**
	 * Store for sent emails when `Email::$debug`
	 * is set to `true`
	 *
	 * @var list<Email>
	 */
	public static array $emails = [];

	protected array $attachments;

	/**
	 * @var list<Address>
	 */
	protected array $bcc;
	protected Closure|null $beforeSend;
	protected Body $body;

	/**
	 * @var list<Address>
	 */
	protected array $cc;
	protected Address $from;
	protected bool $isSent = false;
	protected Address|null $replyTo = null;
	protected string $subject;

	/**
	 * @var list<Address>
	 */
	protected array $to;
	protected array|null $transport;

	/**
	 * @throws InvalidArgumentException If a required property is missing
	 */
	public function __construct(array $props = [], bool $debug = false)
	{
		foreach (['body', 'from', 'to', 'subject'] as $required) {
			if (isset($props[$required]) === false) {
				throw new InvalidArgumentException(
					message: 'The property "' . $required . '" is required'
				);
			}
		}

		if (is_string($props['body']) === true) {
			$props['body'] = ['text' => $props['body']];
		}

		$this->attachments = $props['attachments'] ?? [];
		$this->bcc         = Address::list($props['bcc'] ?? null);
		$this->beforeSend  = $props['beforeSend'] ?? null;
		$this->body        = new Body($props['body']);
		$this->cc          = Address::list($props['cc'] ?? null);
		$this->from        = Address::factory($props['from'], $props['fromName'] ?? null);
		$this->subject     = $props['subject'];
		$this->to          = Address::list($props['to']);
		$this->transport   = $props['transport'] ?? null;

		if (isset($props['replyTo']) === true) {
			$this->replyTo = Address::factory($props['replyTo'], $props['replyToName'] ?? null);
		}

		// @codeCoverageIgnoreStart
		if (static::$debug === false && $debug === false) {
			$this->send();
		} elseif (static::$debug === true) {
			static::$emails[] = $this;
		}
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Returns the email attachments
	 */
	public function attachments(): array
	{
		return $this->attachments;
	}

	/**
	 * Returns "bcc" recipients
	 *
	 * @return array<string, string|null>
	 */
	public function bcc(): array
	{
		return $this->pairs($this->bcc);
	}

	/**
	 * Returns the beforeSend callback closure,
	 * which has access to the PHPMailer instance
	 */
	public function beforeSend(): Closure|null
	{
		return $this->beforeSend;
	}

	/**
	 * Returns the email body
	 */
	public function body(): Body
	{
		return $this->body;
	}

	/**
	 * Returns "cc" recipients
	 *
	 * @return array<string, string|null>
	 */
	public function cc(): array
	{
		return $this->pairs($this->cc);
	}

	/**
	 * Returns default transport settings
	 *
	 * @return array{type: 'mail'}
	 */
	protected function defaultTransport(): array
	{
		return [
			'type' => 'mail'
		];
	}

	/**
	 * Returns the "from" email address
	 */
	public function from(): string
	{
		return $this->from->email();
	}

	/**
	 * Returns the "from" name
	 */
	public function fromName(): string|null
	{
		return $this->from->name();
	}

	/**
	 * Checks if the email has an HTML body
	 */
	public function isHtml(): bool
	{
		return $this->body()->html() !== '';
	}

	/**
	 * Checks if the email has been sent successfully
	 */
	public function isSent(): bool
	{
		return $this->isSent;
	}

	/**
	 * Converts addresses to `email => name` pairs
	 *
	 * @param list<Address> $addresses
	 * @return array<string, string|null>
	 */
	protected function pairs(array $addresses): array
	{
		$pairs = [];

		foreach ($addresses as $address) {
			$pairs[$address->email()] = $address->name();
		}

		return $pairs;
	}

	/**
	 * Returns the "reply to" email address
	 */
	public function replyTo(): string
	{
		return $this->replyTo?->email() ?? '';
	}

	/**
	 * Returns the "reply to" name
	 */
	public function replyToName(): string|null
	{
		return $this->replyTo?->name();
	}

	/**
	 * Sends the email
	 */
	public function send(): bool
	{
		return $this->isSent = true;
	}

	/**
	 * Returns the email subject
	 */
	public function subject(): string
	{
		return $this->subject;
	}

	/**
	 * Returns the email recipients
	 *
	 * @return array<string, string|null>
	 */
	public function to(): array
	{
		return $this->pairs($this->to);
	}

	/**
	 * @since 4.0.0
	 */
	public function toArray(): array
	{
		return [
			'attachments' => $this->attachments(),
			'bcc'         => $this->bcc(),
			'body'        => $this->body()->toArray(),
			'cc'          => $this->cc(),
			'from'        => $this->from(),
			'fromName'    => $this->fromName(),
			'replyTo'     => $this->replyTo(),
			'replyToName' => $this->replyToName(),
			'subject'     => $this->subject(),
			'to'          => $this->to(),
			'transport'   => $this->transport()
		];
	}

	/**
	 * Returns the email transports settings
	 *
	 * @return array<string, mixed>
	 */
	public function transport(): array
	{
		return $this->transport ?? $this->defaultTransport();
	}
}
