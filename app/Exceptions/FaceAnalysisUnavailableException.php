<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The AI service could not be reached or returned an unusable response.
 * Processing should be retried later.
 */
class FaceAnalysisUnavailableException extends RuntimeException {}
