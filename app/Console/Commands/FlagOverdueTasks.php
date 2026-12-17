<?php

namespace App\Console\Commands;

use App\Services\TaskBoard;
use Illuminate\Console\Command;

/** FR-56: flag tasks past their due date and tell the assignee and leader once. No penalty is applied. */
class FlagOverdueTasks extends Command
{
    protected $signature = 'tasks:overdue';

    protected $description = 'Tell assignees and leaders about tasks that just became overdue';

    public function handle(TaskBoard $board): int
    {
        $this->info($board->sweepOverdue().' tasks newly overdue.');

        return self::SUCCESS;
    }
}
