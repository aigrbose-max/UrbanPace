param(
    [string]$MysqlHome = 'C:\OSPanel\modules\database\MySQL-8.0-Win10',
    [string]$To = ''
)
$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $PSScriptRoot
$storage = Join-Path $project 'storage'
$client = Join-Path $storage 'mysql-app.cnf'
$dump = Join-Path $MysqlHome 'bin\mysqldump.exe'

if (!(Test-Path -LiteralPath $dump)) { throw 'Set -MysqlHome to the MySQL 8.0 directory.' }
if (!(Test-Path -LiteralPath $client)) { throw 'Launch the local database with scripts/dev.ps1 first.' }
if (!$To) {
    $archive = Join-Path $storage 'backups'
    New-Item -ItemType Directory -Force -Path $archive | Out-Null
    $To = Join-Path $archive ('urbanpace-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.sql')
}
$To = [IO.Path]::GetFullPath($To)
if (Test-Path -LiteralPath $To) { throw "Backup already exists at $To." }
$tempFile = $To + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
try {
    & $dump "--defaults-file=$client" --single-transaction --no-tablespaces --skip-lock-tables --set-gtid-purged=OFF --default-character-set=utf8mb4 "--result-file=$tempFile" urbanpace
    if ($LASTEXITCODE -ne 0) { throw 'MySQL dump failed. The backup was not saved.' }
    Move-Item -LiteralPath $tempFile -Destination $To
    Write-Output "Backup saved: $To"
} finally {
    if (Test-Path -LiteralPath $tempFile) { Remove-Item -LiteralPath $tempFile }
}
