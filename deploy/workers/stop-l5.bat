@echo off
REM ====================================================================
REM  YTautomation L5 - arret propre du worker et du scheduler
REM  (les taches Windows se relancent seules : desactivez-les d'abord si
REM  vous voulez un arret long, voir docs/QUEUE_OPERATIONS.md)
REM ====================================================================
cd /d "%~dp0\..\.."

echo Arret propre demande...
type nul > storage\framework\l5-worker.stop
type nul > storage\framework\l5-scheduler.stop

REM Arret force de toute boucle queue:work residuelle (fenetre ~1 min)
taskkill /F /FI "WINDOWTITLE eq l5-worker*" >nul 2>nul

echo Les processes L5 s'arretent a la fin du cycle en cours.
echo Pour desactiver les taches :
echo   Unregister-ScheduledTask -TaskName "YTautomation-L5-Worker"
echo   Unregister-ScheduledTask -TaskName "YTautomation-L5-Scheduler"
