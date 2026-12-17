<?php

return [
    // false = trial mode: orders that pass every check wait for one click on the Order Import page.
    // true  = those orders are saved straight away; anything uncertain still waits for review.
    'auto_save' => (bool) env('ORDER_IMPORT_AUTO_SAVE', false),

    'anthropic_key' => env('ANTHROPIC_API_KEY'),
    'model' => env('ORDER_IMPORT_MODEL', 'claude-opus-5-5'),

    'mailbox' => [
        'host' => env('ORDER_IMPORT_IMAP_HOST', 'imappro.zoho.eu'),
        'port' => (int) env('ORDER_IMPORT_IMAP_PORT', 993),
        'username' => env('ORDER_IMPORT_IMAP_USERNAME'),
        'password' => env('ORDER_IMPORT_IMAP_PASSWORD'),
        'folder' => env('ORDER_IMPORT_IMAP_FOLDER', 'INBOX'),
        // Comma-separated sender addresses. Empty = any sender.
        'senders' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('ORDER_IMPORT_SENDERS', '')))))),
        // Only PDF attachments whose name matches this are read.
        'filename_pattern' => '/fargerike/i',
        'lookback_days' => 4,
    ],

    'max_attempts' => 3,

    // Text found in the file name or on the order => shop location.
    'locations' => [
        'MAJORSTU' => 'MAJORSTUEN',
        'MPP 515' => 'MAJORSTUEN',
        '41782' => 'MAJORSTUEN',
        'ALNABRU' => 'ALNABRU',
    ],

    // How each document is recorded.
    // 'return' => true: every quantity is saved as minus.
    'document_types' => [
        'mpp_delivery_note' => ['type' => 'MalProff MPP', 'payment' => 'Invoice'],   // PAKKSEDDEL
        'mpp_return_note' => ['type' => 'MalProff MPP', 'payment' => 'Invoice', 'return' => true], // RETURSEDDEL
        'mpp_cash_note' => ['type' => 'MalProff MPP', 'payment' => 'Cash/Card'],     // KONTANTSEDDEL
        'fargerike_order' => ['type' => 'FARGERIKE', 'payment' => 'Cash/Card'],      // Ordrebekreftelse
        'fargerike_receipt' => ['type' => 'FARGERIKE', 'payment' => 'Cash/Card'],    // Kvittering
    ],
];
