# =============================================================================
#  YTautomation L5 - worker de queue supervisé (PowerShell)
#  Boucle type "supervisor" : relance php artisan queue:work s'il s'arrete,
#  verifie le fichier de restart, journalise, evite les doubles workers par
#  verrou fichier, s'arrete proprement sur STOP.
# =============================================================================
param(
    [string]$AppPath = "D:\YTautomation\laravel-5-social-redirect-manager",
    [int]$SleepSeconds = 3,
    [int]$MaxHours = 0            # 0 = illimite
)

$ErrorActionPreference = "Continue"
$lockFile = Join-Path $AppPath "storage\framework\l5-worker.lock"
$stopFile  = Join-Path $AppPath "storage\framework\l5-worker.stop"
$restartFile = Join-Path $AppPath "storage\framework\l5-worker-restart"
$logFile   = Join-Path $AppPath "storage\logs\l5-worker.log"

function Log([string]$message) {
    $line = "[{0}] {1}" -f (Get-Date -Format "yyyy-MM-dd HH:mm:ss"), $message
    Add-Content -Path $logFile -Value $line
}

# --- Verrou : un seul worker L5 a la fois ------------------------------------
if (Test-Path $lockFile) {
    $lockAge = (Get-Date) - (Get-Item $lockFile).LastWriteTime
    if ($lockAge.TotalMinutes -lt 2) {
        Log "Un worker L5 actif detecte (lock recent). Sortie."
        exit 1
    }
    Log "Lock perime (>2 min) : reprise du worker."
}
Set-Content -Path $lockFile -Value $PID
Remove-Item $stopFile -ErrorAction SilentlyContinue
Remove-Item $restartFile -ErrorAction SilentlyContinue

Log "=== Worker L5 demarre (PID $PID) ==="

$php = "php"
$timer = [System.Diagnostics.Stopwatch]::StartNew()

try {
    while ($true) {
        # Arret propre demandé ?
        if (Test-Path $stopFile)  { Log "Arret propre demande."; break }

        # Restart demande (config changee) ?
        $restart = $false
        if (Test-Path $restartFile) { $restart = $true; Remove-Item $restartFile -ErrorAction SilentlyContinue }

        # Duree maximale (optionnelle)
        if ($MaxHours -gt 0 -and $timer.Elapsed.TotalHours -ge $MaxHours) { Log "Limite d'heures atteinte."; break }

        # Verrou rafraichi (signature de vie)
        (Get-Item $lockFile).LastWriteTime = Get-Date

        # File de queue : l5-default (connexion l5-database)
        $args = @("artisan", "queue:work", "l5-database", "--queue=l5-default", "--tries=3",
                  "--sleep=2", "--timeout=300", "--max-time=3600", "--stop-when-empty=false")
        if ($restart) { $args += "--restart" }

        Log "Lancement : $php $($args -join ' ')"
        $proc = Start-Process -FilePath $php -ArgumentList $args -WorkingDirectory $AppPath `
            -RedirectStandardOutput (Join-Path $AppPath "storage\logs\l5-worker-out.log") `
            -RedirectStandardError  (Join-Path $AppPath "storage\logs\l5-worker-err.log") `
            -PassThru -NoNewWindow
        $proc.WaitForExit()

        if ($proc.ExitCode -ne 0) {
            Log "queue:work termine avec le code $($proc.ExitCode) — backoff de 15 s avant relance."
            Start-Sleep -Seconds 15
        } else {
            # Sortie normale (max-time atteint) : relance rapide.
            Start-Sleep -Seconds $SleepSeconds
        }
    }
}
finally {
    Remove-Item $lockFile -ErrorAction SilentlyContinue
    Log "=== Worker L5 arrete ==="
}
