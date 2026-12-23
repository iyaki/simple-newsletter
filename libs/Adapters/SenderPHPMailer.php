<?php

declare(strict_types=1);

namespace SimpleNewsletter\Adapters;

use PHPMailer\PHPMailer\PHPMailer;
use SimpleNewsletter\Components\EndUserException;
use SimpleNewsletter\Templates\Email\EmailInterface;

/**
 * PHPMailer implementation for sending email templates.
 *
 * Configures SMTP relay with PHPMailer, handles UTF-8 encoding and base64 transfer.
 */
final readonly class SenderPHPMailer
{
    private PHPMailer $mailer;

    /**
     * @throws \PHPMailer\PHPMailer\Exception
     */
    public function __construct(
        SmtpConfig $config,
        ?PHPMailer $mailer = null,
    ) {
        $mailer ??= new PHPMailer(true);

        $mailer->isSMTP();
        $mailer->SMTPSecure = $config->encryption;
        $mailer->SMTPKeepAlive = true;
        $mailer->Host = $config->host;
        $mailer->Port = $config->port;
        $mailer->SMTPAuth = true;
        $mailer->Username = $config->user;
        $mailer->Password = $config->password;

        if ($config->allowSelfSigned) {
            $mailer->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true,
                ],
            ];
        }

        $mailer->setFrom($config->from, 'Simple Newsletter');
        $mailer->addReplyTo($config->replyTo, 'The Developer');

        $this->mailer = $mailer;
    }

    /**
     * @throws EndUserException
     */
    public function send(EmailInterface $template): void
    {
        try {
            $this->mailer->CharSet = 'UTF-8';
            $this->mailer->Encoding = 'base64';
            $this->mailer->addAddress($template->recipient());
            $this->mailer->Subject = $template->subject();
            $this->mailer->isHTML();
            $this->mailer->Body = $template->body();
            foreach ($template->headers() as $name => $value) {
                $this->mailer->addCustomHeader($name, $value);
            }

            $this->mailer->send();
        } catch (\Exception $exception) {
            // ponytail: a rejected recipient must not poison the cached
            // keepalive sender — the failed transaction stays open (no
            // DATA/RSET) and the address stays attached, so every later send
            // re-attempts it and fails too. Drop the connection; the next
            // send reconnects transparently.
            $this->mailer->smtpClose();
            throw new EndUserException(
                'We could not send the confirmation email. Please check your email address or contact support.',
                0,
                $exception,
            );
        } finally {
            $this->mailer->clearAllRecipients();
            $this->mailer->clearAttachments();
            $this->mailer->clearCustomHeaders();
            $this->mailer->Subject = '';
            $this->mailer->Body = '';
        }
    }
}
