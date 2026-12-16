<?php

namespace App\Console\Commands;

use App\Models\OrderImportFile;
use App\Services\OrderImport\OrderImportService;
use App\Services\OrderImport\OrderMailbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ImportOrders extends Command
{
    protected $signature = 'orders:import
        {file?* : PDF files to read instead of the mailbox}
        {--location= : ALNABRU or MAJORSTUEN, when the file name does not say}
        {--customers= : Customer CSV to import first}';

    protected $description = 'Read shop order PDFs from the mailbox (or given files) and prepare them for import';

    public function handle(OrderImportService $service, OrderMailbox $mailbox): int
    {
        $location = $this->option('location') ? strtoupper($this->option('location')) : null;
        if ($location && ! in_array($location, ['ALNABRU', 'MAJORSTUEN'], true)) {
            $this->error('--location must be ALNABRU or MAJORSTUEN.');

            return self::INVALID;
        }

        $paths = array_filter([$this->option('customers'), ...$this->argument('file')]);
        foreach ($paths as $path) {
            if (! is_file($path)) {
                $this->error("File not found: {$path}");

                return self::INVALID;
            }
        }

        $failed = false;
        try {
            if ($this->option('customers')) {
                $result = $service->importCustomers(file_get_contents($this->option('customers')));
                $this->info("Customers: {$result['created']} created, {$result['named']} given their real name, {$result['unchanged']} unchanged, {$result['skipped']} skipped.");
            }

            $documents = $this->argument('file') !== []
                ? array_map(fn (string $path): array => ['filename' => basename($path), 'content' => file_get_contents($path)], $this->argument('file'))
                : $mailbox->attachments();

            $found = 0;
            foreach ($documents as $document) {
                $found++;
                $file = $service->receive(
                    $document['content'],
                    $document['filename'],
                    $this->argument('file') !== [] ? 'upload' : 'email',
                    $location,
                );
                $failed = $this->report($document['filename'], $file) || $failed;
            }
            if ($found === 0) {
                $this->line('No order PDFs found in the mailbox.');
            }
        } catch (\Throwable $exception) {
            Log::error('orders:import stopped', ['exception' => $exception]);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Returns true when the file failed. */
    private function report(string $filename, ?OrderImportFile $file): bool
    {
        if (! $file) {
            $this->line("{$filename}: already handled.");

            return false;
        }
        if ($file->status === 'failed') {
            $this->error("{$filename}: {$file->error}");

            return true;
        }

        $counts = $file->orders()->pluck('status')->countBy();
        $this->info(sprintf(
            '%s: %d saved, %d ready, %d need review.',
            $filename,
            $counts->get('imported', 0),
            $counts->get('ready', 0),
            $counts->get('review', 0),
        ));
        foreach ($file->notes ?? [] as $note) {
            $this->warn("  {$note}");
        }

        return false;
    }
}
