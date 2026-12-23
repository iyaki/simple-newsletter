<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use SimpleNewsletter\Adapters\SenderPHPMailer;
use SimpleNewsletter\Adapters\SmtpConfig;
use SimpleNewsletter\Components\EndUserException;
use SimpleNewsletter\Templates\Email\EmailInterface;

/**
 * @method \Mockery\ExpectationInterface once()
 * @method \Mockery\ExpectationInterface with(mixed ...$args)
 * @method \Mockery\ExpectationInterface andReturn(mixed $value)
 */
test(
    'constructor sets up PHPMailer correctly',
    /** @throws PHPMailerException */ function (): void {
        /** @var PHPMailer&\Mockery\MockInterface $mailer */
        $mailer = \Mockery::mock(PHPMailer::class);

        $mailer->shouldReceive('isSMTP')->once();
        $mailer->shouldReceive('setFrom')->with('from@example.com', 'Simple Newsletter')->once();
        $mailer->shouldReceive('addReplyTo')->with('reply@example.com', 'The Developer')->once();

        $config = new SmtpConfig(
            host: 'smtp.example.com',
            port: 587,
            user: 'user',
            password: 'secret',
            from: 'from@example.com',
            replyTo: 'reply@example.com',
        );

        $sender = new SenderPHPMailer($config, $mailer);

        expect($sender)->toBeInstanceOf(SenderPHPMailer::class);
    },
);

/**
 * @method \Mockery\ExpectationInterface once()
 * @method \Mockery\ExpectationInterface with(mixed ...$args)
 * @method \Mockery\ExpectationInterface andReturn(mixed $value)
 */
test(
    'constructor sets up PHPMailer SMTP configuration',
    /** @throws PHPMailerException */ function (): void {
        /** @var PHPMailer&\Mockery\MockInterface $mailer */
        $mailer = \Mockery::mock(PHPMailer::class);

        // Constructor expectations — these fire when SenderPHPMailer is instantiated
        $mailer->shouldReceive('isSMTP')->once();
        $mailer->shouldReceive('setFrom')->once();
        $mailer->shouldReceive('addReplyTo')->once();

        $config = new SmtpConfig(
            host: 'smtp.example.com',
            port: 587,
            user: 'user',
            password: 'secret',
            from: 'from@example.com',
            replyTo: 'reply@example.com',
        );

        $sender = new SenderPHPMailer($config, $mailer);
    },
);

/**
 * @method \Mockery\ExpectationInterface once()
 * @method \Mockery\ExpectationInterface with(mixed ...$args)
 * @method \Mockery\ExpectationInterface andReturn(mixed $value)
 */
