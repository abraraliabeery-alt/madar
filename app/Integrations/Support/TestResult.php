<?php

namespace App\Integrations\Support;

final class TestResult
{
    public function __construct(public bool $ok, public string $message, public array $details = [])
    {
    }

    public static function ok(string $message = 'Connected', array $details = []): self
    {
        return new self(true, $message, $details);
    }

    public static function fail(string $message, array $details = []): self
    {
        return new self(false, $message, $details);
    }

    public function toArray(): array
    {
        return ['ok' => $this->ok, 'message' => $this->message] + ($this->details ? ['details' => $this->details] : []);
    }
}
