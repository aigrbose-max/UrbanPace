param(
    [ValidateRange(1024,65535)][int]$Port = 8088,
    [ValidateRange(1024,65535)][int]$DatabasePort = 33316,
    [string]$Php = '',
    [string]$MysqlHome = '',
    [switch]$DatabaseOnly,
    [switch]$UpgradeDemoCatalog
)

$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $PSScriptRoot
$storage = Join-Path $project 'storage'
$databaseData = Join-Path $storage 'mysql'
$public = Join-Path $project 'public'
$snapshot = Join-Path $project 'database\urbanpace_snapshot.sql'
$hasSnapshot = Test-Path -LiteralPath $snapshot -PathType Leaf
if ($hasSnapshot) {
    if (!$PSBoundParameters.ContainsKey('Port')) { $Port = 8090 }
    if (!$PSBoundParameters.ContainsKey('DatabasePort')) { $DatabasePort = 33320 }
}
$utf8 = [Text.UTF8Encoding]::new($false)
New-Item -ItemType Directory -Force -Path $storage,$databaseData | Out-Null

if (!$Php) {
    $phpInPath = Get-Command php.exe -ErrorAction SilentlyContinue | Select-Object -First 1
    $portable = Join-Path $project 'runtime\php\php.exe'
    $bundled = Join-Path (Split-Path -Parent $project) 'work\urbanpace-php83\php\php.exe'
    $Php = @($portable, $bundled, $phpInPath.Source) |
        Where-Object { $_ -and (Test-Path -LiteralPath $_) } | Select-Object -First 1
}
if (!$Php -or !(Test-Path -LiteralPath $Php)) {
    throw 'Set -Php to the full path of PHP 8.3 php.exe.'
}
$Php = (Resolve-Path -LiteralPath $Php).Path
& $Php -n -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'
if ($LASTEXITCODE -ne 0) { throw 'UrbanPace requires PHP 8.3 or newer. Use -Php to select the executable.' }
$phpExtensions = Join-Path (Split-Path -Parent $Php) 'ext'
$phpOptions = @('-n', '-d', "extension_dir=$phpExtensions", '-d', 'extension=pdo_mysql', '-d', 'extension=mbstring', '-d', 'extension=fileinfo')

if (!$MysqlHome) {
    $mysqlInPath = Get-Command mysqld.exe -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($mysqlInPath) { $MysqlHome = Split-Path -Parent (Split-Path -Parent $mysqlInPath.Source) }
    else { $MysqlHome = 'C:\OSPanel\modules\database\MySQL-8.0-Win10' }
}
$mysqld = Join-Path $MysqlHome 'bin\mysqld.exe'
$mysql = Join-Path $MysqlHome 'bin\mysql.exe'
$mysqladmin = Join-Path $MysqlHome 'bin\mysqladmin.exe'
if (!(Test-Path -LiteralPath $mysqld) -or !(Test-Path -LiteralPath $mysql) -or !(Test-Path -LiteralPath $mysqladmin)) {
    throw 'Set -MysqlHome to an installed MySQL 8.0 directory containing bin\mysqld.exe.'
}

function New-LocalSecret {
    $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $bytes = New-Object byte[] 32
        $generator.GetBytes($bytes)
        return ([BitConverter]::ToString($bytes)).Replace('-', '').ToLowerInvariant()
    } finally { $generator.Dispose() }
}

