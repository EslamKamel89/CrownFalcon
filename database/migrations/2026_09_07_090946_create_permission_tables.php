<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reproduce the original central schema with teams disabled.
     *
     * @return void Creates all five tables on the migration connection.
     */
    public function up(): void
    {
        foreach (['permissions', 'roles'] as $name) {
            Schema::create($name, static function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        foreach (['permission' => 'permissions', 'role' => 'roles'] as $key => $target) {
            $name = 'model_has_'.$target;
            Schema::create($name, static function (Blueprint $table) use ($name, $target, $key): void {
                $column = $key.'_id';
                $table->foreignId($column)->constrained($target)->cascadeOnDelete();
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->index(['model_id', 'model_type'], $name.'_model_id_model_type_index');
                $table->primary([$column, 'model_id', 'model_type'], $name.'_'.$key.'_model_type_primary');
            });
        }

        Schema::create('role_has_permissions', static function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_permission_id_role_id_primary');
        });
    }

    /**
     * Drop legacy assignment tables before their referenced central tables.
     *
     * @return void Removes the five tables during rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
