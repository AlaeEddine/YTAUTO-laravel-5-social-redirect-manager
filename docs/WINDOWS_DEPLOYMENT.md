# WINDOWS_DEPLOYMENT — L5 (XAMPP, aucun Docker)

## 1. Emplacements

| Élément | Valeur |
|---|---|
| Application | `D:\YTautomation\laravel-5-social-redirect-manager` |
| Base | MySQL partagé `joboffers` (127.0.0.1:3306) |
| URL locale | `http://l5.ytauto.local/` (DocumentRoot **public**) |
| Domaine public tracking | à configurer (`L5_PUBLIC_BASE_URL`, HTTPS) |

## 2. Installation (ordre)

```bat
:: (une fois, depuis deploy\)
install-l5.bat
```
Le script : composer install → `.env` → `key:generate` → `l5:doctor` →
`l5:migrate` (tables `l5_*` uniquement) → utilisateur dashboard.

## 3. VirtualHost (ne pas modifier ceux de L1-L4)

1. Copier `deploy\apache\httpd-l5.conf` dans le dossier des vhosts XAMPP
   (ou `Include` ce fichier depuis `httpd-vhosts.conf`).
2. Vérifier `hosts` : `127.0.0.1 l5.ytauto.local`.
3. Relancer Apache (XAMPP Control Panel).

**DocumentRoot pointe vers `public/`** — jamais la racine de l'app.

## 4. Domaine public de tracking (optionnel mais recommandé)

- `/r/{token}`, `/videos`, `/asset/{id}` doivent être servis par un domaine
  **public HTTPS** (les réseaux sociaux ne peuvent pas atteindre `*.local`).
- Exemple : `go.exemple.ma` → vhost HTTPS (mkcert / certificat réel) vers le
  même `public/` ; déclarer `L5_PUBLIC_BASE_URL=https://go.exemple.ma`.
- Sans domaine : tracking **déclaré indisponible** (liens YouTube directs) —
  aucun faux comptage.

## 5. Tâches Windows (automatisation permanente)

```powershell
powershell -ExecutionPolicy Bypass -File deploy\workers\install-l5-tasks.ps1
```

Crée et démarre :

| Tâche | Script | Périodicité |
|---|---|---|
| `YTautomation-L5-Worker` | `l5-worker.ps1` | au logon + démarrage ; supervision continue (relance auto, verrou anti-double, logs) |
| `YTautomation-L5-Scheduler` | `l5-scheduler.ps1` | au logon + démarrage ; `schedule:run` toutes les 60 s |

**Après un redémarrage Windows : reprise automatique** (triggers AtLogOn +
AtStartup + RestartCount 5/1 min).

## 6. Processus permanents vs tâches périodiques

| Type | Élément | Fréquence |
|---|---|---|
| Permanent | worker queue `l5-default` | continu (redémarrage auto) |
| Permanent | scheduler (cron Laravel) | 60 s |
| Périodique | `l5:videos:discover` | 5 min (config) |
| Périodique | `l5:publish` | 1 min |
| Périodique | `l5:retry --limit=5` | 15 min |
| Périodique | `l5:videos:reconcile` | 6 h (config) |
| Périodique | `l5:accounts:check` | 6 h |
| Périodique | `l5:analytics:sync` | 24 h (02:30) |

## 7. Arrêt propre / journalisation

- Arrêt : `deploy\workers\stop-l5.bat` (fichiers stop ; les taches se
  relancent au prochain logon — désenregistrer pour un arrêt long).
- Logs : `storage\logs\l5.log`, `l5-worker.log`, `l5-scheduler.log`,
  `l5-worker-err.log` ; rotation 30 jours (config logging).

## 8. Sauvegarde

- Base : mysqldump `joboffers` (standard existant).
- App : dossier + `.env` (secret APP_KEY — sauvegarder à part).
