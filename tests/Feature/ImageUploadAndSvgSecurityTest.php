<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\Contact;
use App\Models\Invoice;
use App\Services\ContactCacheService;
use App\Services\InvoiceCacheService;
use App\Services\PublicImageStorageService;
use App\Services\SvgSanitizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class ImageUploadAndSvgSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear();
        Storage::fake('public');
    }

    public function test_can_upload_replace_and_delete_company_logo_in_jpg_png_and_clean_svg(): void
    {
        // Initially null
        $this->getJson('/api/v1/settings/company')
            ->assertOk()
            ->assertJsonPath('data.company_logo_url', null);

        // 1. Upload PNG logo
        $pngFile = UploadedFile::fake()->image('company-logo.png', 240, 80);
        $pngResponse = $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $pngFile,
        ])->assertOk();

        $pngUrl = $pngResponse->json('data.company_logo_url');
        $this->assertStringStartsWith('/storage/company/', $pngUrl);
        $this->assertStringEndsWith('.png', $pngUrl);

        $pngRelativePath = ltrim(str_replace('/storage/', '', $pngUrl), '/');
        Storage::disk('public')->assertExists($pngRelativePath);

        // 2. Replace with JPG logo -> old PNG must be deleted
        $jpgFile = UploadedFile::fake()->image('company-logo.jpg', 300, 100);
        $jpgResponse = $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $jpgFile,
        ])->assertOk();

        $jpgUrl = $jpgResponse->json('data.company_logo_url');
        $jpgRelativePath = ltrim(str_replace('/storage/', '', $jpgUrl), '/');
        Storage::disk('public')->assertExists($jpgRelativePath);
        Storage::disk('public')->assertMissing($pngRelativePath);

        // 3. Replace with clean SVG logo -> old JPG must be deleted
        $cleanSvg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40" width="120" height="40">
    <defs>
        <linearGradient id="brandGrad" x1="0%" y1="0%" x2="100%" y2="0%">
            <stop offset="0%" stop-color="#3157D5"/>
            <stop offset="100%" stop-color="#16845B"/>
        </linearGradient>
        <symbol id="badge" viewBox="0 0 20 20">
            <circle cx="10" cy="10" r="8" fill="url(#brandGrad)"/>
        </symbol>
    </defs>
    <rect x="0" y="0" width="120" height="40" rx="6" fill="#FFFFFF"/>
    <use href="#badge" x="8" y="10" width="20" height="20"/>
    <text x="36" y="25" fill="#17202A" font-size="14" font-weight="600">FedaCash</text>
