<?php

namespace Tests\Feature;

use App\Services\ReleaseNotesService;
use Tests\TestCase;

/** The Thai notes that ship with each release (docs/plans/update-flow.md section 3). */
class ReleaseNotesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/releases-'.uniqid());
        mkdir($this->dir, 0777, true);
        config(['rdu.releases_path' => $this->dir, 'rdu.version' => '0.2.0']);
    }

    private function note(string $version, string $text): void
    {
        file_put_contents($this->dir.'/'.$version.'.md', $text);
    }

    public function test_reads_the_date_and_splits_sections_by_heading(): void
    {
        $this->note('0.2.0', "---\ndate: 2026-12-23\nsummary: ชุดเครื่องมือเภสัชกร\n---\n## สิ่งใหม่\n- **เคสที่ต้องทบทวน** ดูรายเคสได้\n\n## ต้องทำหลังอัปเดต\n1. ให้สิทธิ์อ่านตาราง\n");

        $notes = app(ReleaseNotesService::class)->current();

        $this->assertSame('0.2.0', $notes['version']);
        $this->assertSame('2026-12-23', $notes['date']->toDateString());
        $this->assertSame(['สิ่งใหม่', 'ต้องทำหลังอัปเดต'], array_column($notes['sections'], 'title'));
        $this->assertFalse($notes['sections'][0]['todo']);
        $this->assertTrue($notes['sections'][1]['todo']);
        $this->assertStringContainsString('<strong>เคสที่ต้องทบทวน</strong>', $notes['sections'][0]['html']);
        $this->assertStringContainsString('<li>ให้สิทธิ์อ่านตาราง</li>', $notes['sections'][1]['html']);
    }

    public function test_html_and_script_links_in_a_note_are_not_passed_through(): void
    {
        $this->note('0.2.0', "---\ndate: 2026-12-23\n---\n## สิ่งใหม่\n- ปกติ <script>alert(1)</script> [คลิก](javascript:alert(1))\n");

        $html = app(ReleaseNotesService::class)->current()['sections'][0]['html'];

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('ปกติ', $html);
    }

    public function test_there_are_no_notes_without_a_file_or_a_known_version(): void
    {
        $service = app(ReleaseNotesService::class);
        $this->assertNull($service->current());

        $this->note('0.2.0', "## สิ่งใหม่\n- x\n");
        config(['rdu.version' => '']);
        $this->assertNull($service->current());
    }

    public function test_a_version_that_is_not_plain_numbers_never_reaches_the_file_system(): void
    {
        file_put_contents(dirname($this->dir).'/secret.md', "## สิ่งใหม่\n- ลับ\n");

        $this->assertNull(app(ReleaseNotesService::class)->for('../secret'));
        $this->assertNull(app(ReleaseNotesService::class)->for('0.2'));
    }

    public function test_a_version_with_a_trailing_newline_is_not_a_version(): void
    {
        $this->note('0.2.0', "## สิ่งใหม่\n- x\n");

        $this->assertNull(app(ReleaseNotesService::class)->for("0.2.0\n"));
    }

    public function test_two_sections_with_the_same_heading_are_both_kept(): void
    {
        $this->note('0.2.0', "## สิ่งใหม่\n- หนึ่ง\n\n## สิ่งใหม่\n- สอง\n");

        $sections = app(ReleaseNotesService::class)->current()['sections'];

        $this->assertCount(2, $sections);
        $this->assertStringContainsString('หนึ่ง', $sections[0]['html']);
        $this->assertStringContainsString('สอง', $sections[1]['html']);
    }

    public function test_a_note_without_front_matter_still_reads(): void
    {
        $this->note('0.2.0', "## สิ่งใหม่\n- x\n");

        $notes = app(ReleaseNotesService::class)->current();

        $this->assertNull($notes['date']);
        $this->assertSame('', $notes['summary']);
    }

    public function test_earlier_releases_come_newest_first_compared_as_numbers(): void
    {
        $this->note('0.2.0', "---\ndate: 2026-12-23\n---\n## สิ่งใหม่\n- x\n");
        $this->note('0.9.0', "---\ndate: 2026-12-01\nsummary: เก้า\n---\n## สิ่งใหม่\n- x\n");
        $this->note('0.10.0', "---\ndate: 2026-12-10\nsummary: สิบ\n---\n## สิ่งใหม่\n- x\n");
        $this->note('0.1.0', "---\ndate: 2026-11-01\nsummary: แรก\n---\n## สิ่งใหม่\n- x\n");
        config(['rdu.version' => '0.10.0']);

        $earlier = app(ReleaseNotesService::class)->earlier();

        $this->assertSame(['0.9.0', '0.2.0', '0.1.0'], array_column($earlier, 'version'));
        $this->assertSame('เก้า', $earlier[0]['summary']);
    }
}
