<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core16_tenant_only', function (Blueprint $table): void {
            $table->id();
            $table->string('marker');
        });
        DB::table('core16_tenant_only')->insert(['marker' => 'tenant-preserved']);
    }

    public function down(): void
    {
        Schema::dropIfExists('core16_tenant_only');
    }
};
