<?php

/*
| Claude-nak szóló MCP szerver (laravel/mcp). Az OAuth-ot a Passport adja; a dinamikus
| kliensregisztráció csak ezekre a visszatérési címekre engedélyezett (claude.ai
| connector; helyi teszteléshez a localhost külön engedélyezett).
*/

return [

    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
        'http://localhost',
    ],

    'custom_schemes' => [],

    'authorization_server' => null,

    'tool_search' => [
        'max_tool_calls' => 10,
        'max_output_bytes' => 65_536,
    ],

    'clients' => [],

];
