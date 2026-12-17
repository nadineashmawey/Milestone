# Submissions and reviews

`/professor/submissions` is the authenticated, database-backed review queue. Filter by status, team or milestone; open a submission to download protected files, inspect versions, save a review draft, post feedback, request resubmission, approve or finalize a grade. Finalized grades are locked. Stale reviews are rejected.

The student leader upload integration is `/student/milestone-submissions`. Files are validated and stored as protected MariaDB binary records. Every successful upload creates a new version; a failed transaction preserves the previous one.

See [Phase II backend notes](phase2-nadine.md) for grading rules, TA permissions and requirement-to-test mapping.
