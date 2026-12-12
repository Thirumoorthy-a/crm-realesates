<?php
namespace Tests\Feature;

use App\Models\Company;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CompanyTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_tree_shows_company_team_and_all_member_roles(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        Company::forceCreate(['id' => 1, 'name' => 'Murugan Company']);
        $team = Team::create(['name' => 'Plot Sales', 'is_active' => true]);
        User::factory()->create(['name' => 'Thiru Leader', 'role' => 'team_leader', 'team_id' => $team->id]);
        $member = User::factory()->create(['name' => 'Sales Person', 'team_id' => $team->id]);
        $this->actingAs($admin)->get('/teams')->assertOk()->assertSee('Murugan Company')->assertSee('Plot Sales')->assertSee('Thiru Leader')->assertSee('Sales Person')->assertDontSee('<label>Branch', false);
        $this->get('/employees?employee_id='.$member->id)->assertOk()->assertSee('Sales Person')->assertDontSee('Managed branches');
    }

    public function test_member_password_accepts_eight_and_rejects_seven_characters(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $team = Team::create(['name' => 'Sales', 'is_active' => true]);
        $data = ['name' => 'New Person', 'email' => 'person@example.test', 'team_id' => $team->id, 'password' => '1234567', 'password_confirmation' => '1234567'];
        $this->post('/teams/members', $data)->assertSessionHasErrors('password');
        $data['password'] = $data['password_confirmation'] = '12345678';
        $this->post('/teams/members', $data)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('12345678', User::where('email', $data['email'])->firstOrFail()->password));
    }
}
