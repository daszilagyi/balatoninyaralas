<?php

namespace App\Mcp;

use RuntimeException;

/**
 * Emberi nyelvű (magyar) hiba, amely változatlanul megy vissza Claude-nak.
 */
class McpError extends RuntimeException {}
