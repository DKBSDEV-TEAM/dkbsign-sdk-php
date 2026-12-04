<?php

declare(strict_types=1);

namespace DKBSign\Enums;

enum WebhookEvent: string
{
    case SIGNER_SIGNED = 'signer.signed';

    case ENVELOPE_COMPLETED = 'envelope.completed';

    case ENVELOPE_REFUSED = 'envelope.refused';

    case ENVELOPE_CANCELLED = 'envelope.cancelled';
}
