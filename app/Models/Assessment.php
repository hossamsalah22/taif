<?php

namespace App\Models;

use App\Enums\AssessmentStatusEnum;
use App\Enums\AutismLevelEnum;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Translatable\HasTranslations;

#[Guarded(['id'])]
class Assessment extends Model
{
    use HasFactory, HasTranslations;

    public array $translatable = ['title'];

    protected $casts = [
        'autism_level' => AutismLevelEnum::class,
        'status' => AssessmentStatusEnum::class,
    ];

    protected $with = ['questions'];

    public function questions()
    {
        return $this->hasMany(Question::class);
    }

    public function submissions()
    {
        return $this->hasMany(AssessmentSubmission::class);
    }

    /**
     * Create a new draft version with every question, option and attached file.
     */
    public function copyAsNewVersion(): self
    {
        return DB::transaction(function (): self {
            $copy = $this->replicate(['status', 'version', 'questions_count']);
            $copy->status = AssessmentStatusEnum::DRAFT->value;
            $copy->version = $this->version + 1;
            $copy->save();

            $this->questions()->with(['media', 'options.media'])->get()->each(function (Question $question) use ($copy): void {
                $questionCopy = $question->replicate(['assessment_id']);
                $questionCopy->assessment_id = $copy->id;
                $questionCopy->save();

                self::copyMedia($question, $questionCopy);

                $question->options->each(function (QuestionOption $option) use ($questionCopy): void {
                    $optionCopy = $option->replicate(['question_id']);
                    $optionCopy->question_id = $questionCopy->id;
                    $optionCopy->save();

                    self::copyMedia($option, $optionCopy);
                });
            });

            return $copy;
        });
    }

    /**
     * Copy all files from one record to another, keeping each file's collection and disk.
     */
    private static function copyMedia(HasMedia $source, HasMedia $target): void
    {
        foreach ($source->media()->orderBy('order_column')->get() as $media) {
            $media->copy($target, $media->collection_name, $media->disk);
        }
    }
}
