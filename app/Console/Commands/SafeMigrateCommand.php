<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * l5:migrate - MIGRATION SECURISEE (procedure obligatoire du master prompt
 * §3.3) :
 *  1. inspecte le schema reel (base, repository l5_migrations) ;
 *  2. verifie STATIQUEMENT chaque migration en attente : uniquement des
 *     operations sur des tables l5_* ; aucune operation destructive
 *     executable ;
 *  3. execute uniquement les migrations du dossier l5 ;
 *  4. verifie le resultat et conserve l'historique.
 *
 * Le garde statique accepte Schema::dropIfExists('l5_...') dans les methodes
 * down() (convention Laravel jamais executee ici) mais refuse tout drop sur
 * une table non prefixee, toute commande destructive, tout SQL brut.
 */
class SafeMigrateCommand extends Command
{
    protected $signature = 'l5:migrate {--pretend : simulation, aucune ecriture}';

    protected $description = 'Execute les migrations L5 uniquement, apres verification statique de securite';

    private const FORBIDDEN_OPERATIONS = [
        'migrate:fresh',
        'migrate:refresh',
        'db:wipe',
        'migrate:reset',
        'DB::statement',
        'DB::unprepared',
        'DB::select',
        'TRUNCATE',
        'DROP TABLE',
        'DROP DATABASE',
    ];

    private const ALLOWED_PREFIX = 'l5_';

    public function handle(): int
    {
        $this->info('[L5] Procedure de migration securisee.');

        $database = \Illuminate\Support\Facades\DB::connection()->getDatabaseName();
        $this->line("Base cible : {$database}");

        if (! \Illuminate\Support\Facades\Schema::hasTable('l5_migrations')) {
            $this->line('Repository l5_migrations absent : il sera cree par la premiere migration.');
        } else {
            $applied = \Illuminate\Support\Facades\DB::table('l5_migrations')->pluck('migration')->all();
            $this->line('Migrations deja appliquees : '.count($applied));
        }

        // Verification statique des fichiers de migration L5.
        $files = File::glob(database_path('migrations/l5/*_*.php'));
        if (! $files) {
            $this->warn('Aucune migration L5 trouvee.');
            return self::SUCCESS;
        }

        foreach ($files as $file) {
            $this->guardFile($file);
        }
        $this->info('Verification statique OK : toutes les operations cible uniquement des tables l5_*.');

        // Execution : uniquement --path=database/migrations/l5, jamais global.
        $pretend = (bool) $this->option('pretend');
        $params = [
            '--path' => 'database/migrations/l5',
            '--force' => true,
        ];
        if ($pretend) {
            $params['--pretend'] = true;
        }

        $this->info($pretend ? 'SIMULATION (pretend) : requetes affichees, aucune ecriture.' : 'Execution des migrations L5...');
        Artisan::call('migrate', $params);
        echo Artisan::output();

        // Verification finale.
        if (\Illuminate\Support\Facades\Schema::hasTable('l5_migrations')) {
            $count = \Illuminate\Support\Facades\DB::table('l5_migrations')->count();
            $this->info("Repository l5_migrations : {$count} entree(s).");
        }

        $this->info('Migration L5 terminee. Verifiez les tables via SHOW TABLES LIKE \'l5_%\'.');
        return self::SUCCESS;
    }

    /**
     * Garde statique d'un fichier de migration :
     *  - refuse toute commande destructive / SQL brut ;
     *  - accepte uniquement Schema::create/table/hasTable sur l5_* ;
     *  - accepte Schema::dropIfExists('l5_...') (down(), jamais execute ici)
     *    mais refuse tout drop de table non prefixee.
     */
    private function guardFile(string $file): void
    {
        $content = (string) File::get($file);
        $basename = basename($file);

        foreach (self::FORBIDDEN_OPERATIONS as $forbidden) {
            if (str_contains($content, $forbidden)) {
                throw new RuntimeException("{$basename} contient l'operation interdite '{$forbidden}' : migration refusee.");
            }
        }

        // Toutes les tables visees par Schema::*(...) doivent etre l5_*.
        if (preg_match_all('/Schema::(?:create|table|hasTable|dropIfExists|drop|rename)\(\s*[\'"]([a-zA-Z0-9_]+)[\'"]/i', $content, $matches)) {
            foreach ($matches[1] as $table) {
                if (! str_starts_with($table, self::ALLOWED_PREFIX)) {
                    throw new RuntimeException("{$basename} cible la table '{$table}' non prefixee l5_ : migration refusee.");
                }
            }
        } else {
            throw new RuntimeException("{$basename} : aucune operation Schema:: reconnue (fichier inattendu).");
        }
    }
}
