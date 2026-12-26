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
    /**
     * @param array<string, string> $tags
     * @param list<string> $fingerprint overrides Sentry's stack-trace grouping when not empty
     */
    public static function report(string $message, ?\Throwable $error = null, array $tags = [], array $fingerprint = []): void
    {
        \error_log($message);
        // A captured exception keeps Sentry's error level; a bare message is a warning.
        self::capture($message, $error, $error === null ? \Sentry\Severity::warning() : null, $tags, $fingerprint);
    }

    /**
     * For handled failures that are by design (external/user conditions the
     * app already copes with): same visibility, but warning-level in Sentry
     * so the error stream stays reserved for things needing action.
     */
    public static function expected(string $message, ?\Throwable $error = null): void
    {
        \error_log($message);
        self::capture($message, $error, \Sentry\Severity::warning());
    }

    /**
     * @param array<string, string> $tags
     * @param list<string> $fingerprint
     */
    private static function capture(string $message, ?\Throwable $error, ?\Sentry\Severity $level, array $tags = [], array $fingerprint = []): void
    {
        \Sentry\withScope(static function (\Sentry\State\Scope $scope) use ($message, $error, $level, $tags, $fingerprint): void {
            $scope->setLevel($level);
            $scope->setTags($tags);
            $scope->setFingerprint($fingerprint);

            if ($error !== null) {
                \Sentry\captureException($error);

                return;
            }

            \Sentry\captureMessage($message);
        });
    }
}
