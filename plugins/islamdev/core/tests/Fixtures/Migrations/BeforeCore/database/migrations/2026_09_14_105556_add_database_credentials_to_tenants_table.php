<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('tenancy_db_name', 63)->nullable()->unique();
            $table->text('tenancy_db_username')->nullable();
            $table->text('tenancy_db_password')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['tenancy_db_name']);
            $table->dropColumn(['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password']);
        });
    }
};
