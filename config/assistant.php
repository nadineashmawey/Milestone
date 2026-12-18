<?php

// The student course assistant (FR-104 to FR-115). Everything runs on this computer: Ollama for the two models and
// Chroma for the search index. Nothing is ever sent to an outside service. Setup: docs/assistant.md.

return [
    'enabled' => (bool) env('ASSISTANT_ENABLED', false),

    'ollama_url' => rtrim((string) env('OLLAMA_URL', 'http://127.0.0.1:11434'), '/'),
    'embedding_model' => env('ASSISTANT_EMBEDDING_MODEL', 'qwen3-embedding:0.6b'),
    // The version that answers directly. Plain qwen3:4b always writes out its reasoning first, which is too slow here.
    'answer_model' => env('ASSISTANT_ANSWER_MODEL', 'qwen3:4b-instruct'),

    'chroma_url' => rtrim((string) env('CHROMA_URL', 'http://127.0.0.1:8100'), '/'),
    'collection' => env('ASSISTANT_COLLECTION', 'milestone_sources'),

    // At most five passages per question (FR-114). A cosine distance above the limit is too far off to be evidence.
    'passages' => 5,
    'max_distance' => (float) env('ASSISTANT_MAX_DISTANCE', 0.65),

    // Answers should take under 30 seconds (FR-115). After this many seconds the student gets an error instead of waiting.
    'timeout' => (int) env('ASSISTANT_TIMEOUT', 60),

    // Reads the text of PDF files. Part of Poppler; the full path when it isn't on the PATH.
    'pdftotext' => env('PDFTOTEXT_PATH', 'pdftotext'),
];
