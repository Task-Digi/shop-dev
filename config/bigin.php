<?php

return [
    'client_id' => env('BIGIN_CLIENT_ID'),
    'client_secret' => env('BIGIN_CLIENT_SECRET'),
    'refresh_token' => env('BIGIN_REFRESH_TOKEN'),
    'accounts_domain' => env('BIGIN_ACCOUNTS_DOMAIN', 'https://accounts.zoho.eu'),
    'api_domain' => env('BIGIN_API_DOMAIN', 'https://www.zohoapis.eu'),
];
