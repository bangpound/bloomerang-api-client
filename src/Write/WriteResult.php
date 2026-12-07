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
     * The integer Id in a 2xx body: the created record after a create, the
     * updated one after an update; null otherwise (a non-2xx status, or a 2xx
     * whose body carries no integer Id, such as a string Id, a list, an empty
     * body or one that is not JSON).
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
     * A 4xx that is final: Bloomerang rejected this request, and sending the
     * same one again will not change that. 408 Request Timeout, 423 Locked,
     * 425 Too Early and 429 Too Many Requests are transient by definition
     * ("not now", not "no"), so they are not refusals; a consumer that
     * dead-letters a refusal must not dead-letter these.
     */
    public function isRefused(): bool
    {
        return $this->status >= 400 && $this->status < 500
            && !\in_array($this->status, [408, 423, 425, 429], true);
    }
}
