<?php

namespace Tests\Feature;

use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Filament\Resources\ChildLearningPlans\Pages\CreateChildLearningPlan;
use App\Models\Admin;
use App\Models\Child;
use App\Models\ChildLearningPlan;
use App\Models\LearningPlan;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChildLearningPlanFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_child_select_is_searchable(): void
    {
        $this->actingAs($this->createSuperAdmin());

        $sara = Child::factory()->create(['name' => 'Sara Ahmed']);
        Child::factory()->create(['name' => 'Omar Khaled']);

        Livewire::test(CreateChildLearningPlan::class)
            ->assertFormFieldExists('child_id', function (Select $field) use ($sara): bool {
                $results = $field->getSearchResults('Sara');

                return $field->isSearchable()
                    && array_keys($results) === [$sara->id];
            });
    }

    public function test_plan_select_searches_arabic_and_english_names(): void
    {
        $this->actingAs($this->createSuperAdmin());

        $communication = $this->createPlan('Communication basics', 'أساسيات التواصل');
        $motor = $this->createPlan('Motor skills', 'المهارات الحركية');

        Livewire::test(CreateChildLearningPlan::class)
            ->assertFormFieldExists('learning_plan_id', function (Select $field) use ($communication, $motor): bool {
                return $field->isSearchable()
                    && array_keys($field->getSearchResults('Motor')) === [$motor->id]
                    && array_keys($field->getSearchResults('التواصل')) === [$communication->id]
                    && $field->getSearchResults('missing plan') === [];
            });
    }

    public function test_child_learning_plan_can_still_be_created(): void
    {
        $this->actingAs($this->createSuperAdmin());

        $child = Child::factory()->create();
        $plan = $this->createPlan('Communication basics', 'أساسيات التواصل');

        Livewire::test(CreateChildLearningPlan::class)
            ->fillForm([
                'child_id' => $child->id,
                'learning_plan_id' => $plan->id,
                'status' => ChildLearningPlanStatusEnum::cases()[0]->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(ChildLearningPlan::query()
            ->where('child_id', $child->id)
            ->where('learning_plan_id', $plan->id)
            ->exists());
    }

    private function createPlan(string $englishName, string $arabicName): LearningPlan
    {
        return LearningPlan::create([
            'name' => ['en' => $englishName, 'ar' => $arabicName],
            'autism_level' => AutismLevelEnum::MILD,
            'weekly_sessions_count' => 3,
            'phase_duration' => '3 months',
        ]);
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
