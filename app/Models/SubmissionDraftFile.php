<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/** FR-76: an uploaded deliverable waiting for the leader to confirm, stored as bytes in the database. */
#[Fillable(['submission_draft_id', 'label', 'name', 'mime', 'size', 'sha256', 'content'])]
#[Hidden(['content'])]
class SubmissionDraftFile extends Model
{
}
