<?php

namespace Tests\Feature;

use App\Models\Problem;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SyncTemplatedTagTest extends TestCase
{
	use DatabaseTransactions;

	/** @var list<string> */
	private array $createdFiles = [];

	protected function tearDown(): void
	{
		foreach ($this->createdFiles as $file) {
			@unlink($file);
			@rmdir(dirname($file));
		}

		parent::tearDown();
	}

	private function makeProblem(?string $templateFileName = null): Problem
	{
		$owner = User::create([
			"username" => "templated_tag_test_" . uniqid(),
			"email" => uniqid() . "@example.test",
			"password" => bcrypt("password"),
			"role_id" => 1,
		]);

		$problem = Problem::create([
			"name" => "templated_tag_test_" . uniqid(),
			"diff_cmd" => "diff",
			"diff_arg" => "-bB",
			"allow_practice" => true,
			"user_id" => $owner->id,
		]);

		if ($templateFileName !== null) {
			@mkdir($problem->get_directory_path(), 0777, true);
			$file = $problem->get_directory_path() . $templateFileName;
			file_put_contents($file, "int main() {}\n");
			$this->createdFiles[] = $file;
		}

		return $problem;
	}

	private function hasTemplatedTag(Problem $problem): bool
	{
		return $problem->tags()->where("text", "templated")->exists();
	}

	private function scheduledSyncEvent(): ?Event
	{
		return collect($this->app->make(Schedule::class)->events())
			->first(fn (Event $event): bool => $event->description === "sync_templated_tag");
	}

	public function test_sync_is_scheduled_daily(): void
	{
		$event = $this->scheduledSyncEvent();

		$this->assertNotNull($event);
		$this->assertSame("0 0 * * *", $event->expression);
	}

	public function test_scheduled_sync_tags_problems_with_template_and_untags_problems_without(): void
	{
		$problemWithTemplate = $this->makeProblem("template.cpp");
		$staleTaggedProblem = $this->makeProblem();
		$untaggedProblem = $this->makeProblem();
		$staleTaggedProblem->tags()->attach(Tag::firstOrCreate(["text" => "templated"])->id);

		$this->scheduledSyncEvent()->run($this->app);

		$this->assertTrue($this->hasTemplatedTag($problemWithTemplate));
		$this->assertFalse($this->hasTemplatedTag($staleTaggedProblem));
		$this->assertFalse($this->hasTemplatedTag($untaggedProblem));
	}

	public function test_sync_creates_the_templated_tag_when_missing(): void
	{
		Tag::where("text", "templated")->each(function (Tag $tag): void {
			$tag->problems()->detach();
			$tag->delete();
		});
		$problemWithTemplate = $this->makeProblem("template.cpp");

		$this->scheduledSyncEvent()->run($this->app);

		$this->assertSame(1, Tag::where("text", "templated")->count());
		$this->assertTrue($this->hasTemplatedTag($problemWithTemplate));
	}

	public function test_sync_is_idempotent(): void
	{
		$problemWithTemplate = $this->makeProblem("template.cpp");

		$this->scheduledSyncEvent()->run($this->app);
		$this->scheduledSyncEvent()->run($this->app);

		$this->assertSame(1, $problemWithTemplate->tags()->where("text", "templated")->count());
	}

	public function test_sync_ignores_public_template_without_template_cpp(): void
	{
		$problem = $this->makeProblem("template.public.cpp");

		$this->scheduledSyncEvent()->run($this->app);

		$this->assertFalse($this->hasTemplatedTag($problem));
	}

	public function test_sync_keeps_other_tags(): void
	{
		$problem = $this->makeProblem("template.cpp");
		$otherTag = Tag::firstOrCreate(["text" => "templated_tag_test_other"]);
		$problem->tags()->attach($otherTag->id);

		$this->scheduledSyncEvent()->run($this->app);

		$this->assertTrue($this->hasTemplatedTag($problem));
		$this->assertTrue($problem->tags()->where("tags.id", $otherTag->id)->exists());
	}
}
