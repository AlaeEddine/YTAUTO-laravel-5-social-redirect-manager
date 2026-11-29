@echo off
REM ====================================================================
REM  YTautomation L5 - installation initiale (Windows / XAMPP)
REM  Emplacement attendu : D:\YTautomation\laravel-5-social-redirect-manager
REM  Aucune operation destructive : uniquement composer install,
REM  key:generate et la migration securisee l5:migrate (tables l5_*).
REM ====================================================================
setlocal enabledelayedexpansion
cd /d "%~dp0\.."

echo === [L5] Verification de l'environnement ===
where php >nul 2>nul || (echo PHP introuvable dans PATH. Ajoutez le PHP de XAMPP. & exit /b 1)
php -v | findstr /C:"PHP 8" >nul || echo ATTENTION : PHP 8.2+ recommande (Laravel 12).

echo === [L5] Verification du dossier ===
if not exist ".env" (
    copy .env.example .env
    echo .env cree depuis .env.example : renseignez les acces DB + credentials OAuth.
)

echo === [L5] Dependances Composer ===
where composer >nul 2>nul || (echo Composer introuvable : https://getcomposer.org & exit /b 1)
call composer install --no-interaction --prefer-dist || exit /b 1

echo === [L5] Cle d'application ===
php artisan key:generate --ansi --force

echo === [L5] Diagnostic avant migration ===
php artisan l5:doctor || echo Corrigez les problemes signales avant de continuer.

echo === [L5] Migration SECURISEE (uniquement les tables l5_*) ===
php artisan l5:migrate

echo === [L5] Utilisateur du dashboard ===
set /p L5_EMAIL="Email de l'operateur L5 : "
set /p L5_PASS="Mot de passe (vide = genere) : "
if "%L5_PASS%"=="" (
    php artisan l5:admin:user --email="%L5_EMAIL%"
) else (
    php artisan l5:admin:user --email="%L5_EMAIL%" --password="%L5_PASS%"
)

echo.
echo === [L5] Installation terminee ===
echo Prochaines etapes :
echo  1. Enregistrer les URIs OAuth (docs\OAUTH_SETUP.md)
echo  2. Integrer deploy\apache\httpd-l5.conf dans httpd-vhosts.conf + relancer Apache
echo  3. Installer les taches Windows : deploy\workers\install-l5-tasks.ps1
echo  4. Ouvrir http://l5.ytauto.local/ et connecter les comptes sociaux
endlocal