</svg>
SVG;

        $svgFile = UploadedFile::fake()->createWithContent('brand.svg', $cleanSvg);
        $svgResponse = $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $svgFile,
        ])->assertOk();

        $svgUrl = $svgResponse->json('data.company_logo_url');
        $this->assertStringEndsWith('.svg', $svgUrl);
        $svgRelativePath = ltrim(str_replace('/storage/', '', $svgUrl), '/');
        Storage::disk('public')->assertExists($svgRelativePath);
        Storage::disk('public')->assertMissing($jpgRelativePath);

        // 4. Delete company logo
        $this->deleteJson('/api/v1/settings/company/logo')
            ->assertOk()
            ->assertJsonPath('data.company_logo_url', null);

        Storage::disk('public')->assertMissing($svgRelativePath);
        $this->assertNull(CompanySetting::singleton()->fresh()->company_logo_path);
    }

    public function test_can_upload_replace_and_delete_contact_profile_image_via_dedicated_endpoints_and_cleanup_on_contact_delete(): void
    {
        $contact = Contact::factory()->create();

        // Upload PNG avatar
        $firstAvatar = UploadedFile::fake()->image('avatar-1.png', 128, 128);
        $uploadRes = $this->postJson("/api/v1/contacts/{$contact->id}/profile-image", [
            'profile_image' => $firstAvatar,
        ])->assertOk();

        $firstUrl = $uploadRes->json('data.profile_image_url');
        $this->assertStringStartsWith('/storage/contacts/', $firstUrl);
        $firstPath = ltrim(str_replace('/storage/', '', $firstUrl), '/');
        Storage::disk('public')->assertExists($firstPath);

        // Replace with second avatar -> first avatar deleted
        $secondAvatar = UploadedFile::fake()->image('avatar-2.jpg', 128, 128);
        $replaceRes = $this->postJson("/api/v1/contacts/{$contact->id}/profile-image", [
            'profile_image' => $secondAvatar,
        ])->assertOk();

        $secondUrl = $replaceRes->json('data.profile_image_url');
        $secondPath = ltrim(str_replace('/storage/', '', $secondUrl), '/');
        Storage::disk('public')->assertExists($secondPath);
        Storage::disk('public')->assertMissing($firstPath);

        // Remove profile image via DELETE /profile-image
        $this->deleteJson("/api/v1/contacts/{$contact->id}/profile-image")
            ->assertOk()
            ->assertJsonPath('data.profile_image_url', null);
        Storage::disk('public')->assertMissing($secondPath);

        // Re-upload and then delete the contact itself -> profile image cleaned up
        $thirdAvatar = UploadedFile::fake()->image('avatar-3.png', 128, 128);
        $thirdRes = $this->postJson("/api/v1/contacts/{$contact->id}/profile-image", [
            'profile_image' => $thirdAvatar,
        ])->assertOk();
        $thirdPath = ltrim(str_replace('/storage/', '', $thirdRes->json('data.profile_image_url')), '/');
        Storage::disk('public')->assertExists($thirdPath);

        $this->deleteJson("/api/v1/contacts/{$contact->id}")->assertOk();
        Storage::disk('public')->assertMissing($thirdPath);
    }

    public function test_can_upload_and_replace_contact_profile_image_inline_with_multipart_post_and_method_spoofing(): void
    {
        $initialImage = UploadedFile::fake()->image('inline-create.png', 100, 100);

        $createRes = $this->post('/api/v1/contacts', [
            'name' => 'Multipart Contact',
            'email' => 'multipart@example.test',
            'phone' => '+233 24 555 0101',
            'company' => 'Multipart Co',
            'profile_image' => $initialImage,
        ], ['Accept' => 'application/json'])->assertCreated();

        $contactId = $createRes->json('data.id');
        $initialUrl = $createRes->json('data.profile_image_url');
        $initialPath = ltrim(str_replace('/storage/', '', $initialUrl), '/');
        Storage::disk('public')->assertExists($initialPath);

        // Update via method-spoofed multipart POST (_method=PATCH)
        $replacementImage = UploadedFile::fake()->image('inline-update.jpg', 100, 100);
        $updateRes = $this->post("/api/v1/contacts/{$contactId}", [
            '_method' => 'PATCH',
            'company' => 'Multipart Updated Co',
            'profile_image' => $replacementImage,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame('Multipart Updated Co', $updateRes->json('data.company'));
        $updatedPath = ltrim(str_replace('/storage/', '', $updateRes->json('data.profile_image_url')), '/');
        Storage::disk('public')->assertExists($updatedPath);
        Storage::disk('public')->assertMissing($initialPath);
    }

    public function test_rejects_oversized_and_disguised_non_image_uploads_without_overwriting_existing_file(): void
    {
        // Upload valid initial logo
        $validLogo = UploadedFile::fake()->image('valid.png', 100, 100);
        $initialRes = $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $validLogo,
        ])->assertOk();
        $initialPath = ltrim(str_replace('/storage/', '', $initialRes->json('data.company_logo_url')), '/');

        // 1. Oversized file (> 2048 KB)
        $oversized = UploadedFile::fake()->create('huge.png', 2049, 'image/png');
        $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $oversized,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo']);

        // 2. Disguised PHP/text script renamed to .png
        $disguisedPng = UploadedFile::fake()->createWithContent('shell.png', '<?php system($_GET["cmd"]); ?>');
        $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $disguisedPng,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo']);

        // 3. Disallowed PDF file
        $pdfFile = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');
        $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $pdfFile,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo']);

        // Existing logo file and DB reference remain completely untouched
        Storage::disk('public')->assertExists($initialPath);
        $this->assertSame($initialPath, CompanySetting::singleton()->fresh()->company_logo_path);
    }

    public function test_svg_sanitizer_rejects_malformed_xml_doctype_xxe_scripts_event_handlers_style_image_and_unsafe_urls(): void
    {
        $maliciousPayloads = [
            'malformed_xml' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10">',
            'non_svg_root' => '<html><body><script>alert(1)</script></body></html>',
            'xxe_doctype' => '<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>',
            'script_tag' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert("xss")</script></svg>',
            'onload_handler' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="10" height="10"/></svg>',
            'onclick_child' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" onclick="evil()"/></svg>',
            'foreign_object' => '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><iframe src="https://evil.test"/></foreignObject></svg>',
            'style_element' => '<svg xmlns="http://www.w3.org/2000/svg"><style>rect { fill: red; }</style><rect width="10" height="10"/></svg>',
            'style_attribute' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" style="fill:red"/></svg>',
            'image_element' => '<svg xmlns="http://www.w3.org/2000/svg"><image href="https://evil.test/tracker.png" width="10" height="10"/></svg>',
            'external_use_href' => '<svg xmlns="http://www.w3.org/2000/svg"><use href="https://evil.test/payload.svg#icon"/></svg>',
            'javascript_href' => '<svg xmlns="http://www.w3.org/2000/svg"><use href="javascript:alert(1)"/></svg>',
            'external_fill_url' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" fill="url(https://evil.test/grad)"/></svg>',
            'unknown_element' => '<svg xmlns="http://www.w3.org/2000/svg"><customTag width="10"/></svg>',
            'unknown_attribute' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" data-evil="1"/></svg>',
        ];

        foreach ($maliciousPayloads as $caseName => $svgContent) {
            $file = UploadedFile::fake()->createWithContent("{$caseName}.svg", $svgContent);

            $response = $this->postJson('/api/v1/settings/company/logo', [
                'logo' => $file,
            ]);

            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['logo']);
        }

        $this->assertNull(CompanySetting::singleton()->fresh()->company_logo_path);
    }

    public function test_svg_sanitizer_rejects_foreign_namespaces_cdata_non_text_element_text_and_backslash_css_escapes_while_allowing_valid_xlink_and_xml_space(): void
    {
        $rejectedVectors = [
            // Foreign namespaced attribute whose local name ('width') matches an allowed attribute
            'foreign_ns_attr_local_collision' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:evil="http://evil.test/ns"><rect evil:width="10" width="10" height="10"/></svg>',
            // Foreign namespace declaration alone without attributes
            'foreign_ns_declaration' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xhtml="http://www.w3.org/1999/xhtml"><rect width="10" height="10"/></svg>',
            // XLink namespace bound to an unexpected prefix
            'spoofed_xlink_prefix' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:custom="http://www.w3.org/1999/xlink"><defs><symbol id="s"><rect width="5" height="5"/></symbol></defs><use custom:href="#s"/></svg>',
            // CDATA section inside <text> containing script-like content
            'cdata_in_text' => '<svg xmlns="http://www.w3.org/2000/svg"><text><![CDATA[<script>alert(1)</script>]]></text></svg>',
            // Non-whitespace text node inside a non-text element (<rect>)
            'text_inside_rect' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10">Unexpected Text</rect></svg>',
            // Backslash CSS hex-escape obfuscation in presentation attribute
            'css_backslash_escape_in_fill' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" fill="u\72l(https://evil.test/#grad)"/></svg>',
            // Spaced URL function with external target
            'spaced_url_function' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" fill="u r l (https://evil.test/#grad)"/></svg>',
        ];

        foreach ($rejectedVectors as $vectorName => $svgPayload) {
            $file = UploadedFile::fake()->createWithContent("{$vectorName}.svg", $svgPayload);

            $this->postJson('/api/v1/settings/company/logo', [
                'logo' => $file,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['logo']);
        }

        // Valid SVG using permitted xmlns:xlink="http://www.w3.org/1999/xlink", xlink:href="#id", and xml:space="preserve"
        $validPermittedNamespacesSvg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 40">
    <defs>
        <symbol id="logoMark" viewBox="0 0 20 20">
            <circle cx="10" cy="10" r="8" fill="#3157D5"/>
        </symbol>
    </defs>
    <use xlink:href="#logoMark" x="5" y="10" width="20" height="20"/>
    <text x="30" y="25" xml:space="preserve">FedaCash</text>
</svg>
SVG;

        $validFile = UploadedFile::fake()->createWithContent('permitted-ns.svg', $validPermittedNamespacesSvg);
        $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $validFile,
        ])->assertOk();
    }

    public function test_stored_svg_file_contains_re_serialized_xml_with_comments_stripped_and_normalized_header(): void
    {
        $rawSvgWithComments = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 60 60">
    <!-- Developer comment that must be stripped before storage -->
    <title>Company Emblem</title>
    <g id="layer1">
        <!-- Another nested comment -->
        <circle cx="30" cy="30" r="25" fill="#16845B"/>
    </g>
</svg>
SVG;

        $file = UploadedFile::fake()->createWithContent('commented-logo.svg', $rawSvgWithComments);
        $response = $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $file,
        ])->assertOk();

        $logoUrl = $response->json('data.company_logo_url');
        $relativePath = ltrim(str_replace('/storage/', '', $logoUrl), '/');

        Storage::disk('public')->assertExists($relativePath);
        $storedContent = (string) Storage::disk('public')->get($relativePath);

        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $storedContent);
        $this->assertStringContainsString('<title>Company Emblem</title>', $storedContent);
        $this->assertStringContainsString('fill="#16845B"', $storedContent);
        $this->assertStringNotContainsString('<!--', $storedContent);
        $this->assertStringNotContainsString('Developer comment', $storedContent);
    }

    public function test_contact_profile_image_upload_and_removal_invalidate_cached_invoice_listings(): void
    {
        $contact = Contact::factory()->create([
            'name' => 'Amina Mensah',
        ]);

        Invoice::factory()->create([
            'contact_id' => $contact->id,
        ]);

        $invoiceCache = app(InvoiceCacheService::class);

        // Warm invoice listing cache when contact has no profile image
        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.contact.profile_image_url', null);

        $tokenBeforeUpload = $invoiceCache->getGenerationToken();

        // Upload contact profile image via dedicated endpoint
        $avatar = UploadedFile::fake()->image('amina.png', 100, 100);
        $uploadRes = $this->postJson("/api/v1/contacts/{$contact->id}/profile-image", [
            'profile_image' => $avatar,
        ])->assertOk();

        $uploadedUrl = $uploadRes->json('data.profile_image_url');
        $this->assertNotNull($uploadedUrl);
        $this->assertNotSame($tokenBeforeUpload, $invoiceCache->getGenerationToken());

        // Invoice listing immediately serves the updated contact profile_image_url
        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.contact.profile_image_url', $uploadedUrl);

        $tokenBeforeDelete = $invoiceCache->getGenerationToken();

        // Delete contact profile image
        $this->deleteJson("/api/v1/contacts/{$contact->id}/profile-image")->assertOk();
        $this->assertNotSame($tokenBeforeDelete, $invoiceCache->getGenerationToken());

        // Invoice listing immediately reflects profile_image_url = null
        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.contact.profile_image_url', null);
    }

    public function test_missing_old_image_files_on_disk_do_not_prevent_successful_replacement_or_deletion(): void
    {
        // 1. Upload initial company logo, then manually delete the file from disk to simulate a missing file
        $firstLogo = UploadedFile::fake()->image('first-logo.png', 100, 100);
        $firstRes = $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $firstLogo,
        ])->assertOk();

        $firstPath = ltrim(str_replace('/storage/', '', $firstRes->json('data.company_logo_url')), '/');
        Storage::disk('public')->delete($firstPath);
        Storage::disk('public')->assertMissing($firstPath);

        // Replacing the logo when the old file is already missing must still succeed with 200 OK
        $secondLogo = UploadedFile::fake()->image('second-logo.png', 100, 100);
        $secondRes = $this->postJson('/api/v1/settings/company/logo', [
            'logo' => $secondLogo,
        ])->assertOk();

        $secondPath = ltrim(str_replace('/storage/', '', $secondRes->json('data.company_logo_url')), '/');
        Storage::disk('public')->assertExists($secondPath);

        // Simulate missing file again before DELETE /api/v1/settings/company/logo
        Storage::disk('public')->delete($secondPath);
        $this->deleteJson('/api/v1/settings/company/logo')
            ->assertOk()
            ->assertJsonPath('data.company_logo_url', null);
    }

    public function test_contact_creation_transaction_failure_cleans_up_newly_uploaded_profile_image(): void
    {
        // Trigger a database exception inside Contact::creating after the image has been stored by storeAndReplace()
        Contact::creating(function (): void {
            throw new RuntimeException('Simulated database failure during contact creation.');
        });

        try {
            $avatar = UploadedFile::fake()->image('orphan-check.png', 100, 100);

            $this->post('/api/v1/contacts', [
                'name' => 'Rollback User',
                'email' => 'rollback@example.test',
                'phone' => '+233 24 555 0199',
                'company' => 'Rollback Co',
                'profile_image' => $avatar,
            ], ['Accept' => 'application/json'])->assertStatus(500);

            // Verify zero contacts exist in the DB and zero orphaned files exist in storage/app/public/contacts/
            $this->assertSame(0, Contact::query()->count());
            $this->assertCount(0, Storage::disk('public')->files('contacts'));
        } finally {
            Contact::flushEventListeners();
        }
    }

    public function test_svg_sanitizer_enforces_element_count_and_nesting_depth_limits_and_permits_valid_local_use_fragments(): void
    {
        $sanitizer = app(SvgSanitizerService::class);

        // 1. Nesting depth exceeding MAX_NESTING_DEPTH (30) is rejected
        $deepSvg = '<svg xmlns="http://www.w3.org/2000/svg">'
            .str_repeat('<g>', 35)
            .'<rect width="5" height="5"/>'
            .str_repeat('</g>', 35)
            .'</svg>';

        try {
            $sanitizer->sanitize($deepSvg, 'logo');
            $this->fail('Expected ValidationException for excessive SVG nesting depth.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('logo', $e->errors());
        }

        // 2. Element count exceeding MAX_ELEMENT_COUNT (1000) is rejected
        $manyElementsSvg = '<svg xmlns="http://www.w3.org/2000/svg">'
            .str_repeat('<rect width="1" height="1"/>', 1005)
            .'</svg>';

        try {
            $sanitizer->sanitize($manyElementsSvg, 'logo');
            $this->fail('Expected ValidationException for excessive SVG element count.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('logo', $e->errors());
        }

        // 3. Valid SVG with <symbol> and <use href="#local_id"> succeeds and strips XML comments
        $validSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><!-- comment --><defs><symbol id="icon_1"><circle cx="12" cy="12" r="10"/></symbol></defs><use href="#icon_1"/></svg>';
        $sanitized = $sanitizer->sanitize($validSvg, 'logo');
        $this->assertStringContainsString('<use href="#icon_1"/>', $sanitized);
        $this->assertStringNotContainsString('<!-- comment -->', $sanitized);
    }

    public function test_failed_database_persistence_cleans_up_newly_stored_file_and_preserves_previous_file(): void
    {
        $imageStorage = app(PublicImageStorageService::class);

        // Store initial file
        $initialFile = UploadedFile::fake()->image('initial.png', 64, 64);
        $initialPath = $imageStorage->validateAndStore($initialFile, 'company', 'logo');
        Storage::disk('public')->assertExists($initialPath);

        // Attempt replacement where DB transactional callback throws an exception
        $replacementFile = UploadedFile::fake()->image('replacement.png', 64, 64);

        try {
            $imageStorage->storeAndReplace(
                $replacementFile,
                'company',
                'logo',
                function (): ?string {
                    throw new RuntimeException('Simulated database update failure.');
                }
            );
            $this->fail('Expected RuntimeException to be thrown.');
        } catch (RuntimeException) {
            // Expected
        }

        // Initial file must still exist, and only 1 file should remain in company/
        Storage::disk('public')->assertExists($initialPath);
        $this->assertCount(1, Storage::disk('public')->files('company'));
    }

    public function test_transaction_safe_contact_deletion_preserves_profile_image_and_cache_token_on_409_conflict_and_on_transaction_failure(): void
    {
        $contactCache = app(ContactCacheService::class);
        $contact = Contact::factory()->create();

        // Upload a profile image for the contact
        $avatar = UploadedFile::fake()->image('protected-avatar.png', 120, 120);
        $uploadRes = $this->postJson("/api/v1/contacts/{$contact->id}/profile-image", [
            'profile_image' => $avatar,
        ])->assertOk();

        $imageUrl = $uploadRes->json('data.profile_image_url');
        $imagePath = ltrim(str_replace('/storage/', '', $imageUrl), '/');
        Storage::disk('public')->assertExists($imagePath);

        // 1. Link an invoice -> DELETE must return 409, retain the profile image on disk, and preserve cache generation
        $invoice = Invoice::factory()->create([
            'contact_id' => $contact->id,
        ]);

        $this->getJson('/api/v1/contacts')->assertOk();
        $tokenBeforeConflict = $contactCache->getGenerationToken();

        $this->deleteJson("/api/v1/contacts/{$contact->id}")
            ->assertStatus(409)
            ->assertExactJson([
                'message' => 'Cannot delete this contact because one or more invoices are linked to it.',
            ]);

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'profile_image_path' => $imagePath,
        ]);
        Storage::disk('public')->assertExists($imagePath);
        $this->assertSame($tokenBeforeConflict, $contactCache->getGenerationToken());

        // Remove the linked invoice so the contact is now eligible for deletion
        $invoice->delete();
        $contactCache->invalidate();
        $this->getJson('/api/v1/contacts')->assertOk();
        $tokenBeforeFailedDelete = $contactCache->getGenerationToken();

        // 2. Simulate an in-transaction failure during Contact::deleting -> must roll back and retain profile image & cache token
        Contact::deleting(function (): void {
            throw new RuntimeException('Simulated database error during contact deletion.');
        });

        try {
            $this->deleteJson("/api/v1/contacts/{$contact->id}")
                ->assertStatus(500);

            $this->assertDatabaseHas('contacts', [
                'id' => $contact->id,
                'profile_image_path' => $imagePath,
            ]);
            Storage::disk('public')->assertExists($imagePath);
            $this->assertSame($tokenBeforeFailedDelete, $contactCache->getGenerationToken());
        } finally {
            Contact::flushEventListeners();
        }

        // 3. Normal deletion succeeds, commits transaction, removes profile image from disk, and rotates cache token
        $this->deleteJson("/api/v1/contacts/{$contact->id}")
            ->assertOk()
            ->assertExactJson([
                'data' => null,
                'message' => 'Contact deleted successfully.',
            ]);

        $this->assertDatabaseMissing('contacts', ['id' => $contact->id]);
        Storage::disk('public')->assertMissing($imagePath);
        $this->assertNotSame($tokenBeforeFailedDelete, $contactCache->getGenerationToken());
    }
}
