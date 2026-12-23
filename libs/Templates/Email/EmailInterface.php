<?php

declare(strict_types=1);

namespace SimpleNewsletter\Templates\Email;

/** @api */
interface EmailInterface
{
    public function recipient(): string;

    public function subject(): string;

    public function body(): string;

    /** @return array<string, string> Extra message headers, name => value. */
    public function headers(): array;
}
