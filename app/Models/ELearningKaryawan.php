<?php

namespace App\Models;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Legacy entry-point model preserved for `Route::resource('e-learning-karyawan', ...)`.
 * Domain data lives in the isolated `App\Models\ELearning\*` models.
 */
class ELearningKaryawan extends Model
{
    protected $table = 'e_learning_karyawans';

    public static function assignmentsForUser(User $user): Builder
    {
        return ELearningAssignment::query()->where('user_id', $user->id);
    }

    public static function activeModules(): Builder
    {
        return ELearningModule::query()->active();
    }

    public static function publishedCourses(): Builder
    {
        return ELearningCourse::query()->active()->published();
    }
}
