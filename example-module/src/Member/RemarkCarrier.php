<?php

namespace Vereinshafen\Example\Member;

use Symfony\Contracts\Service\ResetInterface;

/** Carries a remark from the valid member form to the listener that runs once the member is saved. */
final class RemarkCarrier implements ResetInterface
{
    private bool $pending = false;
    private ?int $memberId = null;
    private string $text = '';

    public function put(?int $memberId, string $text): void
    {
        $this->pending = true;
        $this->memberId = $memberId;
        $this->text = $text;
    }

    /** @return string|null the text for this member, once; null when nothing waits for it */
    public function take(int $memberId): ?string
    {
        if (!$this->pending || ($this->memberId !== null && $this->memberId !== $memberId)) {
            return null;
        }
        $text = $this->text;
        $this->reset();

        return $text;
    }

    public function reset(): void
    {
        $this->pending = false;
        $this->memberId = null;
        $this->text = '';
    }
}
