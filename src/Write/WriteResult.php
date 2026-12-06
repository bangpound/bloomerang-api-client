<?php

namespace Bangpound\Bloomerang\Api\Write;

/**
 * What a write got back, whatever the status. Callers classify it; nothing
 * here retries or throws on an HTTP error.
 */
final readonly class WriteResult
{
    public function __construct(
        public int $status,
        public string $body,
    ) {
    }

    /**
     * The Id of the record the write created, or null when nothing was
     * demonstrably created: a non-2xx status, or a 2xx whose body carries no
     * integer Id.
     */
    public function createdId(): ?int
    {
        if ($this->status < 200 || $this->status >= 300) {
            return null;
        }

        $decoded = json_decode($this->body, true);
        $id = \is_array($decoded) ? ($decoded['Id'] ?? null) : null;

        return \is_int($id) ? $id : null;
    }

    /**
     * A 4xx other than 429: Bloomerang rejected this request, and sending the
     * same one again will not change that. 429 means "slow down", not "no".
     */
    public function isRefused(): bool
    {
        return $this->status >= 400 && $this->status < 500 && $this->status !== 429;
    }
}
