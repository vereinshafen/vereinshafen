<?php

namespace Vereinshafen\Core\Mail;

enum MailLimitPeriod: string
{
    case Minute = 'minute';
    case Hour = 'hour';
    case Day = 'day';

    public function seconds(): int
    {
        return match ($this) {
            self::Minute => 60,
            self::Hour => 3600,
            self::Day => 86400,
        };
    }
}
