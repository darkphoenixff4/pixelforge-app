<?php

namespace App\Enums;

enum WebhookType: string
{
    case Processing = 'generation.processing';
    case Succeeded = 'generation.succeeded';
    case Failed = 'generation.failed';
    case Ping = 'ping';
}
