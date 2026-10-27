<?php

namespace App\Runner;

enum RunStatus: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    /** Stopped by an external limit (e.g. subscription quota); worth retrying later. */
    case Parked = 'parked';
}
