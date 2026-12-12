<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use App\Services\LeadImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class LeadImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_tab_delimited_facebook_export_imports_and_skips_duplicate_and_invalid_rows(): void
    {
        [$admin, $member] = $this->makeTeamMember();
        $file = UploadedFile::fake()->createWithContent(
            'sample.csv',
            "id\tcreated_time\tcampaign_name\tFULL_NAME\tPHONE\tEMAIL\tCOMPANY_NAME\n".
            "1\t2026-10-14\tAutumn Campaign\tFirst lead\t+91 98765 43210\t\tAcme\n".
            "2\t2026-10-14\tAutumn Campaign\tDuplicate\t+91 98765 43210\t\tAcme\n".
            "3\t2026-10-14\tAutumn Campaign\tInvalid email\t+91 98765 43211\tnot-an-email\tAcme\n"
        );

        $this->actingAs($admin)->post(route('imports.store'), [
            'upload' => $file,
            'default_source' => 'Facebook Ads',
            'assignee_id' => $member->id,
        ])->assertRedirect(route('leads.index'))
            ->assertSessionHas('notice', 'Import finished: 1 added, 1 duplicates skipped, 1 invalid rows skipped.');

        $this->assertDatabaseHas('leads', [
            'name' => 'First lead',
            'campaign' => 'Autumn Campaign',
            'source' => 'Facebook Ads',
            'inquiry' => 'Company: Acme',
            'assigned_user_id' => $member->id,
        ]);
        $this->assertDatabaseCount('leads', 1);
    }

    public function test_xml_xls_sample_format_can_be_parsed(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-test-xls-');
        $this->assertNotFalse($path);
        file_put_contents(
            $path,
            '<?xml version="1.0"?><Workbook xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet><Table><Row><Cell><Data ss:Type="String">FULL_NAME</Data></Cell><Cell><Data ss:Type="String">PHONE</Data></Cell></Row><Row><Cell><Data ss:Type="String">Sample</Data></Cell><Cell><Data ss:Type="String">+91 98765 43210</Data></Cell></Row></Table></Worksheet></Workbook>'
        );
        $uploaded = new UploadedFile($path, 'sample.xls', 'application/vnd.ms-excel', null, true);

        try {
            $rows = app(LeadImportService::class)->import(
                $uploaded,
                'Facebook Ads',
                User::factory()->create(['role' => 'member', 'team_id' => Team::create(['name' => 'XLS Team'])->id]),
                User::factory()->create(['role' => 'admin'])
            );
        } finally {
            @unlink($path);
        }

        $this->assertSame(['imported' => 1, 'duplicates' => 0, 'invalid' => 0], $rows);
        $this->assertDatabaseHas('leads', ['name' => 'Sample', 'source' => 'Facebook Ads']);
    }

    public function test_xlsx_shared_strings_import(): void
    {
        [$admin, $member] = $this->makeTeamMember();
        $path = tempnam(sys_get_temp_dir(), 'crm-test-xlsx-');
        $this->assertNotFalse($path);
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Leads" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>FULL_NAME</t></si><si><t>PHONE</t></si><si><t>Excel lead</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row><row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2" t="inlineStr"><is><t>+91 98765 43210</t></is></c></row></sheetData></worksheet>');
        $zip->close();
        $uploaded = new UploadedFile($path, 'sample.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        try {
            $response = $this->actingAs($admin)->post(route('imports.store'), [
                'upload' => $uploaded,
                'default_source' => 'Instagram',
                'assignee_id' => $member->id,
            ]);
        } finally {
            @unlink($path);
        }

        $response->assertRedirect(route('leads.index'));
        $this->assertDatabaseHas('leads', ['name' => 'Excel lead', 'source' => 'Instagram']);
    }

    private function makeTeamMember(): array
    {
        $team = Team::create(['name' => 'Import Team']);
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'member', 'team_id' => $team->id]);

        return [$admin, $member];
    }
}
