<?php

namespace Kirby\Email;

use Kirby\Exception\InvalidArgumentException;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer as Mailer;
use SensitiveParameter;

/**
 * Sends emails via the PHPMailer library
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class PHPMailer
{
	/**
	 * @param $type `mail` or `smtp`
	 * @param $security `ssl`, `tls`, `false` or `true` to detect it from the port
	 */
	public function __construct(
		protected string $type = 'mail',
		protected string|null $host = null,
		protected int|null $port = null,
		protected string|bool $security = 'ssl',
		protected bool $auth = false,
		#[SensitiveParameter]
		protected string|null $username = null,
		#[SensitiveParameter]
		protected string|null $password = null
	) {
	}

	/**
	 * Composes the email in a PHPMailer instance
	 * @since 7.0.0
	 *
	 * @throws InvalidArgumentException If the SMTP security can't be detected or `beforeSend` doesn't return a PHPMailer instance
	 * @throws Exception If an address or attachment is rejected
	 */
	protected function compose(Email $email): Mailer
	{
		$mailer = new Mailer(true);

		// set sender's address
		$from = $email->from();
		$mailer->setFrom($from->email(), $from->name() ?? '');

		// optional reply-to address
		$replyTo = $email->replyTo();

		if ($replyTo !== null) {
			$mailer->addReplyTo($replyTo->email(), $replyTo->name() ?? '');
		}

		// add (multiple) recipient, CC & BCC addresses
		foreach ($email->to() as $address) {
			$mailer->addAddress($address->email(), $address->name() ?? '');
		}

		foreach ($email->cc() as $address) {
			$mailer->addCC($address->email(), $address->name() ?? '');
		}

		foreach ($email->bcc() as $address) {
			$mailer->addBCC($address->email(), $address->name() ?? '');
		}

		$mailer->Subject = $email->subject();
		$mailer->CharSet = 'UTF-8';

		// set body according to html/text
		if ($email->isHtml() === true) {
			$mailer->isHTML(true);
			$mailer->Body    = $email->body()->html();
			$mailer->AltBody = $email->body()->text();
		} else {
			$mailer->Body = $email->body()->text();
		}

		foreach ($email->attachments() as $attachment) {
			$mailer->addAttachment($attachment);
		}

		// smtp transport settings
		if ($this->type === 'smtp') {
			$mailer->isSMTP();
			$mailer->Host       = $this->host ?? $mailer->Host;
			$mailer->SMTPAuth   = $this->auth;
			$mailer->Username   = $this->username ?? $mailer->Username;
			$mailer->Password   = $this->password ?? $mailer->Password;
			$mailer->SMTPSecure = $this->security();
			$mailer->Port       = $this->port() ?? $mailer->Port;
		}

		// accessible PHPMailer instance
		$beforeSend = $email->beforeSend();

		if ($beforeSend !== null) {
			$mailer = $beforeSend->call($email, $mailer) ?? $mailer;

			if ($mailer instanceof Mailer === false) {
				throw new InvalidArgumentException(
					message: 'The "beforeSend" callback must return a PHPMailer\PHPMailer\PHPMailer instance or null'
				);
			}
		}

		return $mailer;
	}

	/**
	 * Returns the SMTP port, which defaults
	 * to the one of the security protocol
	 * @since 7.0.0
	 */
	protected function port(): int|null
	{
		return $this->port ?? match ($this->security()) {
			'ssl'   => 465,
			'tls'   => 587,
			default => null
		};
	}

	/**
	 * Returns the SMTP security protocol
	 * @since 7.0.0
	 *
	 * @throws InvalidArgumentException If the protocol can't be detected from the port
	 */
	protected function security(): string
	{
		if ($this->security === false) {
			return '';
		}

		if ($this->security !== true) {
			return $this->security;
		}

		return match ($this->port) {
			null, 587 => 'tls',
			465       => 'ssl',
			default   => throw new InvalidArgumentException(
				message: 'Could not automatically detect the "security" protocol from the ' .
					'"port" option, please set it explicitly to "tls" or "ssl".'
			)
		};
	}

	/**
	 * Sends the email via PHPMailer
	 *
	 * @throws InvalidArgumentException If the SMTP security can't be detected or `beforeSend` doesn't return a PHPMailer instance
	 * @throws Exception If PHPMailer fails to send the email
	 */
	public function send(Email $email): bool
	{
		return $this->compose($email)->send(); // @codeCoverageIgnore
	}
}
