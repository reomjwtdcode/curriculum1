<?php

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/*
| Nov 25, 2026 role split (MD/31): ADMIN becomes OAD Admin and OLOI becomes OLOI Approver. Renaming the role row keeps
| every user's link to it, so existing accounts follow. Run `db:seed --class=CurriculumRoleSeeder` afterwards: it creates
| Super Admin and OLOI Viewer and sets every role's curricula.* permissions.
| If the seeder already made the new name (it ran first), the old role's users and its non-curricula permissions move
| onto that row and the old row is deleted. down() renames back the same way; it leaves Super Admin and OLOI Viewer.
*/
return new class () extends Migration {
    private const RENAMES = ['ADMIN' => 'OAD Admin', 'OLOI' => 'OLOI Approver'];

    public function up(): void
    {
        foreach (self::RENAMES as $from => $to) {
            $this->rename($from, $to);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::RENAMES as $from => $to) {
            $this->rename($to, $from);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function rename(string $from, string $to): void
    {
        // The roles tables live where the Role model reads them (config curriculum_access.connection, else default).
        $db = DB::connection(config('curriculum_access.connection'));
        $db->transaction(function () use ($db, $from, $to) {
            $tables = config('permission.table_names');
            $old = $db->table($tables['roles'])->where(['name' => $from, 'guard_name' => 'web'])->first();
            if ($old === null) {
                return;
            }
            $target = $db->table($tables['roles'])->where(['name' => $to, 'guard_name' => 'web'])->first();
            if ($target === null) {
                $db->table($tables['roles'])->where('id', $old->id)->update(['name' => $to, 'updated_at' => now()]);

                return;
            }
            $this->merge($db, $tables, $old->id, $target->id);
        });
    }

    /** Moves the old role's users and non-curricula permissions onto the target role, then deletes the old role. */
    private function merge(ConnectionInterface $db, array $tables, int|string $oldId, int|string $targetId): void
    {
        $roleKey = config('permission.column_names.role_pivot_key') ?? 'role_id';
        $permissionKey = config('permission.column_names.permission_pivot_key') ?? 'permission_id';
        $curricula = $db->table($tables['permissions'])->where('name', 'like', 'curricula.%')->pluck('id')->all();
        foreach ($db->table($tables['model_has_roles'])->where($roleKey, $oldId)->get() as $row) {
            $db->table($tables['model_has_roles'])->insertOrIgnore([...(array) $row, $roleKey => $targetId]);
        }
        foreach ($db->table($tables['role_has_permissions'])->where($roleKey, $oldId)->whereNotIn($permissionKey, $curricula)->get() as $row) {
            $db->table($tables['role_has_permissions'])->insertOrIgnore([...(array) $row, $roleKey => $targetId]);
        }
        $db->table($tables['model_has_roles'])->where($roleKey, $oldId)->delete();
        $db->table($tables['role_has_permissions'])->where($roleKey, $oldId)->delete();
        $db->table($tables['roles'])->where('id', $oldId)->delete();
    }
};
