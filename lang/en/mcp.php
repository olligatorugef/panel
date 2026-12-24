<?php

return [
    'authorize' => [
        'title' => 'Connect :client',
        'subtitle' => ':client wants to use the panel as :user through MCP.',
        'permissions' => 'It can only do what your account can do, and nothing more.',
        'activity' => 'Everything it does is shown as "via MCP" in the activity log.',
        'revoke' => 'You can disconnect it at any time from your profile, in the API Keys tab.',
        'redirect' => 'You will be sent back to :host.',
        'approve' => 'Allow',
        'deny' => 'Cancel',
    ],
    'connections' => [
        'title' => 'MCP Connections',
        'description' => 'AI assistants you connected with OAuth. Disconnecting one signs it out right away.',
        'none' => 'No MCP Connections',
        'connected' => 'Connected :date',
        'revoke' => 'Disconnect',
    ],
];
