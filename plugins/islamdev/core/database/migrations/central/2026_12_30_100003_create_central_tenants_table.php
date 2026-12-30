<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'central';

    /**
     * Create the registry with encrypted login storage and immutable placement.
     *
     * @return void Creates only central structures, without opening a tenant connection.
     */
    public function up(): void
    {
        $central = DB::connection('central');
        $central->getSchemaBuilder()->create('tenants', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->json('data')->nullable();
            $table->string('tenancy_db_name', 63)->nullable()->unique();
            $table->string('server_id', 63);
            $table->text('runtime_credentials')->nullable();
            $table->timestamps();
        });

        $central->statement(<<<'SQL'
            ALTER TABLE tenants
                ADD CONSTRAINT tenants_server_id_check CHECK (server_id ~ '^[a-z][a-z0-9_-]{0,62}$'),
                ADD CONSTRAINT tenants_check CHECK ((runtime_credentials IS NULL) = (tenancy_db_name IS NULL))
            SQL);

        $central->statement(<<<'SQL'
            CREATE FUNCTION cf_lock_tenant_placement() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.server_id IS DISTINCT FROM OLD.server_id OR NEW.id IS DISTINCT FROM OLD.id THEN
                    RAISE EXCEPTION 'Tenant identity and placement are immutable' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$
            SQL);

        $central->statement(<<<'SQL'
            CREATE TRIGGER cf_lock_tenant_placement BEFORE UPDATE ON tenants
                FOR EACH ROW EXECUTE FUNCTION cf_lock_tenant_placement()
            SQL);
    }

    /**
     * Reverse registry creation after dependent domains have been removed.
     *
     * @return void Drops the table with its trigger, then removes the trigger function.
     */
    public function down(): void
    {
        $central = DB::connection('central');
        $central->getSchemaBuilder()->drop('tenants');
        $central->statement('DROP FUNCTION cf_lock_tenant_placement()');
    }
};
