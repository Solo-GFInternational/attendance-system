<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A kiosk action that is not allowed right now, e.g. signing in twice.
 * The message is shown to the employee as it is.
 */
class AttendanceActionException extends RuntimeException
{
}
