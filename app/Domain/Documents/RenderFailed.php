<?php

namespace App\Domain\Documents;

use RuntimeException;

/** The PDF engine failed; the caller rolls back and reports a generic error. */
class RenderFailed extends RuntimeException {}
