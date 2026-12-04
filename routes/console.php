<?php

use App\Models\Problem;
use App\Models\Queue_item;
use App\Models\Tag;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->describe('Display an inspiring quote');

Schedule::call(function () {
    Queue_item::where('updated_at', '<', now()->subDays(1))->update(['processid' => null]);
})->daily()->name('release_stale_queue_items');

Schedule::call(function () {
    $templated_tag = Tag::firstOrCreate(['text' => 'templated']);
    $templated_problem_ids = Problem::query()->select('id')->cursor()
        ->filter(fn (Problem $problem) => file_exists($problem->get_directory_path().'template.cpp'))
        ->pluck('id')
        ->all();
    $templated_tag->problems()->sync($templated_problem_ids);
})->daily()->name('sync_templated_tag');
