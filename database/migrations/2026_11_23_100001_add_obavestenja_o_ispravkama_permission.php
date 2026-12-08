<?php

use App\Services\ObavestenjeOIspravci;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Дозвола за шаблоне обавештења и слање мејла корисницима радног места. Super Admin је
     * добија одмах, а осталим улогама се додељује ручно (Улоге → измени → таб „Остало").
     *
     * Дозвола се уписује изричито јер config/filament-shield.php има
     * super_admin.define_via_gate => false.
     */
    public function up(): void
    {
        $permission = Permission::firstOrCreate([
            'name' => ObavestenjeOIspravci::PERMISSION,
            'guard_name' => 'web',
        ]);

        Role::where('name', 'Super Admin')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', ObavestenjeOIspravci::PERMISSION)
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
