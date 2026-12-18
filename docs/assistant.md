# The student course assistant

Students ask questions at **Assistant** in their menu (`/student/assistant`). Answers come only from documents they are allowed to read, and each answer links to the passages it used (FR-104 to FR-115).

## What it reads

| Source | Where it comes from | Who can get answers from it |
| --- | --- | --- |
| Course materials | Professor, **Courses**, *Course materials*, with "Let the course assistant answer from this file" ticked | Students on the course roster |
| Project instructions | A published project's description, goals, milestones, team rules and rubric, plus its PDF brief | Students on that project |
| Help | The questions on the Help page | Every student |

It never reads grades, submissions, feedback, contribution counts, tasks or chat.

## Setting it up

Everything runs on this computer. Plan for 16 GB of memory.

1. Install [Ollama](https://ollama.com) and get the two models:

   ```
   ollama pull qwen3-embedding:0.6b
   ollama pull qwen3:4b-instruct
   ```

   Use the `instruct` version. Plain `qwen3:4b` writes out its reasoning before every answer, which is too slow and gets cut off.

2. Install Chroma in its own Python environment and start it:

   ```
   pip install chromadb
   chroma run --host 127.0.0.1 --port 8100 --path storage/app/private/chroma
   ```

3. PDF files are read with `pdftotext`, part of Poppler. If it isn't on the PATH, set `PDFTOTEXT_PATH` in `.env`. Word and text files need nothing extra.
4. Set `ASSISTANT_ENABLED=true` in `.env`.
5. Keep the queue worker and the scheduler running (docs/operations.md). `php artisan assistant:sync` looks for new and changed documents straight away; the scheduler does it every 15 minutes.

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

**This hasn't been run with the real models yet.** The automated tests use stand-ins for Ollama and Chroma, so they prove the rules above and not the quality of the answers.
