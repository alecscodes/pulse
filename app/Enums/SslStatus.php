<?php

namespace App\Enums;

enum SslStatus: string
{
    case Valid = 'valid';

    case Expired = 'expired';

    /** Self-signed, issued for another host, incomplete chain or not valid yet. */
    case Invalid = 'invalid';

    /** The server could not be reached, which says nothing about its certificate. */
    case Unreachable = 'unreachable';
}
