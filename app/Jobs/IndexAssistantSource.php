<?php

namespace App\Jobs;

use App\Models\AssistantSource;
use App\Services\Assistant\PassageIndex;
use App\Services\Assistant\TextExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;
use Throwable;

/**
 * Reads one document into the search index, or takes it out when it's gone or no longer approved (FR-108, FR-113).
 * Running it twice gives the same result, so retries are safe.
 */
class IndexAssistantSource implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public int $timeout = 900;

    public int $uniqueFor = 3600;

    public function __construct(public int $sourceId)
    {
        $this->onQueue('assistant');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->sourceId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 300, 1800];
    }

    public function handle(PassageIndex $index, TextExtractor $extractor): void
    {
        $source = AssistantSource::find($this->sourceId);
        if (! $source || ! $source->approved_at) {
            $index->remove($this->sourceId);

            return;
        }
        $revision = $source->revision;
        if ($source->content !== null && $source->text === null) {
            try {
                $source->update(['text' => $extractor->read($source->content, (string) $source->file_name)]);
            } catch (RuntimeException $exception) {
                // The file itself is the problem, so trying again won't help.
                AssistantSource::whereKey($source->id)->where('revision', $revision)->update(['state' => 'failed', 'failure' => $exception->getMessage()]);

                return;
            }
        }
        try {
            $index->store($source);
        } catch (Throwable $exception) {
            AssistantSource::whereKey($source->id)->update(['failure' => 'The assistant’s local service isn’t running. We’ll try again.']);
            // Without the original message, which can quote the document.
            throw new RuntimeException('Indexing assistant source '.$source->id.' failed ('.class_basename($exception).').');
        }
        AssistantSource::whereKey($source->id)->where('revision', $revision)
            ->update(['state' => 'ready', 'failure' => null, 'indexed_revision' => $revision, 'indexed_at' => now()]);
    }

    public function failed(): void
    {
        AssistantSource::whereKey($this->sourceId)->where('state', 'pending')->update(['state' => 'failed']);
    }
}
