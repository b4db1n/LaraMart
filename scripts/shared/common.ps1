# LaraMart Ortak Windows PowerShell Kutuphanesi (PowerShell 5.1+ uyumlu)
# Renkli cikti, gizlilik korumali loglama, insanca hata mesajlari, onay, kilit ve manifest.

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

[Console]::OutputEncoding = [System.Text.UTF8Encoding]::new($false)
$OutputEncoding = [System.Text.UTF8Encoding]::new($false)

$script:AppVersion = '1.0.0'
$script:ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$script:LogDir = Join-Path $script:ProjectRoot 'logs'
$script:LogFile = Join-Path $script:LogDir 'last-run.log'
$script:ManifestFile = Join-Path $script:ProjectRoot '.install-manifest.json'
$script:LockFile = Join-Path $script:ProjectRoot '.laramart.lock'
$script:NoColor = [bool]($env:NO_COLOR -or $env:LARAMART_PLAIN)
$script:QuietMode = $false

# Gizli ve kisisel bilgileri maskeleyip logs/last-run.log dosyasina yazar
function Write-SafeLog {
    param([Parameter(Mandatory)][string]$Message)

    if (-not (Test-Path $script:LogDir)) {
        New-Item -ItemType Directory -Path $script:LogDir -Force | Out-Null
    }

    if (Test-Path $script:LogFile) {
        $len = (Get-Item $script:LogFile).Length
        if ($len -gt 1048576) {
            Move-Item -Path $script:LogFile -Destination "$($script:LogFile).old" -Force
        }
    }

    $masked = $Message
    if ($env:USERPROFILE) { $masked = $masked.Replace($env:USERPROFILE, '[EV_DIZINI]') }
    if ($env:USERNAME) { $masked = $masked.Replace($env:USERNAME, '[KULLANICI]') }
    if ($env:COMPUTERNAME) { $masked = $masked.Replace($env:COMPUTERNAME, '[BILGISAYAR]') }
    $masked = [regex]::Replace($masked, '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}', '[EPOSTA]')
    $masked = [regex]::Replace($masked, '\b\d{1,3}(\.\d{1,3}){3}\b', '[IP_ADRESI]')
    $masked = [regex]::Replace($masked, '(?i)(APP_KEY|PASSWORD|SECRET|TOKEN|API_KEY)=[^\s]+', '$1=[GIZLENDI]')

    Add-Content -Path $script:LogFile -Value $masked -Encoding UTF8
}

# Log oturum basligini yazar
function Initialize-SafeLog {
    $osCaption = [System.Environment]::OSVersion.VersionString
    $arch = $env:PROCESSOR_ARCHITECTURE
    Write-SafeLog "=== LaraMart v$($script:AppVersion) | $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') | OS: $osCaption ($arch) ==="
}

# Bolum basligi yazdirir
function Write-SectionHeader {
    param([Parameter(Mandatory)][string]$Title)
    Write-SafeLog "--- $Title ---"
    if ($script:QuietMode) { return }
    Write-Host ''
    if ($script:NoColor) {
        Write-Host '============================================================'
        Write-Host "  $Title"
        Write-Host '============================================================'
    } else {
        Write-Host '============================================================' -ForegroundColor Cyan
        Write-Host "  $Title" -ForegroundColor Cyan
        Write-Host '============================================================' -ForegroundColor Cyan
    }
    Write-Host ''
}

# Basari mesaji yazdirir
function Write-Ok {
    param([Parameter(Mandatory)][string]$Text)
    Write-SafeLog "[TAMAM] $Text"
    if ($script:QuietMode) { return }
    if ($script:NoColor) {
        Write-Host "[TAMAM] $Text"
    } else {
        Write-Host ([char]0x2714 + " $Text") -ForegroundColor Green
    }
}

# Uyari mesaji yazdirir
function Write-Warn {
    param([Parameter(Mandatory)][string]$Text)
    Write-SafeLog "[UYARI] $Text"
    if ($script:NoColor) {
        Write-Host "[UYARI] $Text"
    } else {
        Write-Host ([char]0x26A0 + " $Text") -ForegroundColor Yellow
    }
}

