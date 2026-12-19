<?php

namespace Tests\Feature;

use Illuminate\Foundation\Console\ServeCommand;
use Tests\TestCase;

class ServeCommandTest extends TestCase
{
    public function test_the_local_server_keeps_the_temporary_folder_that_uploads_need(): void
    {
        $this->assertContains('TEMP', ServeCommand::$passthroughVariables);
        $this->assertContains('TMP', ServeCommand::$passthroughVariables);
        $this->assertContains('PATH', ServeCommand::$passthroughVariables);
    }
}
