param(
    [string]$Php = (Join-Path $PSScriptRoot '../../.tools/php/php.exe'),
    [string]$Python = 'python',
    [string]$Mailpit = (Join-Path $PSScriptRoot '../../.tools/mailpit/mailpit.exe'),
    [int]$Port = 8001
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$runtime = Join-Path $projectRoot '.runtime/phase2'
New-Item -ItemType Directory -Force -Path $runtime | Out-Null

function Start-LocalService([string]$Name, [string]$Executable, [string[]]$Arguments, [int]$ListenPort = 0) {
    if ($ListenPort -and (Get-NetTCPConnection -LocalPort $ListenPort -State Listen -ErrorAction SilentlyContinue)) {
        Write-Host "$Name already has a listener on port $ListenPort."
        return
    }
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

$riskToken = Get-Content (Join-Path $projectRoot '.env') | Where-Object { $_ -match '^RISK_API_TOKEN=' } | Select-Object -First 1
if (-not $riskToken -or -not $riskToken.Substring(15).Trim()) {
    throw 'Set RISK_API_TOKEN in .env before starting the local risk service.'
}
$previousToken = $env:RISK_API_TOKEN
try {
    $env:RISK_API_TOKEN = $riskToken.Substring(15).Trim().Trim('"')
    Start-LocalService 'mailpit' $Mailpit @('--listen', '127.0.0.1:8025', '--smtp', '127.0.0.1:1025', '--disable-version-check') 8025
    Start-LocalService 'risk' $Python @('risk_service/server.py') 8765
    Start-LocalService 'web' $Php @('-d', 'memory_limit=512M', '-d', 'upload_max_filesize=25M', '-d', 'post_max_size=270M', 'artisan', 'serve', '--host=127.0.0.1', "--port=$Port") $Port
    Start-LocalService 'queue' $Php @('-d', 'memory_limit=512M', 'artisan', 'queue:work', '--sleep=1', '--tries=5', '--timeout=120')
    Start-LocalService 'scheduler' $Php @('artisan', 'schedule:work')
} finally {
    $env:RISK_API_TOKEN = $previousToken
}

Write-Host "Milestone: http://127.0.0.1:$Port/sign-in"
Write-Host 'Test email inbox: http://127.0.0.1:8025'
Write-Host 'MySQL must be running. Logs are in .runtime/phase2.'
