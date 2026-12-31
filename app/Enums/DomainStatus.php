<?php

namespace App\Enums;

enum DomainStatus: string
{
    /** The registry answered with an expiration date. */
    case Registered = 'registered';

    /** The registry reports the domain as expired, whatever its date says (redemption, pending delete). */
    case Expired = 'expired';

    /** The domain exists, but its registry does not publish expiration dates (.eu, .de, .nl…). */
    case NotPublished = 'not_published';

    /** The registry does not know the domain. */
    case NotRegistered = 'not_registered';

    /** The registry could not be reached or its answer could not be understood. */
    case Failed = 'failed';

    /** The monitor has no registrable domain (IP address, localhost, internal name). */
    case NotApplicable = 'not_applicable';
}