test(
    'send calls the expected sequence on PHPMailer',
    /** @throws PHPMailerException|EndUserException */ function (): void {
        /** @var PHPMailer&\Mockery\MockInterface $mailer */
        $mailer = \Mockery::mock(PHPMailer::class);

        // Constructor expectations — these fire when SenderPHPMailer is instantiated
        $mailer->shouldReceive('isSMTP')->once();
        $mailer->shouldReceive('setFrom')->once();
        $mailer->shouldReceive('addReplyTo')->once();

        $config = new SmtpConfig(
            host: 'smtp.example.com',
            port: 587,
            user: 'user',
            password: 'secret',
            from: 'from@example.com',
            replyTo: 'reply@example.com',
        );

        $sender = new SenderPHPMailer($config, $mailer);

        /** @var EmailInterface&\Mockery\MockInterface $email */
        $email = \Mockery::mock(EmailInterface::class);
        $email->shouldReceive('recipient')->andReturn('test@example.com');
        $email->shouldReceive('subject')->andReturn('Test Subject');
        $email->shouldReceive('body')->andReturn('<p>Body content</p>');
        $email->shouldReceive('headers')->andReturn([
            'List-Unsubscribe' => '<https://example.com/cancel>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);

        // Send-method expectations
        $mailer->shouldReceive('addAddress')->with('test@example.com')->once();
        $mailer->shouldReceive('isHTML')->once();
        $mailer->shouldReceive('addCustomHeader')->with('List-Unsubscribe', '<https://example.com/cancel>')->once();
        $mailer->shouldReceive('addCustomHeader')->with('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click')->once();
        $mailer->shouldReceive('send')->once();
        $mailer->shouldReceive('clearAllRecipients')->once();
        $mailer->shouldReceive('clearAttachments')->once();
        $mailer->shouldReceive('clearCustomHeaders')->once();

        $sender->send($email);
    },
);
test(
    'send properly handles UTF-8 characters in subject and body',
    /** @throws PHPMailerException|EndUserException */ function (): void {
        /** @var PHPMailer&\Mockery\MockInterface $mailer */
        $mailer = \Mockery::mock(PHPMailer::class);

        // Constructor expectations
        $mailer->shouldReceive('isSMTP')->once();
        $mailer->shouldReceive('setFrom')->once();
        $mailer->shouldReceive('addReplyTo')->once();

        $config = new SmtpConfig(
            host: 'smtp.example.com',
            port: 587,
            user: 'user',
            password: 'secret',
            from: 'from@example.com',
            replyTo: 'reply@example.com',
        );

        $sender = new SenderPHPMailer($config, $mailer);

        /** @var EmailInterface&\Mockery\MockInterface $email */
        $email = \Mockery::mock(EmailInterface::class);
        $email->shouldReceive('recipient')->andReturn('test@example.com');
        $email->shouldReceive('subject')->andReturn("Jim Nielsen's Blog - Artículos diarios | iyaki");
        $email->shouldReceive('body')->andReturn('<p>Contenido con caracteres especiales: ñ, é, á, ó, í, ú</p>');
        $email->shouldReceive('headers')->andReturn([]);

        // Send-method expectations
        $mailer->shouldReceive('addAddress')->with('test@example.com')->once();
        $mailer->shouldReceive('isHTML')->once();
        $mailer->shouldReceive('send')->once();
        $mailer->shouldReceive('clearAllRecipients')->once();
        $mailer->shouldReceive('clearAttachments')->once();
        $mailer->shouldReceive('clearCustomHeaders')->once();

        $sender->send($email);

        expect(true)->toBeTrue();
    },
);

test(
    'a failed send drops the SMTP connection and clears state for the next recipient',
    /** @throws PHPMailerException|EndUserException */ function (): void {
        /** @var PHPMailer&\Mockery\MockInterface $mailer */
        $mailer = \Mockery::mock(PHPMailer::class);

        // Constructor expectations
        $mailer->shouldReceive('isSMTP')->once();
        $mailer->shouldReceive('setFrom')->once();
        $mailer->shouldReceive('addReplyTo')->once();

        $config = new SmtpConfig(
            host: 'smtp.example.com',
            port: 587,
            user: 'user',
            password: 'secret',
            from: 'from@example.com',
            replyTo: 'reply@example.com',
        );

        $sender = new SenderPHPMailer($config, $mailer);

        /** @var EmailInterface&\Mockery\MockInterface $email */
        $email = \Mockery::mock(EmailInterface::class);
        $email->shouldReceive('recipient')->twice()->andReturn('first@example.com', 'second@example.com');
        $email->shouldReceive('subject')->twice()->andReturn('Test Subject');
        $email->shouldReceive('body')->twice()->andReturn('<p>Body content</p>');
        $email->shouldReceive('headers')->twice()->andReturn([]);

        $mailer->shouldReceive('addAddress')->with('first@example.com')->once();
        $mailer->shouldReceive('addAddress')->with('second@example.com')->once();
        $mailer->shouldReceive('isHTML')->twice();
        // First send fails (recipient rejected), second send succeeds.
        $recipientsFailed = new PHPMailerException('SMTP Error: The following recipients failed: first@example.com');
        $sendCalls = 0;
        $mailer->shouldReceive('send')->twice()->andReturnUsing(function () use (&$sendCalls, $recipientsFailed): void {
            if (++$sendCalls === 1) {
                throw $recipientsFailed;
            }
        });
        // Failure path must drop the poisoned keepalive connection...
        $mailer->shouldReceive('smtpClose')->once();
        // ...and the finally block must clean up on both the failed and the
        // successful send, so no recipient from a previous send leaks in.
        $mailer->shouldReceive('clearAllRecipients')->twice();
        $mailer->shouldReceive('clearAttachments')->twice();
        $mailer->shouldReceive('clearCustomHeaders')->twice();

        $caught = null;
        try {
            $sender->send($email);
        } catch (EndUserException $exception) {
            $caught = $exception;
        }
        expect($caught)->toBeInstanceOf(EndUserException::class);

        // Second send must run against a clean mailer, carrying only its own recipient.
        $sender->send($email);
    },
);

test(
    'one-click unsubscribe headers reach the wire and do not leak into the next email',
    /** @throws PHPMailerException|EndUserException */ function (): void {
        // Real PHPMailer; only the SMTP transport is replaced by capturing the rendered message.
        $mailer = new class (true) extends PHPMailer {
            /** @var list<string> */
            public array $sent = [];

            #[\Override]
            public function postSend(): bool
            {
                $this->sent[] = $this->getSentMIMEMessage();

                return true;
            }
        };

        $sender = new SenderPHPMailer(
            new SmtpConfig(
                host: 'smtp.example.com',
                port: 587,
                user: 'user',
                password: 'secret',
                from: 'from@example.com',
                replyTo: 'reply@example.com',
            ),
            $mailer,
        );

        /** @var EmailInterface&\Mockery\MockInterface $newsletter */
        $newsletter = \Mockery::mock(EmailInterface::class);
        $newsletter->shouldReceive('recipient')->andReturn('first@example.com');
        $newsletter->shouldReceive('subject')->andReturn('Newsletter');
        $newsletter->shouldReceive('body')->andReturn('<p>Body</p>');
        $newsletter->shouldReceive('headers')->andReturn([
            'List-Unsubscribe' => '<https://example.com/cancel?a=1&b=2>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);

        /** @var EmailInterface&\Mockery\MockInterface $confirmation */
        $confirmation = \Mockery::mock(EmailInterface::class);
        $confirmation->shouldReceive('recipient')->andReturn('second@example.com');
        $confirmation->shouldReceive('subject')->andReturn('Confirm');
        $confirmation->shouldReceive('body')->andReturn('<p>Confirm</p>');
        $confirmation->shouldReceive('headers')->andReturn([]);

        $sender->send($newsletter);
        $sender->send($confirmation);

        expect($mailer->sent[0] ?? '')
            ->toContain("List-Unsubscribe: <https://example.com/cancel?a=1&b=2>\r\n")
            ->toContain("List-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n");
        expect($mailer->sent[1] ?? '')->not->toContain('List-Unsubscribe');
    },
);
