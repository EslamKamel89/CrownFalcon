<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;

return new class extends Migration
{
    protected $connection = 'central';

    /**
     * Record the historical destination without touching tenant databases.
     * Requires PostgreSQL and a matching configured primary endpoint. Backfills
     * only the new column; preserves credentials, IDs, domains and timestamps.
     * Laravel runs this schema/data change inside a PostgreSQL transaction.
     *
     * Steps: validate the old destination; add nullable assignment; backfill it;
     * require a valid explicit ID; install protection against later reassignment.
     */
    public function up(): void
    {
        $serverId = app(TenantServerAssignment::class)->currentServerId();
        $central = DB::connection('central');

        Schema::connection('central')->table('tenants', function (Blueprint $table): void {
            $table->string('server_id', 63)->nullable();
        });

        $central->table('tenants')->update(['server_id' => $serverId]);
        $central->statement('ALTER TABLE public.tenants ALTER COLUMN server_id SET NOT NULL');
        $central->statement(<<<'SQL'
            ALTER TABLE public.tenants ADD CONSTRAINT tenants_server_id_format_check
            CHECK (server_id ~ '^[a-z][a-z0-9_-]{0,62}$')
            SQL);
        $central->unprepared(<<<'SQL'
            CREATE FUNCTION public.cf_prevent_tenant_server_reassignment()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $function$
            BEGIN
                IF NEW.server_id IS DISTINCT FROM OLD.server_id THEN
                    RAISE EXCEPTION 'Tenant database server assignment cannot be changed.'
                        USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $function$;
            CREATE TRIGGER tenants_prevent_server_reassignment
            BEFORE UPDATE ON public.tenants
            FOR EACH ROW EXECUTE FUNCTION public.cf_prevent_tenant_server_reassignment();
            SQL);
    }

    /**
     * Remove the assignment and its protections; tenant databases stay untouched.
     * This destroys placement metadata. Use only for isolated checks or a planned
     * rollback while traffic/workers are stopped; prefer a forward fix after deployment.
     */
    public function down(): void
    {
        DB::connection('central')->unprepared(<<<'SQL'
            DROP TRIGGER tenants_prevent_server_reassignment ON public.tenants;
            DROP FUNCTION public.cf_prevent_tenant_server_reassignment();
            ALTER TABLE public.tenants DROP CONSTRAINT tenants_server_id_format_check;
            SQL);

        Schema::connection('central')->table('tenants', function (Blueprint $table): void {
            $table->dropColumn('server_id');
        });
    }
};
