param([int]$Port = 33317, [switch]$Cu04Only, [switch]$BrowserOnly, [string]$Filter = '')
$ErrorActionPreference = 'Stop'
$bin = 'C:\xampp\mysql\bin'
$root = Split-Path -Parent $PSScriptRoot
$data = Join-Path $env:TEMP ('bw-cu04-mariadb-' + [guid]::NewGuid().ToString('N'))
$process = $null
$webProcess = $null
$listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, $Port)
try {
    $listener.Start()
} finally {
    $listener.Stop()
}
New-Item -ItemType Directory -Path $data | Out-Null
try {
    & "$bin\mysql_install_db.exe" "--datadir=$data" --silent
    if ($LASTEXITCODE -ne 0) { throw 'MariaDB initialization failed.' }
    $process = Start-Process -FilePath "$bin\mysqld.exe" -WindowStyle Hidden -PassThru -ArgumentList @(
        '--no-defaults', "--basedir=C:\xampp\mysql", "--datadir=`"$data`"",
        "--port=$Port", '--bind-address=127.0.0.1', '--skip-log-bin', '--console'
    ) -RedirectStandardOutput (Join-Path $data 'server-out.log') -RedirectStandardError (Join-Path $data 'server-error.log')
    $ready = $false
    for ($i = 0; $i -lt 60; $i++) {
        Start-Sleep -Seconds 1
        $identity = & "$bin\mysql.exe" --protocol=tcp -h 127.0.0.1 "-P$Port" -u root --raw -N -e 'SELECT @@datadir, @@port, VERSION()' 2>$null
        if ($LASTEXITCODE -eq 0) { $ready = $true; break }
        if ($process.HasExited) { break }
    }
    $actualDir = if ($ready) { ($identity -split "`t")[0].Replace('/', '\').TrimEnd('\') } else { '' }
    $expectedDir = [IO.Path]::GetFullPath($data).TrimEnd('\')
    if (! $ready -or ! $actualDir.Equals($expectedDir, [StringComparison]::OrdinalIgnoreCase)) {
        Write-Output "Ready=$ready Identity=$identity ProcessExited=$($process.HasExited)"
        Get-Content (Join-Path $data 'server-error.log'), (Join-Path $data 'server-out.log') -ErrorAction SilentlyContinue
        throw "Isolated server identity could not be verified. Logs: $data"
    }
    Write-Output "Verified isolated server: $identity"
    & "$bin\mysql.exe" --protocol=tcp -h 127.0.0.1 "-P$Port" -u root -e 'CREATE DATABASE black_white_concurrency CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE black_white_backup_src CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE black_white_backup_target CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
    if ($LASTEXITCODE -ne 0) { throw 'Test database creation failed.' }
    if ($BrowserOnly) {
        $env:APP_ENV = 'testing'
        $env:DB_CONNECTION = 'mysql'
        $env:DB_URL = ''
        $env:DB_HOST = '127.0.0.1'
        $env:DB_PORT = [string]$Port
        $env:DB_DATABASE = 'black_white_concurrency'
        $env:DB_USERNAME = 'root'
        $env:DB_PASSWORD = '(empty)'
        $env:SESSION_DRIVER = 'file'
        $env:CACHE_STORE = 'array'
        $env:QUEUE_CONNECTION = 'sync'
        $env:TELEGRAM_ENABLED = 'false'
        Set-Location $root
        & php artisan migrate --force
        if ($LASTEXITCODE -ne 0) { throw 'Isolated migrations failed.' }
        $env:CU04_BROWSER_PASSWORD = 'Cu04#' + [guid]::NewGuid().ToString('N') + 'A1'
        $seedScript = Join-Path $data 'seed-browser-owner.php'
        @'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'black_white_concurrency') {
    throw new RuntimeException('Browser seed requires the isolated database.');
}
App\Models\User::forceCreate([
    'name' => 'CU04 Preview Owner', 'username' => 'cu04_preview',
    'email' => 'cu04-preview@example.test', 'password' => Illuminate\Support\Facades\Hash::make(getenv('CU04_BROWSER_PASSWORD')),
    'account_type' => 'owner', 'active' => true, 'must_change_password' => false,
]);
$brand = App\Models\Brand::forceCreate([
    'internal_code' => 'CU04-PREVIEW-BRAND', 'name_ar' => 'علامة تجريبية',
    'name_en' => 'Preview Brand', 'name_he' => 'מותג תצוגה',
    'slug_ar' => 'cu04-preview-brand-ar', 'slug_en' => 'cu04-preview-brand-en',
    'slug_he' => 'cu04-preview-brand-he', 'is_visible' => true,
]);
foreach (['perfume', 'bakhoor', 'gift_box'] as $index => $type) {
    $product = App\Models\Product::forceCreate([
        'internal_code' => 'CU04-PREVIEW-'.strtoupper($type), 'brand_id' => $brand->id,
        'product_type' => $type, 'name_ar' => 'منتج تجريبي '.($index + 1),
        'name_en' => 'Preview product '.($index + 1), 'name_he' => 'מוצר תצוגה '.($index + 1),
        'slug_ar' => 'cu04-preview-'.$type.'-ar', 'slug_en' => 'cu04-preview-'.$type.'-en',
        'slug_he' => 'cu04-preview-'.$type.'-he',
        'publication_status' => 'published', 'published_at' => now(),
        'allow_sold_out_page' => true,
    ]);
    App\Models\ProductVariant::forceCreate([
        'product_id' => $product->id, 'sku' => 'CU04-PREVIEW-'.strtoupper($type).'-ONE',
        'label_ar' => 'حجم تجريبي', 'label_en' => 'Preview size', 'label_he' => 'גודל תצוגה',
        'retail_price_agorot' => 10000 + $index * 1000,
        'wholesale_price_agorot' => 8000 + $index * 1000,
        'stock_quantity' => 5, 'is_active' => true,
    ]);
}
'@ | Set-Content -LiteralPath $seedScript -Encoding utf8
        & php $seedScript
        if ($LASTEXITCODE -ne 0) { throw 'Isolated browser account creation failed.' }
        $webProcess = Start-Process -FilePath 'C:\xampp\php\php.exe' -WindowStyle Hidden -PassThru -WorkingDirectory (Join-Path $root 'public') -ArgumentList @(
            '-S', '127.0.0.1:9031'
        ) -RedirectStandardOutput (Join-Path $data 'web-out.log') -RedirectStandardError (Join-Path $data 'web-error.log')
        Start-Sleep -Seconds 3
        try {
            $warm = Invoke-WebRequest -Uri 'http://127.0.0.1:9031/?lang=en' -UseBasicParsing -TimeoutSec 90
            if ($warm.Content -notmatch '<html|<!DOCTYPE') {
                Write-Output $warm.Content.Substring(0, [Math]::Min(800, $warm.Content.Length))
                throw 'Preview did not return an HTML document.'
            }
            Write-Output "Preview title/snippet: $($warm.Content.Substring(0, [Math]::Min(300, $warm.Content.Length)))"
            Write-Output "Preview HTTP status: $($warm.StatusCode)"
        } catch {
            Get-Content (Join-Path $data 'web-error.log'), (Join-Path $data 'web-out.log') -ErrorAction SilentlyContinue | Select-Object -Last 30
            throw
        }
        & node scripts/cu04-browser-check.mjs 'http://127.0.0.1:9031'
        Remove-Item Env:CU04_BROWSER_PASSWORD -ErrorAction SilentlyContinue
        if ($LASTEXITCODE -ne 0) {
            Get-Content (Join-Path $data 'web-error.log'), (Join-Path $data 'web-out.log') -ErrorAction SilentlyContinue | Select-Object -Last 30
            throw 'Browser check failed.'
        }
        return
    }
    if ($Port -ne 33317) { throw 'phpunit.mysql.xml requires port 33317.' }
    $bootstrap = Join-Path $env:TEMP 'bw-cu04-bootstrap.php'
    Set-Content -LiteralPath $bootstrap -Value '<?php require getcwd()."/vendor/autoload.php";' -Encoding ascii
    Set-Location $root
    $env:TELEGRAM_ENABLED = 'false'
    $env:TELEGRAM_BOT_TOKEN = ''
    $env:TELEGRAM_SALES_CHAT_ID = ''
    if ($Filter) {
        & php vendor/phpunit/phpunit/phpunit --configuration phpunit.mysql.xml --bootstrap $bootstrap --no-progress --filter $Filter tests/Integration/ConcurrencyIntegrationTest.php
    } elseif ($Cu04Only) {
        & php vendor/phpunit/phpunit/phpunit --configuration phpunit.mysql.xml --bootstrap $bootstrap --no-progress tests/Integration/Cu04HomepageSectionsMysqlTest.php
    } else {
        & php vendor/phpunit/phpunit/phpunit --configuration phpunit.mysql.xml --bootstrap $bootstrap --no-progress
    }
    if ($LASTEXITCODE -ne 0) { throw 'MariaDB integration tests failed.' }
} finally {
    if ($webProcess -and ! $webProcess.HasExited) { Stop-Process -Id $webProcess.Id }
    if ($process -and ! $process.HasExited) {
        & "$bin\mysqladmin.exe" --protocol=tcp -h 127.0.0.1 "-P$Port" -u root shutdown 2>$null
        if (! $process.WaitForExit(5000)) { Stop-Process -Id $process.Id }
    }
    Write-Output "Isolated database files retained at $data"
}
