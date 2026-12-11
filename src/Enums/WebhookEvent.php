<?php

declare(strict_types=1);

namespace DKBSign\Enums;

enum WebhookEvent: string
{
    case SIGNER_SIGNED = 'signer.signed';

    case ENVELOPE_COMPLETED = 'envelope.completed';

    case ENVELOPE_REFUSED = 'envelope.refused';

    case ENVELOPE_CANCELLED = 'envelope.cancelled';

    case IDENTITY_PENDING = 'identity.pending';

    case IDENTITY_APPROVED = 'identity.approved';

    case IDENTITY_REJECTED = 'identity.rejected';

    case IDENTITY_REVOKED = 'identity.revoked';
}
