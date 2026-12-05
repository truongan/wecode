<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TomSelectTest extends TestCase
{
	use DatabaseTransactions;

	private function makeUser(int $roleId): User
	{
		return User::create([
			"username" => "tomselect_test_" . uniqid(),
			"email" => uniqid() . "@example.test",
			"password" => bcrypt("password"),
			"role_id" => $roleId,
		]);
	}

	/**
	 * @return array<string, array{0: int, 1: string}>
	 */
	public static function tomSelectPageProvider(): array
	{
		return [
			"problems list" => [1, "problems.index"],
			"problems create" => [1, "problems.create"],
			"assignments list" => [1, "assignments.index"],
			"assignments create" => [1, "assignments.create"],
		];
	}

	#[DataProvider("tomSelectPageProvider")]
	public function test_pages_load_the_synced_tom_select_bundle(int $roleId, string $routeName): void
	{
		$response = $this->actingAs($this->makeUser($roleId))->get(route($routeName));

		$response->assertOk();
		foreach (["assets/tom-select/tom-select.complete.min.js", "assets/tom-select/tom-select.bootstrap5.min.css"] as $asset) {
			$response->assertSee($asset, false);
			$this->assertFileExists(public_path($asset));
		}
		$response->assertSee("new TomSelect(", false);
		$response->assertDontSee("slimselect", false);
	}
}
