<?php

namespace App\Services\Analysis;

use RuntimeException;

/**
 * The project cannot be analysed yet. The message is safe to show to the user.
 */
class AnalysisInputException extends RuntimeException {}
