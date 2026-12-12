<?php
namespace Tests\Feature;
use App\Models\User;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
class EmployeeLoginCrudTest extends TestCase
{
 use RefreshDatabase;
 public function test_employee_creation_edit_password_reset_login_disable_and_delete(): void
 {
  $admin=User::factory()->create(['role'=>'admin']);$team=Team::create(['name'=>'Sales','is_active'=>true]);
  $data=['name'=>'Employee','email'=>'employee@example.test','role'=>'sales_executive','team_id'=>$team->id,'assignment_capacity'=>100,'is_available'=>1,'password'=>'12345678','password_confirmation'=>'12345678'];
  $this->actingAs($admin)->post('/employees',$data)->assertSessionHasNoErrors();
  $employee=User::where('email',$data['email'])->firstOrFail();$this->assertTrue(Hash::check('12345678',$employee->password));
  $this->post('/logout');$this->post('/login',['email'=>$data['email'],'password'=>'wrong'])->assertSessionHasErrors('email');
  $this->post('/login',['email'=>$data['email'],'password'=>'12345678'])->assertRedirect('/leads');$this->assertAuthenticatedAs($employee);
  $this->get('/employees')->assertForbidden();$this->get('/leads')->assertOk();$this->post('/logout');
  $this->actingAs($admin);$data['name']='Updated Employee';$data['is_active']=1;$data['password']=$data['password_confirmation']='';
  $this->put('/employees/'.$employee->id,$data)->assertSessionHasNoErrors();$this->assertTrue(Hash::check('12345678',$employee->fresh()->password));
  $data['password']=$data['password_confirmation']='newpass8';
  $this->put('/employees/'.$employee->id,$data)->assertSessionHasNoErrors();$this->assertTrue(Hash::check('newpass8',$employee->fresh()->password));
  $audit=DB::table('audit_logs')->where('action','employee.updated')->pluck('changes')->implode('');$this->assertStringNotContainsString('newpass8',$audit);$this->assertStringNotContainsString('$2y$',$audit);
  $this->post('/logout');$this->post('/login',['email'=>$data['email'],'password'=>'12345678'])->assertSessionHasErrors('email');
  $this->post('/login',['email'=>$data['email'],'password'=>'newpass8'])->assertRedirect('/leads');$this->post('/logout');
  $this->actingAs($admin);$data['is_active']=0;$data['password']=$data['password_confirmation']='';
  $this->put('/employees/'.$employee->id,$data)->assertSessionHasNoErrors();$this->post('/logout');
  $this->post('/login',['email'=>$data['email'],'password'=>'newpass8'])->assertSessionHasErrors('email');$this->assertGuest();
  $this->actingAs($admin)->delete('/employees/'.$employee->id,['confirmed'=>1])->assertRedirect('/employees');$this->assertDatabaseMissing('users',['id'=>$employee->id]);
 }
 public function test_short_and_unconfirmed_password_updates_leave_hash_unchanged(): void
 {
  $admin=User::factory()->create(['role'=>'admin']);$employee=User::factory()->create();$hash=$employee->password;
  $data=['name'=>$employee->name,'email'=>$employee->email,'role'=>'sales_executive','assignment_capacity'=>100,'is_available'=>1,'is_active'=>1,'password'=>'1234567','password_confirmation'=>'1234567'];
  $this->actingAs($admin)->put('/employees/'.$employee->id,$data)->assertSessionHasErrors('password');
  $data['password']='newpass8';$this->put('/employees/'.$employee->id,$data)->assertSessionHasErrors('password');$this->assertSame($hash,$employee->fresh()->password);
 }
 public function test_login_page_has_employee_instructions_and_password_toggle(): void
 {
  $this->get('/login')->assertOk()->assertSee('Employees and administrators')->assertSee('Show password');
 }
}
