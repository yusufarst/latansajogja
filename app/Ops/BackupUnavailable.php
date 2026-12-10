<?php

namespace App\Ops;

use RuntimeException;

/** No verified backup package could be made (the message is shown to the operator, without secrets). */
final class BackupUnavailable extends RuntimeException {}
