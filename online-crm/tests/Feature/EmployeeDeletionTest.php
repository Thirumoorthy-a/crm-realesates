<?php
namespace Tests\Feature;
use App\Models\User;
use App\Models\Team;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class EmployeeDeletionTest extends TestCase
{
 use RefreshDatabase;
 public function test_deletion_requires_confirmation_and_removes_account(): void
 {
  $admin=User::factory()->create(['role'=>'admin']);
  $employee=User::factory()->create();
  $this->actingAs($admin)->get('/employees')->assertOk()->assertSee('Actions')->assertSee('Delete');
  $this->get('/employees/'.$employee->id.'/delete')->assertOk()->assertSee('Delete employee?');
  $this->assertDatabaseHas('users',['id'=>$employee->id]);
  $this->delete('/employees/'.$employee->id)->assertSessionHasErrors('confirmed');
  $this->delete('/employees/'.$employee->id,['confirmed'=>1])->assertRedirect('/employees');
  $this->assertDatabaseMissing('users',['id'=>$employee->id]);
  $this->assertDatabaseHas('audit_logs',['action'=>'employee.deleted']);
 }
 public function test_self_super_admin_and_unauthorized_deletions_are_blocked(): void
 {
  $admin=User::factory()->create(['role'=>'admin']);$super=User::factory()->create(['role'=>'super_admin']);$member=User::factory()->create();
  $this->actingAs($admin)->delete('/employees/'.$admin->id,['confirmed'=>1])->assertForbidden();
  $this->delete('/employees/'.$super->id,['confirmed'=>1])->assertForbidden();
  $this->actingAs($member)->delete('/employees/'.$admin->id,['confirmed'=>1])->assertForbidden();
 }
 public function test_employee_with_leads_is_preserved(): void
 {
  $admin=User::factory()->create(['role'=>'admin']);$team=Team::create(['name'=>'Sales']);$member=User::factory()->create(['team_id'=>$team->id]);
  Lead::create(['name'=>'Buyer','phone'=>'9876543210','source'=>'Website','inquiry'=>'','campaign'=>'','email'=>'','team_id'=>$team->id,'assigned_user_id'=>$member->id]);
  $this->actingAs($admin)->delete('/employees/'.$member->id,['confirmed'=>1])->assertSessionHasErrors('employee');
  $this->assertDatabaseHas('users',['id'=>$member->id]);$this->assertDatabaseCount('leads',1);
 }
}
