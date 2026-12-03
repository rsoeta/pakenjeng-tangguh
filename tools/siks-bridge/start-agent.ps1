param(
    [ValidateSet('edge', 'chrome')]
    [string]$Browser = 'edge',
    [int]$Port = 9222,
    [string]$SindenUrl = 'https://sinden.pasirlangu.desa.id/pembaruan-keluarga/submitted',
    [string]$SiksUrl = 'https://siks.kemensos.go.id/dtsen-list-pemutakhiran-bps-form'
)

$ErrorActionPreference = 'Stop'
$scriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path

# Pastikan browser khusus operator (port CDP 9222) sudah berjalan
& (Join-Path $scriptRoot 'start-browser.ps1') -Browser $Browser -Port $Port -SindenUrl $SindenUrl -SiksUrl $SiksUrl

Write-Host "[SIKS-Bridge] Menjalankan Local Bridge Agent (127.0.0.1:47822)..." -ForegroundColor Cyan
Set-Location $scriptRoot
node src/localAgent.js
