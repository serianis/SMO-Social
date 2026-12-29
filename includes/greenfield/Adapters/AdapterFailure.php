<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield\Adapters;

/** Normalize provider errors for WordPress and standalone pipeline consumers. */
final class AdapterFailure extends \RuntimeException {
    public static function fromProvider(string $message, ?\Throwable $cause = null): self {
        $safe = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
        return new self($safe, 0, $cause);
    }
}
