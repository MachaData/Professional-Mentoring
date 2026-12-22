<?php

namespace Tests\Feature;

use App\Mail\TemplatedMail;
use App\Models\Program;
use App\Services\EmailImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmailImagesAndFieldVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_inline_images_get_a_fresh_absolute_url_from_their_stored_path(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('email-templates/banner.png', 'png');

        // src frozen with a stale host (old APP_URL) and a fixed height.
        $html = '<p><img src="http://localhost/storage/email-templates/banner.png" data-id="email-templates/banner.png" height="300" style="width: 512px; height: 300px"></p>';

        $out = EmailImages::normalize($html);

        $this->assertStringContainsString('src="'.route('storage.public', ['path' => 'email-templates/banner.png']).'"', $out);
        $this->assertStringNotContainsString('http://localhost/storage', $out);
        $this->assertStringContainsString('max-width:100%', $out);
        $this->assertStringContainsString('height:auto', $out);
        $this->assertStringNotContainsString('height: 300px', $out);
    }

    public function test_storage_urls_without_data_id_are_also_rewritten(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('email-templates/a b.jpg', 'jpg');

        $out = EmailImages::normalize('<img src="https://old.example.com/storage/email-templates/a%20b.jpg">');

        $this->assertStringContainsString(route('storage.public', ['path' => 'email-templates/a b.jpg']), $out);
    }

    public function test_external_images_keep_their_src(): void
    {
        $out = EmailImages::normalize('<img src="https://cdn.example.com/logo.png" alt="x">');

        $this->assertStringContainsString('src="https://cdn.example.com/logo.png"', $out);
    }

    public function test_sent_mail_contains_the_normalized_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('email-templates/banner.png', 'png');

        $html = (new TemplatedMail('s', '<p><img src="blob:temp" data-id="email-templates/banner.png"></p>'))->render();

        $this->assertStringContainsString(route('storage.public', ['path' => 'email-templates/banner.png']), $html);
        $this->assertStringNotContainsString('blob:temp', $html);
    }

    public function test_field_visible_to_participant_is_never_internal(): void
    {
        $field = Program::firstOrFail()->sessions()->firstOrFail()->customFields()->firstOrFail();

        $field->update(['is_visible_to_participant' => true, 'is_internal' => true]);
        $this->assertFalse($field->fresh()->is_internal);

        $field->update(['is_visible_to_participant' => false]);
        $this->assertTrue($field->fresh()->is_internal);
    }
}
