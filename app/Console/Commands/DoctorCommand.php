<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * l5:doctor - diagnostic complet sans AUCUNE modification de production :
 *  - DB partagee atteignable + nom reel de la base ;
 *  - contrat de schema L4 (tables/colonnes attendues) ;
 *  - prefixage l5_* de toutes les tables L5 ;
 *  - repository l5_migrations et migrations en attente ;
 *  - configuration des connecteurs (credentials) ;
 *  - domaine public de tracking ;
 *  - files/queue et etat des compteurs.
 */
class DoctorCommand extends Command
{
    protected $signature = 'l5:doctor {--fix-perms : tente chmod storage (ignorer sous Windows)}';

    protected $description = 'Diagnostic L5 : dependances, configuration, contrat L4, etat DB (aucune ecriture)';

    public function handle(): int
    {
        $this->components->info('=== YTautomation L5 - Social Redirect Manager : diagnostic ===');

        $checks = [];
        $failures = 0;

        // 1) Base partagee.
        try {
            $database = DB::connection()->getDatabaseName();
            $checks['base'] = "Connectee : {$database}";
            if (strtolower((string) $database) !== 'joboffers') {
                $this->components->warn("ATTENTION : base actuelle '{$database}' differente de 'joboffers' documente. Verifiez la connexion reelle des applications existantes avant de migrer.");
            }
        } catch (Throwable $e) {
            $checks['base'] = 'ERREUR : '.$e->getMessage();
            $failures++;
        }

        // 2) Contrat de schema L4.
        try {
            app(\App\Services\Publication\L4PublicationReader::class)->assertSchema();
            $checks['contrat_l4'] = 'OK : l4_uploads / l4_channels conformes au contrat configure.';
        } catch (Throwable $e) {
            $checks['contrat_l4'] = 'INCOMPATIBILITE : '.$e->getMessage();
            $failures++;
        }

        // 3) Tables L5 presentes + prefixage.
        $l5Tables = collect(Schema::getTables())->pluck('name')->filter(fn ($t) => str_starts_with($t, 'l5_'))->values();
        $checks['tables_l5'] = $l5Tables->isEmpty()
            ? 'Aucune table l5_* (lancez l5:migrate)'
            : 'OK : '.implode(', ', $l5Tables->all());

        // 4) Repository de migrations.
        if (Schema::hasTable('l5_migrations')) {
            $applied = DB::table('l5_migrations')->count();
            $checks['migrations'] = "OK : {$applied} migrations l5 appliquees (repository l5_migrations isole).";
        } else {
            $checks['migrations'] = 'Repository l5_migrations absent (lancez l5:migrate).';
        }

        // 5) Connecteurs configures.
        $manager = app(\App\Services\Connectors\ConnectorManager::class);
        foreach ($manager->platforms() as $platform) {
            $checks["connector_{$platform}"] = $manager->isConfigured($platform)
                ? 'OK : credentials presents'
                : 'NON configure (renseignez les variables L5_* correspondantes dans .env)';
        }

        // 6) Tracking public.
        $tracking = app(\App\Services\Tracking\TrackingService::class);
        $checks['tracking'] = $tracking->isAvailable()
            ? 'OK : domaine public '.$tracking->baseUrl()
            : 'INDISPONIBLE : L5_PUBLIC_BASE_URL vide => liens YouTube directs, clics NON trackes (declare dans les campagnes).';

        // 7) Files.
        $checks['queue'] = 'Connexion queue : '.config('queue.default').' (table '.config('queue.connections.l5-database.table').')';

        // 8) Comptes sociaux.
        $accounts = \App\Models\SocialAccount::count();
        $checks['comptes'] = "{$accounts} compte(s) social(aux) enregistré(s).";

        foreach ($checks as $label => $value) {
            if (str_starts_with($value, 'ERREUR') || str_starts_with($value, 'INCOMPATIBILITE')) {
                $this->components->error("[{$label}] {$value}");
            } elseif (str_starts_with($value, 'ATTENTION') || str_starts_with($value, 'INDISPONIBLE') || str_starts_with($value, 'NON configure') || str_contains($value, 'absent')) {
                $this->components->warn("[{$label}] {$value}");
            } else {
                $this->components->twoColumnDetail("[{$label}]", $value);
            }
        }

        if ($failures > 0) {
            $this->components->error("{$failures} probleme(s) bloquant(s) : corrigez avant l5:sync.");
            return self::FAILURE;
        }

        $this->components->info('Diagnostic termine : aucune donnee n\'a ete modifiee.');
        return self::SUCCESS;
    }
}
