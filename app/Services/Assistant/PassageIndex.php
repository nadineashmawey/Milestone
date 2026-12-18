<?php

namespace App\Services\Assistant;

use App\Models\AssistantSource;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The local search index (FR-108): passages are embedded by Ollama and kept in Chroma with their source, revision,
 * course and project. It finds passages; it never decides who may read them (AssistantSource::visibleTo does).
 */
class PassageIndex
{
    private const LENGTH = 900;

    private const BATCH = 16;

    private ?string $collectionId = null;

    public function __construct(private ?string $collection = null)
    {
    }

    /** Replaces everything kept for this source with the text's current passages. */
    public function store(AssistantSource $source): void
    {
        $passages = self::passages((string) $source->text);
        $vectors = [];
        foreach (array_chunk($passages, self::BATCH) as $batch) {
            array_push($vectors, ...$this->embed(array_column($batch, 'text')));
        }
        $this->remove($source->id);
        foreach (array_chunk(array_keys($passages), 100) as $keys) {
            $this->chroma('upsert', [
                'ids' => array_map(fn ($key) => $source->id.'-'.substr($source->revision, 0, 12).'-'.$key, $keys),
                'embeddings' => array_map(fn ($key) => $vectors[$key], $keys),
                'documents' => array_map(fn ($key) => $passages[$key]['text'], $keys),
                'metadatas' => array_map(fn ($key) => [
                    'source_id' => $source->id, 'revision' => $source->revision, 'kind' => $source->kind,
                    'course_id' => $source->course_id ?? 0, 'project_id' => $source->project_id ?? 0, 'label' => $passages[$key]['label'],
                ], $keys),
            ]);
        }
    }

    public function remove(int $sourceId): void
    {
        $this->chroma('delete', ['where' => ['source_id' => ['$eq' => $sourceId]]]);
    }

    /**
     * The closest passages, only from the given sources.
     *
     * @param  list<int>  $sourceIds
     * @return list<array{source_id: int, revision: string, label: string, text: string, distance: float}>
     */
    public function search(string $question, array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }
        // Qwen3 Embedding expects questions, but not documents, to carry an instruction.
        $vector = $this->embed(["Instruct: Given a student's question, retrieve course passages that answer it\nQuery: ".$question])[0];
        $found = $this->chroma('query', [
            'query_embeddings' => [$vector], 'n_results' => config('assistant.passages'),
            'where' => ['source_id' => ['$in' => array_values($sourceIds)]], 'include' => ['documents', 'metadatas', 'distances'],
        ]);
        $passages = [];
        foreach ($found['documents'][0] ?? [] as $index => $text) {
            $about = $found['metadatas'][0][$index];
            $passages[] = ['source_id' => (int) $about['source_id'], 'revision' => (string) $about['revision'], 'label' => (string) $about['label'],
                'text' => (string) $text, 'distance' => (float) $found['distances'][0][$index]];
        }

        return array_values(array_filter($passages, fn ($passage) => $passage['distance'] <= config('assistant.max_distance')));
    }

    /**
     * Splits a text at paragraphs into passages of about 900 characters, each with a place a person can find.
     *
     * @return list<array{label: string, text: string}>
     */
    public static function passages(string $text): array
    {
        $pages = explode("\f", $text);
        $passages = [];
        foreach ($pages as $number => $page) {
            $current = '';
            $flush = function () use (&$current, &$passages, $pages, $number) {
                if (trim($current) !== '') {
                    $passages[] = ['label' => count($pages) > 1 ? 'Page '.($number + 1) : 'Part '.(count($passages) + 1), 'text' => trim($current)];
                }
                $current = '';
            };
            foreach (preg_split('/\n\s*\n/', $page) as $paragraph) {
                foreach (self::pieces(trim($paragraph)) as $piece) {
                    if (mb_strlen($current) + mb_strlen($piece) > self::LENGTH) {
                        $flush();
                    }
                    $current .= ($current === '' ? '' : "\n").$piece;
                }
            }
            $flush();
        }

        return $passages;
    }

    /** @return list<string> a long paragraph cut between sentences, or between words when a sentence is too long */
    private static function pieces(string $paragraph): array
    {
        if (mb_strlen($paragraph) <= self::LENGTH) {
            return $paragraph === '' ? [] : [$paragraph];
        }
        $pieces = [];
        foreach (preg_split('/(?<=[.!?؟])\s+/u', $paragraph) as $sentence) {
            array_push($pieces, ...explode("\n", mb_strlen($sentence) > self::LENGTH ? wordwrap($sentence, self::LENGTH, "\n", true) : strtr($sentence, "\n", ' ')));
        }

        return array_map(fn ($piece) => mb_scrub($piece), $pieces);
    }

    /**
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    private function embed(array $texts): array
    {
        $vectors = Http::connectTimeout(3)->timeout(config('assistant.timeout'))
            ->post(config('assistant.ollama_url').'/api/embed', ['model' => config('assistant.embedding_model'), 'input' => $texts])->throw()->json('embeddings');
        if (! is_array($vectors) || count($vectors) !== count($texts)) {
            throw new RuntimeException('The embedding model gave an unexpected answer.');
        }

        return $vectors;
    }

    private function chroma(string $action, array $body): array
    {
        $this->collectionId ??= (string) $this->request()->post('/collections', [
            'name' => $this->collection ?? config('assistant.collection'), 'get_or_create' => true, 'configuration' => ['hnsw' => ['space' => 'cosine']],
        ])->throw()->json('id');

        return $this->request()->post('/collections/'.$this->collectionId.'/'.$action, $body)->throw()->json() ?? [];
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(config('assistant.chroma_url').'/api/v2/tenants/default_tenant/databases/default_database')->acceptJson()->connectTimeout(3)->timeout(30);
    }
}
