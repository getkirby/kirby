<?php

namespace Kirby\Email;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Files;
use Kirby\Cms\User;
use Kirby\Cms\Users;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use SensitiveParameter;

/**
 * Email with its sender, recipients, content and attachments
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

	/**
	 * @var list<string>
	 */
	protected array $attachments = [];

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

	/**
	 * @var list<Address>
	 */
	protected array $to;

	/**
	 * @param $attachments Absolute file paths or file objects
	 * @param $beforeSend Defaults to the `email.beforeSend` option
	 * @param $data Data for the template
	 * @param $fromName Overrides the name of the `$from` address
	 * @param $replyToName Overrides the name of the `$replyTo` address
	 * @param $template Name of the `emails/*` templates that render the body
	 *
	 * @throws InvalidArgumentException If an address or attachment is invalid or neither body nor template are passed
	 * @throws NotFoundException If the template does not exist
	 */
	public function __construct(
		Address|User|Users|array|string $from,
		Address|User|Users|array|string $to,
		protected string $subject,
		File|Files|array|string|null $attachments = null,
		Address|User|Users|array|string|null $bcc = null,
		Closure|null $beforeSend = null,
		Body|array|string|null $body = null,
		Address|User|Users|array|string|null $cc = null,
		array|null $data = null,
		string|null $fromName = null,
		Address|User|Users|array|string|null $replyTo = null,
		string|null $replyToName = null,
		string|null $template = null,
		#[SensitiveParameter]
		protected array $transport = []
	) {
		if (is_iterable($attachments) === false) {
			$attachments = $attachments === null ? [] : [$attachments];
		}

		foreach ($attachments as $file) {
			$this->attachments[] = match (true) {
				$file instanceof File => $file->root() ?? '',
				is_string($file)      => $file,
				default               => throw new InvalidArgumentException(
					message: 'Attachments must be file paths or file objects'
				)
			};
		}

		$this->bcc        = Address::list($bcc);
		$this->beforeSend = $beforeSend ?? App::instance(lazy: true)?->option('email.beforeSend');
		$this->cc         = Address::list($cc);
		$this->from       = Address::factory($from, $fromName);
		$this->to         = Address::list($to);

		$replyTo = Address::list($replyTo)[0] ?? null;

		if ($replyTo !== null) {
			$this->replyTo = Address::factory($replyTo, $replyToName);
		}

		$this->body = match (true) {
			$template !== null    => Body::template($template, $data ?? []),
			$body instanceof Body => $body,
			is_string($body)      => new Body(text: $body),
			is_array($body)       => new Body(...$body),
			default               => throw new InvalidArgumentException(
				message: 'Either "body" or "template" is required'
			)
		};
	}

	/**
	 * Returns the email attachments
	 *
	 * @return list<string>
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
		return $this->body()->isHtml();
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
		return $this->transport;
	}
}
