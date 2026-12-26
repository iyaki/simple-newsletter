<?php

declare(strict_types=1);

namespace SimpleNewsletter\Components;

/**
 * Single choke point for operational failure reporting: always writes to the
 * server log, and forwards the error to Sentry when a DSN is configured
 * (capture* calls are no-ops without one).
 */
final class ErrorReporter
{
    /** @param array<string, string> $tags */
    public static function report(string $message, ?\Throwable $error = null, array $tags = []): void
    {
        \error_log($message);
        // A captured exception keeps Sentry's error level; a bare message is a warning.
        self::capture($message, $error, $error === null ? \Sentry\Severity::warning() : null, $tags);
    }

    /**
     * For handled failures that are by design (external/user conditions the
     * app already copes with): same visibility, but warning-level in Sentry
     * so the error stream stays reserved for things needing action.
     *
     * @param array<string, string> $tags
     */
    public static function expected(string $message, ?\Throwable $error = null, array $tags = []): void
    {
        \error_log($message);
        self::capture($message, $error, \Sentry\Severity::warning(), $tags);
    }

    /** @param array<string, string> $tags */
    private static function capture(string $message, ?\Throwable $error, ?\Sentry\Severity $level, array $tags): void
    {
        \Sentry\withScope(static function (\Sentry\State\Scope $scope) use ($message, $error, $level, $tags): void {
            $scope->setLevel($level);
            $scope->setTags($tags);

            if ($error !== null) {
                \Sentry\captureException($error);

                return;
            }

            \Sentry\captureMessage($message);
        });
    }
}
