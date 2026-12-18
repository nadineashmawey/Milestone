# The student course assistant

Students ask questions at **Assistant** in their menu (`/student/assistant`). Answers use approved documents or the signed-in student's current course and project records, and link to their sources. The document workflow implements FR-104 to FR-115; personal course/project lists extend it with read-only database retrieval.

## What it reads

| Source | Where it comes from | Who can get answers from it |
| --- | --- | --- |
| Course materials | Professor, **Courses**, *Course materials*, with "Let the course assistant answer from this file" ticked | Students on the course roster |
| Project instructions | A published project's description, goals, milestones, team rules and rubric, plus its PDF brief | Students on that project |
| Help | The questions on the Help page | Every student |
| My enrolled courses | Current course membership with the student role | Only that signed-in student |
| My projects | The same project access scope used by the student dashboard | Only that signed-in student |

It never reads grades, submissions, feedback, contribution counts, tasks or chat.

## Questions about your account

Try “What courses am I enrolled in?”, “What projects do I have?” or “List my courses and projects”. These questions retrieve current records through fixed, access-controlled queries and give those facts to the answer model. This is structured-data RAG alongside the document RAG. The model cannot write SQL or select a different account.

Personal lists are read on each request and never stored in Chroma. The application checks the account and records again after generation and discards the answer if they changed. Empty lists are explicit evidence that the student has no matching records. Large lists include their total and at most 20 entries, with a link back to the application. Project lists include accessible current and finished projects and the student's own independent drafts. Questions about document content continue to use the vector index.

## Setting it up

Everything runs on this computer. Plan for 16 GB of memory.

1. Install [Ollama](https://ollama.com) and get the two models:

   ```
   ollama pull qwen3-embedding:0.6b
   ollama pull qwen3:4b-instruct
   ```

   Use the `instruct` version. Plain `qwen3:4b` writes out its reasoning before every answer, which is too slow and gets cut off.

2. From the project folder, install Chroma in its own Python environment:

   ```
   python -m venv .runtime/assistant-venv
   ./.runtime/assistant-venv/Scripts/python.exe -m pip install --no-cache-dir chromadb==1.5.9
   ```

3. PDF files are read with `pdftotext`, part of Poppler. If it isn't on the PATH, set `PDFTOTEXT_PATH` in `.env`. Word and text files need nothing extra.
4. Set `ASSISTANT_ENABLED=true` in `.env`.
5. Run `./scripts/start-assistant.ps1` in PowerShell. It starts Ollama, Chroma and a dedicated assistant queue worker in the background. Repeating it reuses the running services. Pass `-Php C:/xampp/php/php.exe` if PHP isn't on the PATH and you don't use the project's sibling `.tools/php` runtime. The index is saved in `.runtime/chroma`; logs are in `.runtime/assistant`.
6. Run `php artisan config:clear`, then `php artisan assistant:sync`. Keep the normal queue worker and scheduler running too (docs/operations.md). The scheduler checks for changed documents every 15 minutes. The assistant worker reads approved uploads from the `assistant` queue; the ordinary worker handles other jobs.

To start the assistant services manually instead:

```powershell
ollama serve
./.runtime/assistant-venv/Scripts/chroma.exe run --host 127.0.0.1 --port 8100 --path .runtime/chroma
```

Run each service in its own terminal (skip `ollama serve` if the Ollama app is already running). In another terminal, start indexing:

```powershell
$env:DB_QUEUE_RETRY_AFTER = '1200'
php artisan queue:work --queue=assistant --sleep=2 --timeout=900
```

The retry interval exceeds the indexing timeout so two workers do not pick up the same long-running job. Restart the assistant worker after code or configuration changes. Models, the Python environment and the vector index are local files and are not committed to GitHub.

For a public HTTPS website, run these services alongside the deployed backend or use private service addresses. Visitors do not install them. Never expose the local Ollama and Chroma ports directly to visitors.

Without Ollama and Chroma, leave `ASSISTANT_ENABLED=false`. The page then says the assistant isn't running, and the rest of Milestone works the same either way.

## How an answer is made

1. The app lists the documents this student may read now.
2. The question is embedded and Chroma returns up to five passages, only from those documents.
3. Passages from a document that changed or was withdrawn are dropped.
4. Qwen3 4B answers from the passages and cites them. An answer without a valid citation is not shown; the student is told nothing was found.
5. Permissions are checked again before the answer is displayed.

Questions and answers aren't stored or logged. Only the kind of error is written to the log.

## Evaluation (FR-114, FR-115)

`docs/assistant-evaluation` has three documents written for this test and 50 questions, 10 of which the documents can't answer.

1. Someone on the team reads the questions and puts their name in `reviewed_by`.
2. Run `php artisan assistant:evaluate` on the demonstration computer.
3. Read the answers in the results file. The command checks the expected words and the citation, which a person should confirm.

| Measure | Needed |
| --- | --- |
| Right passage in the first five | 80% of answerable questions |
| Correct, supported answers | 80% of answerable questions |
| Text from a document the student can't read | None (tests/Feature/CourseAssistantTest.php) |
| One answer on the demonstration computer | 30 seconds |

The full 50-question evaluation has not been run with the real models yet. On 18 December 2026, a local smoke test indexed the Help source and four project instruction sources using Ollama and Chroma 1.5.9. A signed-in student's question about milestone submission returned a cited Help answer through the real website endpoint. This confirms the connection and retrieval flow, not the accuracy percentage or response time for the full evaluation. The automated feature tests use stand-ins for Ollama and Chroma to check permissions, withdrawn sources, citations and failure states.
