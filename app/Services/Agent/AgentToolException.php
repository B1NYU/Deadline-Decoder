<?php

namespace App\Services\Agent;

use RuntimeException;

/**
 * A tool call was refused. The message is written for the agent, so it can correct itself.
 */
class AgentToolException extends RuntimeException {}
