<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['project_id', 'from_professor_id', 'to_professor_id', 'transferred_by', 'reason'])]
class ProjectOwnershipTransfer extends Model {}
