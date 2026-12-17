<?php

namespace App\Services\OrderImport;

use RuntimeException;
use Webklex\PHPIMAP\ClientManager;

/**
 * Reads order PDFs from the mailbox. Messages are never changed, moved or marked as read.
 */
class OrderMailbox
{
    /** @return \Generator<int, array{filename: string, content: string}> */
    public function attachments(): \Generator
    {
        $config = config('order_import.mailbox');
        if (! $config['username'] || ! $config['password']) {
            throw new RuntimeException('ORDER_IMPORT_IMAP_USERNAME and ORDER_IMPORT_IMAP_PASSWORD are not set in .env.');
        }

        $client = (new ClientManager())->make([
            'host' => $config['host'],
            'port' => $config['port'],
            'encryption' => 'ssl',
            'validate_cert' => true,
            'username' => $config['username'],
            'password' => $config['password'],
            'protocol' => 'imap',
        ]);
        $client->connect();

        try {
            $folder = $client->getFolderByPath($config['folder']);
            if (! $folder) {
                throw new RuntimeException("Mail folder {$config['folder']} was not found.");
            }

            $messages = $folder->query()
                ->whereSince(now()->subDays($config['lookback_days'])->startOfDay())
                ->leaveUnread()
                ->setFetchBody(false)
                ->get();

            foreach ($messages as $message) {
                $sender = strtolower((string) ($message->getFrom()->first()?->mail ?? ''));
                if ($config['senders'] !== [] && ! in_array($sender, $config['senders'], true)) {
                    continue;
                }

                // Only mail from an allowed sender is downloaded in full.
                $message->parseBody();

                foreach ($message->getAttachments() as $attachment) {
                    $filename = self::decodeName((string) $attachment->getName());
                    $content = (string) $attachment->getContent();
                    if (preg_match($config['filename_pattern'], $filename) && str_starts_with($content, '%PDF')) {
                        yield ['filename' => $filename, 'content' => $content];
                    }
                }
            }
        } finally {
            $client->disconnect();
        }
    }

    /** Some mail programs send the file name encoded, such as "=?UTF-8?b?U2Nhbg==?=". */
    public static function decodeName(string $name): string
    {
        if (! str_contains($name, '=?')) {
            return $name;
        }

        return iconv_mime_decode($name, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: $name;
    }
}