function Invoke-MysqlScript([string]$client, [string]$inputFile, [string]$database = '') {
    $arguments = "--defaults-file=`"$client`" --default-character-set=utf8mb4"
    if ($database) { $arguments += " --database=$database" }
    $errorFile = Join-Path $storage ('mysql-' + [Guid]::NewGuid().ToString('N') + '.log')
    $process = Start-Process -FilePath $mysql -ArgumentList $arguments -RedirectStandardInput $inputFile -RedirectStandardError $errorFile -WindowStyle Hidden -PassThru -Wait
    if ($process.ExitCode -ne 0) {
        if ($database) { Get-Content -LiteralPath $errorFile | Write-Host }
        throw "MySQL rejected $(Split-Path -Leaf $inputFile)."
    }
    Remove-Item -LiteralPath $errorFile -Force
}

function Test-Port([int]$candidatePort) {
    $socket = [Net.Sockets.TcpClient]::new()
    try { $socket.Connect('127.0.0.1', $candidatePort); return $true }
    catch { return $false }
    finally { $socket.Dispose() }
}

$pidFile = Join-Path $databaseData 'mysqld.pid'
$rootClient = Join-Path $storage 'mysql-admin.cnf'
$appClient = Join-Path $storage 'mysql-app.cnf'
$localConfig = Join-Path $storage 'local.php'
$configPort = Join-Path $storage 'database-port.txt'
if ((Test-Path -LiteralPath $configPort) -and [int](Get-Content -LiteralPath $configPort -Raw) -ne $DatabasePort) {
    throw 'The existing UrbanPace database uses a different local port. Use its port to preserve your data.'
}

if (!(Test-Path -LiteralPath (Join-Path $databaseData 'mysql'))) {
    & $mysqld --no-defaults --initialize-insecure "--basedir=$MysqlHome" "--datadir=$databaseData" "--log-error=$databaseData\initialize.log"
    if ($LASTEXITCODE -ne 0) { throw "MySQL initialization failed. See $databaseData\initialize.log." }
}

$mysqlProcess = $null
if (Test-Port $DatabasePort) {
    if (!(Test-Path -LiteralPath $pidFile)) { throw "Port $DatabasePort is in use. Choose another port for UrbanPace." }
    $existingId = [int](Get-Content -LiteralPath $pidFile -Raw)
    $existing = Get-CimInstance Win32_Process -Filter "ProcessId=$existingId" -ErrorAction SilentlyContinue
    if (!$existing -or $existing.Name -ne 'mysqld.exe' -or !$existing.CommandLine.Contains($databaseData)) {
        throw "Port $DatabasePort belongs to another process. Choose another UrbanPace database port."
    }
} else {
    $arguments = '--no-defaults --basedir="{0}" --datadir="{1}" --port={2} --bind-address=127.0.0.1 --mysqlx=OFF --pid-file="{3}" --log-error="{1}\server.log" --skip-log-bin' -f $MysqlHome,$databaseData,$DatabasePort,$pidFile
    $mysqlProcess = Start-Process -FilePath $mysqld -ArgumentList $arguments -WindowStyle Hidden -PassThru
    for ($attempt = 0; $attempt -lt 100 -and !(Test-Port $DatabasePort); $attempt++) {
        if ($mysqlProcess.HasExited) { throw "MySQL failed to start. See $databaseData\server.log." }
        Start-Sleep -Milliseconds 150
    }
    if (!(Test-Port $DatabasePort)) { throw 'MySQL did not open the requested local port.' }
}

if (!(Test-Path -LiteralPath $localConfig)) {
    if (Test-Path -LiteralPath $rootClient) {
        throw 'Existing MySQL administration credentials found without the app config. Restore storage/local.php from backup.'
    }
    $localAdminPassword = New-LocalSecret
    $localAppPassword = New-LocalSecret
    $emptyClient = Join-Path $storage 'mysql-bootstrap.cnf'
    $initialSql = Join-Path $storage 'mysql-bootstrap.sql'
    $hostOptions = "[client]`nhost=127.0.0.1`nport=$DatabasePort`nprotocol=tcp`n"
    [IO.File]::WriteAllText($emptyClient, "$hostOptions`nuser=root`n", $utf8)
    [IO.File]::WriteAllText($initialSql, @"
CREATE DATABASE IF NOT EXISTS urbanpace CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER IF NOT EXISTS 'urbanpace'@'127.0.0.1' IDENTIFIED BY '$localAppPassword';
ALTER USER 'urbanpace'@'127.0.0.1' IDENTIFIED BY '$localAppPassword';
GRANT SELECT, INSERT, UPDATE, DELETE ON urbanpace.* TO 'urbanpace'@'127.0.0.1';
ALTER USER 'root'@'localhost' IDENTIFIED BY '$localAdminPassword';
"@, $utf8)
    try {
        Invoke-MysqlScript $emptyClient $initialSql
        [IO.File]::WriteAllText($rootClient, "$hostOptions`nuser=root`npassword=$localAdminPassword`n", $utf8)
        [IO.File]::WriteAllText($appClient, "$hostOptions`nuser=urbanpace`npassword=$localAppPassword`n", $utf8)
        [IO.File]::WriteAllText($configPort, "$DatabasePort", $utf8)
        [IO.File]::WriteAllText($localConfig, @"
<?php
return [
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => $DatabasePort,
    'DB_NAME' => 'urbanpace',
    'DB_USER' => 'urbanpace',
    'DB_PASSWORD' => '$localAppPassword',
];
"@, $utf8)
    } finally {
        Remove-Item -LiteralPath $emptyClient,$initialSql -Force -ErrorAction SilentlyContinue
    }
}

Invoke-MysqlScript $rootClient (Join-Path $project 'database\schema.sql') 'urbanpace'
if ($hasSnapshot) {
    $hasData = & $mysql "--defaults-file=$rootClient" --batch --skip-column-names urbanpace --execute 'SELECT EXISTS (SELECT 1 FROM users) OR EXISTS (SELECT 1 FROM products) OR EXISTS (SELECT 1 FROM categories);'
    if ($LASTEXITCODE -ne 0) { throw 'Could not check the database before restoring the snapshot.' }
    if ($hasData -eq '0') {
        Invoke-MysqlScript $rootClient $snapshot 'urbanpace'
        Write-Host 'UrbanPace database snapshot imported.'
    }
}
& $Php @phpOptions (Join-Path $PSScriptRoot 'seed.php')
if ($LASTEXITCODE -ne 0) { throw 'Demo data setup failed.' }
if ($UpgradeDemoCatalog) {
    foreach ($migration in @('upgrade-catalog-v2.php', 'upgrade-catalog-v3.php', 'upgrade-catalog-v5.php')) {
        & $Php @phpOptions (Join-Path $PSScriptRoot $migration)
        if ($LASTEXITCODE -ne 0) { throw "Demo catalog upgrade failed: $migration." }
    }
}
if ($DatabaseOnly) { return }

if (Test-Port $Port) { throw "Web port $Port is already in use. Choose another -Port." }
Write-Host "UrbanPace is starting at http://127.0.0.1:$Port/"
Write-Host 'Press Ctrl+C to stop the local storefront.'
try {
    & $Php @phpOptions -d 'display_errors=0' -d 'log_errors=1' -d 'upload_max_filesize=4M' -d 'post_max_size=26M' -S "127.0.0.1:$Port" -t $public (Join-Path $PSScriptRoot 'local-router.php')
} finally {
    if ($mysqlProcess -and !$mysqlProcess.HasExited) {
        & $mysqladmin "--defaults-file=$rootClient" shutdown
    }
}
