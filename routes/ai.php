<?php

use App\Mcp\Servers\LandingServer;
use Laravel\Mcp\Facades\Mcp;

/*
| Claude-nak szóló MCP szerver. Hitelesítés: OAuth 2.1 (Passport), a felhasználó a
| saját admin-fiókjával lép be; az eszközök az ő nevében dolgoznak (App\Mcp\Tools\McpTool
| ellenőrzi az ADMIN_EMAILS kaput is).
*/

Mcp::oauthRoutes();

Mcp::web('/mcp', LandingServer::class)
    ->middleware(['auth:api', 'throttle:mcp']);
