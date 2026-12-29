<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTenantsTable extends Migration
{
    /**
     * Create the tenants table schema.
     *
     * @return void Applies the migration on the selected connection.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();

            $table->timestamps();
            $table->json('data')->nullable();
        });
    }

    /**
     * Roll back the tenants table schema.
     *
     * @return void Drops the tables created by this migration.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
}
