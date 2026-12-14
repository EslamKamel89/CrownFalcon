<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /*
    Table permissions {
        id bigint [pk, increment, not null]
        name varchar(255) [not null]
        guard_name varchar(255) [not null]
        created_at timestamp
        updated_at timestamp

        indexes {
            (name, guard_name) [unique]
        }
    }

    Table roles {
        id bigint [pk, increment, not null]
        name varchar(255) [not null]
        guard_name varchar(255) [not null]
        created_at timestamp
        updated_at timestamp

        indexes {
            (name, guard_name) [unique]
        }
    }

    Table model_has_permissions {
        permission_id bigint [not null, ref: > permissions.id]
        model_type varchar(255) [not null]
        model_id bigint [not null]

        indexes {
            (permission_id, model_id, model_type) [pk]
            (model_id, model_type)
        }
    }

    Table model_has_roles {
        role_id bigint [not null, ref: > roles.id]
        model_type varchar(255) [not null]
        model_id bigint [not null]

        indexes {
            (role_id, model_id, model_type) [pk]
            (model_id, model_type)
        }
    }

    Table role_has_permissions {
        permission_id bigint [not null, ref: > permissions.id]
        role_id bigint [not null, ref: > roles.id]

        indexes {
            (permission_id, role_id) [pk]
        }
    }
    */
    public function up(): void {
        $tables = config('permission.table_names');
        $columns = config('permission.column_names');
        $roleKey = $columns['role_pivot_key'] ?? 'role_id';
        $permissionKey = $columns['permission_pivot_key'] ?? 'permission_id';
        $modelKey = $columns['model_morph_key'];

        foreach ([$tables['permissions'], $tables['roles']] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        Schema::create($tables['model_has_permissions'], function (Blueprint $table) use ($tables, $permissionKey, $modelKey): void {
            $table->foreignId($permissionKey)->constrained($tables['permissions'])->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger($modelKey);
            $table->index([$modelKey, 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->primary([$permissionKey, $modelKey, 'model_type'], 'model_has_permissions_permission_model_type_primary');
        });

        Schema::create($tables['model_has_roles'], function (Blueprint $table) use ($tables, $roleKey, $modelKey): void {
            $table->foreignId($roleKey)->constrained($tables['roles'])->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger($modelKey);
            $table->index([$modelKey, 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->primary([$roleKey, $modelKey, 'model_type'], 'model_has_roles_role_model_type_primary');
        });

        Schema::create($tables['role_has_permissions'], function (Blueprint $table) use ($tables, $permissionKey, $roleKey): void {
            $table->foreignId($permissionKey)->constrained($tables['permissions'])->cascadeOnDelete();
            $table->foreignId($roleKey)->constrained($tables['roles'])->cascadeOnDelete();
            $table->primary([$permissionKey, $roleKey], 'role_has_permissions_permission_id_role_id_primary');
        });
    }

    public function down(): void {
        $tables = config('permission.table_names');

        foreach (['role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions'] as $key) {
            Schema::dropIfExists($tables[$key]);
        }
    }
};
