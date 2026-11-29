param(
    [ValidateSet('edge', 'chrome')]
    [string]$Browser = 'edge',
    [int]$Port = 9222,
    [string]$SindenUrl = 'https://sinden.pasirlangu.desa.id',
    [string]$SiksUrl = 'https://siks.kemensos.go.id/dtsen-list-pemutakhiran-bps-form'
)

$ErrorActionPreference = 'Stop'

$scriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$profileDir = Join-Path $scriptRoot 'profiles\operator'

if (-not (Test-Path $profileDir)) {
    New-Item -ItemType Directory -Path $profileDir -Force | Out-Null
}

# Cek apakah port CDP sudah aktif
$portInUse = $false
try {
    $conn = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    if ($conn) { $portInUse = $true }
} catch {
    # Abaikan bila cmdlet tidak tersedia
}

if ($portInUse) {
    Write-Host "[SIKS-Bridge] Port CDP $Port sudah aktif. Gunakan jendela browser yang sudah terbuka." -ForegroundColor Yellow
    exit 0
}

$edgeCandidates = @(
    "$env:ProgramFiles(x86)\Microsoft\Edge\Application\msedge.exe",
    "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
    "$env:LocalAppData\Microsoft\Edge\Application\msedge.exe"
)

$chromeCandidates = @(
    "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
    "$env:ProgramFiles(x86)\Google\Chrome\Application\chrome.exe",
    "$env:LocalAppData\Google\Chrome\Application\chrome.exe"
)

function Find-BrowserExe($candidates) {
    foreach ($p in $candidates) {
        if ($p -and (Test-Path $p)) { return $p }
    }
    return $null
}

$exePath = $null
if ($Browser -eq 'edge') {
    $exePath = Find-BrowserExe $edgeCandidates
    if (-not $exePath) {
        $exePath = Find-BrowserExe $chromeCandidates
    }
} else {
    $exePath = Find-BrowserExe $chromeCandidates
    if (-not $exePath) {
        $exePath = Find-BrowserExe $edgeCandidates
    }
}

if (-not $exePath) {
    Write-Error "Microsoft Edge atau Google Chrome tidak ditemukan pada lokasi standar."
    exit 1
}

$argsList = @(
    "--remote-debugging-port=$Port",
    "--user-data-dir=$profileDir",
    "--no-first-run",
    "--no-default-browser-check",
    "--new-window",
    $SindenUrl,
    $SiksUrl
)

Write-Host "[SIKS-Bridge] Meluncurkan browser: $exePath" -ForegroundColor Cyan
Write-Host "[SIKS-Bridge] Profil lokal : $profileDir" -ForegroundColor Cyan
Write-Host "[SIKS-Bridge] Port CDP     : $Port" -ForegroundColor Cyan
Write-Host "[SIKS-Bridge] Silakan login manual ke SINDEN (role <= 3) dan SIKS-NG, lalu jalankan runner." -ForegroundColor Green

Start-Process -FilePath $exePath -ArgumentList $argsList
