# BLACK & WHITE — isolated owner test server (never touches black_white or .env)
# Usage:  powershell -ExecutionPolicy Bypass -File scripts\isolated-server.ps1 [-Port 9000]
param([int]$Port = 9000)

$root = Split-Path -Parent $PSScriptRoot
$storage = Join-Path $root 'storage_isolated_cu03'
foreach ($d in 'app\private\backups', 'app\public', 'framework\cache\data', 'framework\sessions', 'framework\views', 'logs') {
    New-Item -ItemType Directory -Force -Path (Join-Path $storage $d) | Out-Null
}

$env:DB_DATABASE = 'black_white_cu03_isolated_20261231'
$env:LARAVEL_STORAGE_PATH = $storage
$env:BACKUP_STORAGE_PATH = Join-Path $storage 'app\private\backups'
$env:TELEGRAM_ENABLED = 'false'
$env:MAIL_MAILER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:SESSION_COOKIE = 'bw-isolated-session'
$env:APP_URL = "http://127.0.0.1:$Port"

Set-Location (Join-Path $root 'public')
Write-Host "Isolated DB: $env:DB_DATABASE | storage: $storage | http://127.0.0.1:$Port"
& C:\xampp\php\php.exe -S "127.0.0.1:$Port" (Join-Path $root 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php')
