<?php

return [
    'password' => env('EDITOR_PASSWORD', '12345'),
    'frontend_devs' => env('EDITOR_FRONTENDERS', ''), // 'frontend-dev-1,frontend-dev-2'
    'backend_devs' => env('EDITOR_BACKENDERS', ''), // 'dev-1,dev-2'
    'owners' => env('EDITOR_OWNERS', 'dev-owner'), // 'owner1, owner2'
    'mcp' => (bool) env('EDITOR_MCP', true), // endpoint POST /laradev/mcp
    'mcp_docs' => env('EDITOR_MCP_DOCS', 'DOCS'), // folder catatan/rules project utk tool docs_read/docs_write
];