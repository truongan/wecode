<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Language;
use App\Models\Lop;
use App\Models\Problem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AssignmentRandomProblemOrderTest extends TestCase
{
	use DatabaseTransactions;

	private function make_user(int $role_id): User
	{
		return User::create([
			"username" => "rand_order_test_" . uniqid(),
			"email" => uniqid() . "@example.test",
			"password" => bcrypt("password"),
			"role_id" => $role_id,
		]);
	}

	/**
	 * @return array{0: Assignment, 1: list<string>}
	 */
	private function make_assignment(User $owner, User $student, bool $random_problem_order): array
	{
		$assignment = Assignment::create([
			"name" => "rand_order_test_" . uniqid(),
			"user_id" => $owner->id,
			"open" => 1,
			"score_board" => 1,
			"start_time" => now()->subDay(),
			"finish_time" => now()->addDay(),
			"extra_time" => 0,
			"random_problem_order" => $random_problem_order,
		]);

		$names = [];
		foreach (range(1, 8) as $ordering) {
			$problem = Problem::create([
				"name" => "rand_order_test_" . uniqid(),
				"diff_cmd" => "diff",
				"diff_arg" => "-bB",
				"allow_practice" => false,
				"user_id" => $owner->id,
			]);
			$names[] = "rand_problem_$ordering";
			$assignment->problems()->attach($problem->id, ["problem_name" => "rand_problem_$ordering", "score" => 10, "ordering" => $ordering]);
		}

		$lop = Lop::create(["name" => "rand_order_test_" . uniqid(), "open" => 0]);
		$lop->users()->attach($student->id);
		$assignment->lops()->attach($lop->id);

		return [$assignment, $names];
	}

	/**
	 * @return list<string>
	 */
	private function shown_order(User $user, Assignment $assignment): array
	{
		$html = $this->actingAs($user)
			->get(route("assignments.show", ["assignment" => $assignment->id, "problem_id" => 0]))
			->assertOk()
			->getContent();
		preg_match_all('/>(rand_problem_\d+)<\/a/', $html, $matches);

		return $matches[1];
	}

	public function test_student_sees_a_stable_shuffled_order_when_enabled(): void
	{
		$admin = $this->make_user(1);
		$student = $this->make_user(4);
		[$assignment, $names] = $this->make_assignment($admin, $student, true);

		$first_load = $this->shown_order($student, $assignment);

		$this->assertEqualsCanonicalizing($names, $first_load);
		$this->assertNotSame($names, $first_load);
		$this->assertSame($first_load, $this->shown_order($student, $assignment));
	}

	public function test_admin_sees_the_assignment_order_when_enabled(): void
	{
		$admin = $this->make_user(1);
		$student = $this->make_user(4);
		[$assignment, $names] = $this->make_assignment($admin, $student, true);

		$this->assertSame($names, $this->shown_order($admin, $assignment));
	}

	public function test_student_sees_the_assignment_order_when_disabled(): void
	{
		$admin = $this->make_user(1);
		$student = $this->make_user(4);
		[$assignment, $names] = $this->make_assignment($admin, $student, false);

		$this->assertSame($names, $this->shown_order($student, $assignment));
	}

	public function test_store_and_update_save_the_option(): void
	{
		$admin = $this->make_user(1);
		$input = [
			"name" => "rand_order_test_" . uniqid(),
			"extra_time" => "0",
			"start_time_date" => "2026-01-01",
			"start_time_time" => "00:00:00",
			"finish_time_date" => "2026-12-31",
			"finish_time_time" => "00:00:00",
			"language_ids" => [Language::first()->id],
			"problem_id" => [-1],
			"problem_name" => [""],
			"problem_score" => [0],
		];

		$this->actingAs($admin)
			->post(route("assignments.store"), $input + ["random_problem_order" => "1"])
			->assertSessionHasNoErrors();
		$assignment = Assignment::where("user_id", $admin->id)->latest("id")->first();
		$this->assertTrue((bool) $assignment->random_problem_order);

		$this->actingAs($admin)->put(route("assignments.update", $assignment), $input)->assertSessionHasNoErrors();
		$this->assertFalse((bool) $assignment->fresh()->random_problem_order);
	}
}
