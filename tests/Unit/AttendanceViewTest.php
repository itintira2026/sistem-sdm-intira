<?php

namespace Tests\Unit;

use Illuminate\Support\ViewErrorBag;
use Tests\Support\AttendanceFixture;
use Tests\TestCase;

class AttendanceViewTest extends TestCase
{
    public function test_upload_errors_remain_visible_outside_the_selected_detail_panel(): void
    {
        $this->withoutVite();
        foreach (['photo_outfit' => 'outfit', 'foto.0' => 'closing'] as $field => $panel) {
            $data = AttendanceFixture::data($panel === 'closing' ? 'after' : 'before');
            $this->actingAs($data['user']);
            view()->share('errors', (new ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag([$field => 'File contoh tidak valid.'])));
            $html = view('attendance.index', $data)->render();
            $this->assertStringContainsString('data-initial-panel="'.$panel.'"', $html);
            $doc = new \DOMDocument;
            @$doc->loadHTML(preg_replace('~<script\b[^>]*>.*?</script>~s', '', $html));
            $xpath = new \DOMXPath($doc);
            $alerts = $xpath->query('//*[@role="alert"]');
            $this->assertCount(1, $alerts);
            $this->assertCount(0, $xpath->query('ancestor::*[@hidden]', $alerts[0]));
            $this->assertStringContainsString('File contoh tidak valid.', $alerts[0]->textContent);
        }
    }

    public function test_frontend_keeps_the_existing_form_contract_and_action_availability(): void
    {
        $this->withoutVite();
        view()->share('errors', new ViewErrorBag);
        foreach (['before' => ['CHECK_IN'], 'after' => ['CHECK_OUT', 'ISTIRAHAT_OUT'], 'break' => ['ISTIRAHAT_IN'], 'returned' => ['CHECK_OUT', 'ISTIRAHAT_OUT'], 'complete' => []] as $state => $enabled) {
            $data = AttendanceFixture::data($state);
            $this->actingAs($data['user']);
            $html = view('attendance.index', $data)->render();
            $html = preg_replace('~<script\b[^>]*>.*?</script>~s', '', $html);
            $doc = new \DOMDocument;
            @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
            $xpath = new \DOMXPath($doc);
            $forms = $xpath->query('//form[@id="attendanceForm"]');
            $this->assertCount(1, $forms);
            $this->assertSame('POST', $forms[0]->getAttribute('method'));
            $this->assertSame(route('absensi.store'), $forms[0]->getAttribute('action'));
            $this->assertSame('multipart/form-data', $forms[0]->getAttribute('enctype'));
            $dialogs = $xpath->query('//dialog[@data-checkout-dialog]');
            $this->assertCount(1, $dialogs);
            $this->assertCount(0, $xpath->query('ancestor::form', $dialogs[0]));
            $confirmation = $xpath->query('//input[@id="checkout-confirmation"]');
            $this->assertCount(1, $confirmation);
            $this->assertFalse($confirmation[0]->hasAttribute('name'));
            $this->assertCount(1, $xpath->query('//dialog//*[@data-checkout-confirm and @disabled]'));
            foreach (['_token', 'latitude', 'longitude', 'photo', 'status', 'photo_outfit'] as $name) {
                $this->assertCount(1, $xpath->query('//form[@id="attendanceForm"]//*[@name="'.$name.'"]'), $state.': '.$name);
            }
            foreach (['video', 'canvas', 'cameraActive', 'cameraError', 'cameraPlaceholder', 'faceVerifyStatus', 'locationStatus', 'loadingOverlay'] as $id) {
                $this->assertCount(1, $xpath->query('//*[@id="'.$id.'"]'), $state.': '.$id);
            }
            $buttons = $xpath->query('//*[@data-attendance-action]');
            $this->assertCount(count($enabled), $buttons, $state);
            $rendered = [];
            foreach ($buttons as $button) {
                $status = $button->getAttribute('data-attendance-action');
                $rendered[] = $status;
                $this->assertSame(in_array($status, $enabled, true), ! $button->hasAttribute('disabled'), $state.': '.$status);
                $this->assertSame('button', $button->getAttribute('type'));
                $this->assertStringContainsString("'".$status."'", $button->getAttribute('onclick'));
            }
            $this->assertSame($enabled, $rendered, $state);
            $completed = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " attendance-complete ")]');
            $this->assertCount($state === 'complete' ? 1 : 0, $completed);
            if ($state === 'complete') {
                $this->assertSame('status', $completed[0]->getAttribute('role'));
                $this->assertStringContainsString('Absensi hari ini selesai', $completed[0]->textContent);
            }
            $closing = $xpath->query('//form[@id="attendanceForm"]//*[@name="kategori[]"]');
            $this->assertCount(in_array('CHECK_OUT', $enabled, true) ? 1 : 0, $closing);
            if ($closing->length) {
                $this->assertTrue($closing[0]->hasAttribute('disabled'));
            }
        }
    }

    public function test_optional_panels_keep_uploads_inside_the_same_form(): void
    {
        $this->withoutVite();
        view()->share('errors', new ViewErrorBag);
        foreach (['before', 'after'] as $state) {
            $data = AttendanceFixture::data($state);
            $this->actingAs($data['user']);
            $html = view('attendance.index', $data)->render();
            if ($state === 'before') {
                $this->assertStringContainsString('Maks 5MB', $html);
            }
            $html = preg_replace('~<script\b[^>]*>.*?</script>~s', '', $html);
            $doc = new \DOMDocument;
            @$doc->loadHTML($html);
            $xpath = new \DOMXPath($doc);
            $files = $xpath->query('//input[@type="file"]');
            $this->assertCount(1, $files);
            foreach ($files as $input) {
                $this->assertCount(1, $xpath->query('ancestor::form[@id="attendanceForm"]', $input));
            }
        }
    }
}
