<?php

namespace Tests\Feature;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionsSelectAllTest extends TestCase
{
    use RefreshDatabase;

    public function test_unticking_one_permission_turns_select_all_off(): void
    {
        $this->actingAs($this->createSuperAdmin());

        $page = Livewire::test(CreateRole::class)
            ->set('data.select_all', true);

        [$field, $permissions] = $this->firstPermissionList($page->get('data'));

        $page->set("data.{$field}", array_slice($permissions, 1))
            ->assertSet('data.select_all', false);
    }

    public function test_saving_after_unticking_one_permission_leaves_it_out(): void
    {
        $this->actingAs($this->createSuperAdmin());

        $page = Livewire::test(CreateRole::class)
            ->set('data.name', 'Specialist')
            ->set('data.select_all', true);

        [$field, $permissions] = $this->firstPermissionList($page->get('data'));
        $removed = $permissions[0];

        $page->set("data.{$field}", array_slice($permissions, 1))
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::findByName('Specialist', 'web');

        $saved = $role->permissions->pluck('name');

        $this->assertNotContains($removed, $saved);
        $this->assertContains($permissions[1], $saved);
        $this->assertCount(collect($page->get('data'))->filter(fn ($value): bool => is_array($value))->flatten()->count(), $saved);
    }

    public function test_permission_counter_shows_selected_out_of_total(): void
    {
        $this->actingAs($this->createSuperAdmin());

        $page = Livewire::test(CreateRole::class)
            ->set('data.select_all', true);

        [$field, $permissions] = $this->firstPermissionList($page->get('data'));
        $total = collect($page->get('data'))->filter(fn ($value): bool => is_array($value))->flatten()->count();

        $page->set("data.{$field}", array_slice($permissions, 1))
            ->assertSee(__(':selected of :total permissions selected', ['selected' => $total - 1, 'total' => $total]));
    }

    public function test_editing_a_full_role_and_unticking_one_permission_saves_it_without_that_permission(): void
    {
        $this->actingAs($this->createSuperAdmin());

        Livewire::test(CreateRole::class)
            ->set('data.name', 'Supervisor')
            ->set('data.select_all', true)
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::findByName('Supervisor', 'web');
        $total = $role->permissions()->count();

        $page = Livewire::test(EditRole::class, ['record' => $role->id])
            ->assertSet('data.select_all', true);

        [$field, $permissions] = $this->firstPermissionList($page->get('data'));
        $removed = $permissions[0];

        $page->set("data.{$field}", array_slice($permissions, 1))
            ->assertSet('data.select_all', false)
            ->assertSee(__(':selected of :total permissions selected', ['selected' => $total - 1, 'total' => $total]))
            ->call('save')
            ->assertHasNoFormErrors();

        $role->refresh();
        $this->assertSame($total - 1, $role->permissions()->count());
        $this->assertFalse($role->hasPermissionTo($removed));

        Livewire::test(EditRole::class, ['record' => $role->id])
            ->assertSet('data.select_all', false)
            ->assertSee(__(':selected of :total permissions selected', ['selected' => $total - 1, 'total' => $total]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: list<string>}
     */
    private function firstPermissionList(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value) && count($value) > 1) {
                return [$key, array_values($value)];
            }
        }

        $this->fail('No permission checkbox list was filled by "select all".');
    }

    private function createSuperAdmin(): Admin
    {
        $admin = Admin::create([
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'phone' => '500000001',
            'password' => 'password',
            'is_active' => true,
        ]);

        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));

        return $admin;
    }
}
