<?php

namespace Tests\Feature;

use App\Enums\AssessmentStatusEnum;
use App\Enums\AutismLevelEnum;
use App\Filament\Resources\Assessments\AssessmentResource;
use App\Filament\Resources\Assessments\Pages\ListAssessments;
use App\Filament\Resources\Assessments\Pages\ViewAssessment;
use App\Models\Admin;
use App\Models\Assessment;
use App\Models\Question;
use App\Models\QuestionOption;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAssessmentPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->createSuperAdmin(), 'web');
    }

    public function test_view_opens_the_assessment_on_its_own_page(): void
    {
        $assessment = $this->createAssessment(AssessmentStatusEnum::ACTIVE);
        $viewUrl = AssessmentResource::getUrl('view', ['record' => $assessment]);

        Livewire::test(ListAssessments::class)
            ->assertActionHasUrl(TestAction::make('view')->table($assessment), $viewUrl);

        app()->setLocale('ar');

        $this->get($viewUrl)
            ->assertOk()
            ->assertSee('عرض التقييم');
    }

    public function test_only_a_draft_can_be_edited_from_its_page(): void
    {
        $active = $this->createAssessment(AssessmentStatusEnum::ACTIVE);
        $draft = $this->createAssessment(AssessmentStatusEnum::DRAFT);

        Livewire::test(ViewAssessment::class, ['record' => $active->id])
            ->assertActionHidden('edit');

        Livewire::test(ViewAssessment::class, ['record' => $draft->id])
            ->assertActionVisible('edit')
            ->assertActionHasUrl('edit', AssessmentResource::getUrl('edit', ['record' => $draft]));
    }

    public function test_continue_editing_links_to_the_draft_whatever_page_the_list_was_on(): void
    {
        $draft = $this->createAssessment(AssessmentStatusEnum::DRAFT);

        Livewire::withHeaders(['referer' => AssessmentResource::getUrl('index', ['page' => 2])])
            ->test(ListAssessments::class)
            ->assertActionHasUrl(TestAction::make('edit_draft')->table($draft), AssessmentResource::getUrl('edit', ['record' => $draft]));
    }

    public function test_new_version_copies_every_file_including_audio(): void
    {
        Storage::fake('public');

        $assessment = $this->createAssessment(AssessmentStatusEnum::ACTIVE);
        $question = Question::create([
            'assessment_id' => $assessment->id,
            'prompt' => ['en' => 'Listen', 'ar' => 'استمع'],
            'exercise_type' => 'audio_flashcards',
            'order' => 1,
        ]);
        $question->addMedia($this->fakeMp3('prompt.mp3'))->toMediaCollection('question_audio');
        $question->addMedia(UploadedFile::fake()->image('thumb.png'))->toMediaCollection('video_thumbnail');
        $question->addMedia(UploadedFile::fake()->image('extra.png'))->toMediaCollection('distractors');

        $option = QuestionOption::create(['question_id' => $question->id, 'order' => 1, 'is_correct' => true]);
        $option->addMedia(UploadedFile::fake()->image('card.png'))->toMediaCollection('image');
        $option->addMedia($this->fakeMp3('card.mp3'))->toMediaCollection('audio');

        Livewire::test(ListAssessments::class)
            ->callAction(TestAction::make('create_new_version')->table($assessment));

        $copy = Assessment::query()->whereKeyNot($assessment->id)->sole();
        $this->assertSame(AssessmentStatusEnum::DRAFT, $copy->status);
        $this->assertSame($assessment->fresh()->version + 1, $copy->version);

        $copiedQuestion = $copy->questions()->sole();
        foreach (['question_audio', 'video_thumbnail', 'distractors'] as $collection) {
            $media = $copiedQuestion->getFirstMedia($collection);
            $this->assertNotNull($media, "Question {$collection} was not copied.");
            Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
        }

        $copiedOption = $copiedQuestion->options()->sole();
        $this->assertTrue((bool) $copiedOption->is_correct);
        foreach (['image', 'audio'] as $collection) {
            $media = $copiedOption->getFirstMedia($collection);
            $this->assertNotNull($media, "Option {$collection} was not copied.");
            Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
        }

        $this->assertCount(3, $question->fresh()->media, 'The original question must keep its files.');
        $this->assertCount(2, $option->fresh()->media, 'The original option must keep its files.');
    }

    private function fakeMp3(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x64".str_repeat("\x00", 413), 20));
    }

    private function createAssessment(AssessmentStatusEnum $status): Assessment
    {
        return Assessment::create([
            'autism_level' => AutismLevelEnum::MILD->value,
            'title' => ['en' => 'Screening', 'ar' => 'فحص'],
            'status' => $status->value,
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
