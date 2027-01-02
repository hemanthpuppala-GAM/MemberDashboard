<?php

use App\Models\Auth\Permission;
use App\Models\Auth\Role;
use Illuminate\Database\Migrations\Migration;

/** "Detox Viewer": a login that opens only the detox numbers. Admins get both detox permissions. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['view', 'edit'] as $action) {
            Permission::firstOrCreate(['name' => "detox.{$action}"], ['group' => 'detox', 'description' => ucfirst($action).' detox']);
        }
        $ids = Permission::where('group', 'detox')->pluck('id', 'name');
        Role::whereIn('name', ['super_admin', 'admin'])->get()->each(fn (Role $r) => $r->permissions()->syncWithoutDetaching($ids->values()));
        Role::firstOrCreate(['name' => 'detox_viewer'], ['display_name' => 'Detox Viewer', 'description' => 'Sees the detox journeys page only. Cannot change anything; no phone numbers or notes.', 'is_system' => true])
            ->permissions()->syncWithoutDetaching([$ids['detox.view']]);
    }

    public function down(): void
    {
        Role::where('name', 'detox_viewer')->whereDoesntHave('users')->get()->each->delete();
        Permission::where('group', 'detox')->get()->each->delete();
    }
};
