<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Garde d'ecriture : l'extraction des tables visees doit intercepter toutes
 * les formes de requetes en ecriture (protection de la base partagee).
 */
class WriteGuardTableExtractionTest extends TestCase
{
    private object $provider;
    private ReflectionMethod $extractor;

    protected function setUp(): void
    {
        // Instance minimale (constructeur vide) : seule la methode pure est
        // testee, aucune application Laravel n'est demarree.
        $this->provider = new class extends AppServiceProvider {
            public function __construct() {}
        };
        $this->extractor = new ReflectionMethod(AppServiceProvider::class, 'extractTableNames');
        $this->extractor->setAccessible(true);
    }

    private function tables(string $sql): array
    {
        return $this->extractor->invoke($this->provider, $sql);
    }

    public function test_insert_into_reconnu(): void
    {
        $this->assertContains('l5_jobs', $this->tables('insert into l5_jobs (queue) values (?)'));
    }

    public function test_ecriture_sur_table_non_preferee_reconnue(): void
    {
        $this->assertContains('job_offers', $this->tables('insert into job_offers (title) values (?)'));
    }

    public function test_update_reconnu(): void
    {
        $this->assertContains('l4_uploads', $this->tables('update l4_uploads set status = ? where id = ?'));
    }

    public function test_delete_from_reconnu(): void
    {
        $this->assertContains('users', $this->tables('delete from users where id = ?'));
    }

    public function test_create_table_reconnu(): void
    {
        $this->assertContains('l5_state', $this->tables('create table l5_state (id int)'));
    }

    public function test_truncate_reconnu(): void
    {
        $this->assertContains('l4_uploads', $this->tables('truncate table l4_uploads'));
    }
}
