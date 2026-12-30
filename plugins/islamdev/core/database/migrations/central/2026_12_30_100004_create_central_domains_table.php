<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'central';

    /**
     * Link each globally unique DNS label to a central tenant.
     *
     * @return void Enforces the registration label policy on direct writes as well.
     */
    public function up(): void
    {
        $central = DB::connection('central');
        $central->getSchemaBuilder()->create('domains', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('domain', 63)->unique();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        $central->statement(<<<'SQL'
            ALTER TABLE domains ADD CONSTRAINT domains_domain_check CHECK (
                domain ~ '^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$'
                AND domain NOT IN ('www','admin','api','mail','assets','vite')
            )
            SQL);
    }

    /**
     * Reverse domain creation before removing the registry.
     *
     * @return void Drops the central mappings and their foreign key.
     */
    public function down(): void
    {
        DB::connection('central')->getSchemaBuilder()->drop('domains');
    }
};
