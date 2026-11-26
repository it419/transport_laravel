<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\EndToEndServer;

/** Strike & Settlement uploads end to end on a real PHP server: record with a notice, resolve with a settlement. */
beforeAll(fn () => EndToEndServer::start());
afterAll(fn () => EndToEndServer::stop());

beforeEach(function () {
    DB::table('strike_settlement')->where('description', 'like', 'E2E %')->delete(); // left by a crashed run
    $this->staffId = EndToEndServer::signInUser();
    $this->zone = (int) DB::table('zone')->max('zone_id') + 1;
    DB::table('zone')->insert(['id' => (int) DB::table('zone')->max('id') + 1, 'zone_id' => $this->zone, 'zone' => 'E2E Zone', 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
    $this->academy = (int) DB::table('academy')->max('academy_id') + 1;
    DB::table('academy')->insert(['academy_id' => $this->academy, 'erp_academy_id' => 0, 'academy' => 'E2E Academy', 'zone_id' => $this->zone, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
});

afterEach(function () {
    DB::table('strike_settlement')->where('description', 'like', 'E2E %')->delete();
    DB::table('academy')->where('academy_id', $this->academy)->delete();
    DB::table('zone')->where('zone_id', $this->zone)->delete();
    EndToEndServer::removeUser();
});

it('records a strike with a notice, then resolves it with a settlement document', function () {
    $page = visit(EndToEndServer::BASE.'/login/password');
    EndToEndServer::signIn($page)->navigate(EndToEndServer::BASE.'/strike-settlement/create')
        ->select('#zoneId', (string) $this->zone)
        ->wait(1)
        ->select('#academyId', (string) $this->academy)
        ->type('#description', 'E2E drivers stopped work');
    EndToEndServer::pickFile($page, '#document', 'Strike Notice.pdf', "%PDF-1.4\nnotice\n%%EOF", 'application/pdf');
    EndToEndServer::waitForUpload($page, '#document');
    $page->press('Save strike')->waitForText('Record saved successfully')->assertSee('E2E Academy');

    $id = (int) DB::table('strike_settlement')->where('description', 'E2E drivers stopped work')->value('settlement_id');
    $page->click('button[wire\:click="confirmResolve('.$id.')"]')
        ->waitForText('Mark strike resolved')
        ->type('#resolve-remarks', 'Salary released, work resumed');
    EndToEndServer::pickFile($page, '#settlement-document', 'Settlement.pdf', "%PDF-1.4\nsettled\n%%EOF", 'application/pdf');
    EndToEndServer::waitForUpload($page, '#settlement-document');
    $page->click('[wire\:click="saveResolve"]')
        ->waitForText('Marked as resolved successfully')
        ->assertSee('Resolved')
        ->assertNoJavaScriptErrors();

    $row = DB::table('strike_settlement')->where('settlement_id', $id)->first();
    expect($row)->toMatchArray(['resolved_status' => 1, 'resolved_remarks' => 'Salary released, work resumed', 'resolved_by' => $this->staffId, 'created_by' => $this->staffId])
        ->and(file_get_contents(EndToEndServer::uploadsDir().'/strikesettlement/document/'.$row->document))->toContain('notice')
        ->and(file_get_contents(EndToEndServer::uploadsDir().'/strikesettlement/settlement_document/'.$row->settlement_document))->toContain('settled')
        ->and($row->document)->toEndWith('_StrikeNotice.pdf');
});
