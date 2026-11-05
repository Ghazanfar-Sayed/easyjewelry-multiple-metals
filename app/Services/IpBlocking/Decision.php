<?php

namespace App\Services\IpBlocking;

/** The answer of IpBlocker::evaluate() for one IP: let in or refuse, which rule decided and why. */
final class Decision
{
    private function __construct(
        public readonly bool $allowed,
        public readonly string $reason,
        public readonly ?int $ruleId = null,
        public readonly ?string $country = null,
    ) {}

    public static function allow(string $reason, ?int $ruleId = null, ?string $country = null): self
    {
        return new self(true, $reason, $ruleId, $country);
    }

    public static function block(string $reason, ?int $ruleId = null, ?string $country = null): self
    {
        return new self(false, $reason, $ruleId, $country);
    }
}
