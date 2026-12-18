param(
    [string]$Php = (Join-Path $PSScriptRoot '../../.tools/php/php.exe'),
    [string]$Ollama = (Join-Path $env:LOCALAPPDATA 'Programs/Ollama/ollama.exe')
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$runtime = Join-Path $projectRoot '.runtime/assistant'
$chroma = Join-Path $projectRoot '.runtime/assistant-venv/Scripts/chroma.exe'
if (-not (Test-Path $Php)) { $Php = (Get-Command php -ErrorAction Stop).Source }
if (-not (Test-Path $Ollama)) { $Ollama = (Get-Command ollama -ErrorAction Stop).Source }
if (-not (Test-Path $chroma)) { throw 'Install Chroma in .runtime/assistant-venv first. See docs/assistant.md.' }
New-Item -ItemType Directory -Force -Path $runtime | Out-Null

function Start-AssistantProcess([string]$Name, [string]$Executable, [string[]]$Arguments, [int]$Port = 0) {
    if ($Port -and (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)) { return }
    $pidFile = Join-Path $runtime "$Name.json"
    if (Test-Path $pidFile) {
        $saved = Get-Content $pidFile -Raw | ConvertFrom-Json
        $running = Get-Process -Id $saved.pid -ErrorAction SilentlyContinue
        if ($running -and $running.StartTime.ToUniversalTime().ToString('o') -eq $saved.started) { return }
    }
    $process = Start-Process -FilePath $Executable -ArgumentList $Arguments -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $runtime "$Name.out.log") -RedirectStandardError (Join-Path $runtime "$Name.err.log")
    @{ pid = $process.Id; started = $process.StartTime.ToUniversalTime().ToString('o') } | ConvertTo-Json | Set-Content $pidFile
}

Start-AssistantProcess 'ollama' $Ollama @('serve') 11434
Start-AssistantProcess 'chroma' $chroma @('run', '--host', '127.0.0.1', '--port', '8100', '--path', '.runtime/chroma') 8100

foreach ($endpoint in @('http://127.0.0.1:11434/api/tags', 'http://127.0.0.1:8100/api/v2/heartbeat')) {
    $deadline = (Get-Date).AddSeconds(30)
    while ($true) {
        try {
            Invoke-RestMethod $endpoint -TimeoutSec 2 | Out-Null
            break
        } catch {
            if ((Get-Date) -gt $deadline) { throw "Assistant service did not start: $endpoint. Check .runtime/assistant logs." }
            Start-Sleep -Milliseconds 500
        }
    }
}

# Indexing large documents can take longer than ordinary email jobs. The reservation must outlive the job timeout.
$previousRetry = $env:DB_QUEUE_RETRY_AFTER
try {
    $env:DB_QUEUE_RETRY_AFTER = '1200'
    Start-AssistantProcess 'worker' $Php @('-d', 'memory_limit=512M', 'artisan', 'queue:work', '--queue=assistant', '--sleep=2', '--timeout=900')
} finally {
    $env:DB_QUEUE_RETRY_AFTER = $previousRetry
}

Write-Host 'Assistant services started. Run php artisan assistant:sync to queue approved documents.'
Write-Host 'Keep the normal website worker and scheduler running too. Logs: .runtime/assistant.'
Write-Host 'Students: http://127.0.0.1:8001/student/assistant'