# Bilgi mesaji yazdirir
function Write-Info {
    param([Parameter(Mandatory)][string]$Text)
    Write-SafeLog "[BILGI] $Text"
    if ($script:QuietMode) { return }
    if ($script:NoColor) {
        Write-Host "[BILGI] $Text"
    } else {
        Write-Host ([char]0x2139 + " $Text") -ForegroundColor Cyan
    }
}

# Insanca 3 sorulu hata mesaji (Ne oldu, Neden oldu, Ne yapmaliyim)
function Write-HumanError {
    param(
        [Parameter(Mandatory)][string]$Code,
        [Parameter(Mandatory)][string]$What,
        [Parameter(Mandatory)][string]$Why,
        [Parameter(Mandatory)][string]$NextStep
    )
    Write-SafeLog "[HATA:$Code] Ne oldu: $What | Neden: $Why | Cozum: $NextStep"
    Write-Host ''
    if ($script:NoColor) {
        Write-Host "[HATA:$Code] $What"
        Write-Host "  Neden oldu: $Why"
        Write-Host "  Simdi ne yapmalisiniz: $NextStep"
    } else {
        Write-Host ([char]0x2718 + " [$Code] $What") -ForegroundColor Red
        Write-Host "  Neden oldu: $Why" -ForegroundColor Yellow
        Write-Host "  Simdi ne yapmalisiniz: $NextStep" -ForegroundColor Cyan
    }
    Write-Host ''
}

# Adim ilerleme cubugu cizer
function Write-StepProgress {
    param(
        [Parameter(Mandatory)][int]$Step,
        [Parameter(Mandatory)][int]$Total,
        [Parameter(Mandatory)][string]$Label
    )
    $pct = [int][math]::Floor(($Step * 100) / $Total)
    $filled = [int][math]::Floor($pct / 5)
    $bar = ('#' * $filled) + ('-' * (20 - $filled))
    Write-SafeLog "[ILERLEME %$pct] ($Step/$Total) $Label"
    if ($script:QuietMode) { return }
    if ($script:NoColor) {
        Write-Host "[$bar] $pct% ($Step/$Total) $Label"
    } else {
        Write-Host "[$bar] $pct% ($Step/$Total) $Label" -ForegroundColor Cyan
    }
}

# Kullanicidan acik onay (E/H) alir
function Confirm-UserAction {
    param(
        [Parameter(Mandatory)][string]$Question,
        [switch]$AutoYes
    )
    if ($AutoYes) {
        Write-Info "Otomatik onay (-Yes): $Question"
        return $true
    }
    Write-Host ''
    $reply = Read-Host "$Question [E/h]"
    return ($reply -match '^(e|evet|y|yes)$')
}

# Cift calistirmaya karsi kilit alir
function Enter-ProcessLock {
    if (Test-Path $script:LockFile) {
        Write-HumanError -Code 'E109' `
            -What 'Baska bir LaraMart islemi su anda calisiyor.' `
            -Why 'Ayni anda iki kurulum veya guncelleme yapilmamasi icin kilit aktif.' `
            -NextStep 'Diger pencereyi bekleyin veya eminseniz .laramart.lock dosyasini silin.'
        exit 1
    }
    Set-Content -Path $script:LockFile -Value $PID -Encoding UTF8
}

# Kilidi temizler
function Exit-ProcessLock {
    if (Test-Path $script:LockFile) {
        Remove-Item -Path $script:LockFile -Force -ErrorAction SilentlyContinue
    }
}

# Dosya SHA-256 ozetini hesaplar
function Get-FileSha256 {
    param([Parameter(Mandatory)][string]$Path)
    if (-not (Test-Path $Path -PathType Leaf)) { return $null }
    return (Get-FileHash -Path $Path -Algorithm SHA256).Hash.ToLowerInvariant()
}

# Atomik dosya yazimi (once gecici dosya, sonra hedefe tasi)
function Write-AtomicUtf8File {
    param(
        [Parameter(Mandatory)][string]$Path,
        [Parameter(Mandatory)][string]$Content
    )
    $tmp = "$Path.tmp.$PID"
    [System.IO.File]::WriteAllText($tmp, $Content, [System.Text.UTF8Encoding]::new($false))
    Move-Item -Path $tmp -Destination $Path -Force
}
