# =============================================================================
#  YTautomation L5 - installation des taches Windows (demarrage auto)
#  Cree DEUX taches planifiees au logon :
#   - YTautomation-L5-Worker    : queue worker supervisé (l5-worker.ps1)
#   - YTautomation-L5-Scheduler  : scheduler (l5-scheduler.ps1)
#  Extension des mecanismes existants : n'altere PAS les taches L1-L4.
# =============================================================================
param(
    [string]$AppPath = "D:\YTautomation\laravel-5-social-redirect-manager"
)

$ErrorActionPreference = "Stop"

$tasks = @(
    @{
        Name = "YTautomation-L5-Worker"
        Script = Join-Path $AppPath "deploy\workers\l5-worker.ps1"
        Desc = "Worker de queue L5 (Social Redirect Manager) - supervision continue"
    },
    @{
        Name = "YTautomation-L5-Scheduler"
        Script = Join-Path $AppPath "deploy\workers\l5-scheduler.ps1"
        Desc = "Scheduler L5 - execute php artisan schedule:run toutes les 60 s"
    }
)

foreach ($task in $tasks) {
    if (Get-ScheduledTask -TaskName $task.Name -ErrorAction SilentlyContinue) {
        Write-Host "Tache $($task.Name) deja presente : mise a jour."
        Unregister-ScheduledTask -TaskName $task.Name -Confirm:$false
    }

    $action = New-ScheduledTaskAction -Execute "powershell.exe" `
        -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$($task.Script)`" -AppPath `"$AppPath`""
    $triggerLogon = New-ScheduledTaskTrigger -AtLogOn
    $triggerBoot  = New-ScheduledTaskTrigger -AtStartup
    $settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
        -RestartCount 5 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit ([TimeSpan]::MaxValue)
    $principal = New-ScheduledTaskPrincipal -UserId $env:USERNAME -LogonType Interactive -RunLevel Highest

    Register-ScheduledTask -TaskName $task.Name -Action $action `
        -Trigger $triggerLogon, $triggerBoot -Settings $settings -Principal $principal `
        -Description $task.Desc | Out-Null

    Write-Host "Tache installee : $($task.Name)"
}

Write-Host ""
Write-Host "Demarrage immediat des deux taches..."
Start-ScheduledTask -TaskName "YTautomation-L5-Worker"
Start-ScheduledTask -TaskName "YTautomation-L5-Scheduler"

Write-Host "Verifications :"
Write-Host "  logs    : $AppPath\storage\logs\l5-worker.log / l5-scheduler.log"
Write-Host "  etat    : Get-ScheduledTask -TaskName 'YTautomation-L5-*'"
Write-Host "  arret   : creez storage\framework\l5-worker.stop / l5-scheduler.stop"
