<?php

namespace Modules\Payment\Enums;

enum OnlinePaymentStatus: string
{
    /** The guest was sent to the gateway; no money is confirmed. */
    case Initiated = 'initiated';

    /** The gateway confirmed the money, but the order does not hold it yet. */
    case Paid = 'paid';

    /** One worker claimed the confirmed money and is posting it to the order. */
    case Settling = 'settling';

    case Settled = 'settled';

    case Failed = 'failed';

    case Cancelled = 'cancelled';

    /** Money was confirmed but cannot be applied automatically. Staff must act. */
    case NeedsReview = 'needs_review';
}
