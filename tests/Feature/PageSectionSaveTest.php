<?php

namespace Tests\Feature;

use App\Models\PageSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Regression coverage for the six page editors that silently refused to save
 * (reported 8 December 2026, Empetix_Admin_Save_Bug_Report.pdf).
 *
 * The media uploader renders a hidden `images[<key>]_current` companion for
 * every image field that already holds an asset. Those companions are strings,
 * not uploads, so validating `images.*` as images rejected the whole request on
 * every page with a filled image field: home, about, team, careers, blog and
 * contact. Pages with no image field (header, partners, work) saved normally.
 */
class PageSectionSaveTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const REPORTED_PAGES = ['home', 'about', 'team', 'careers', 'blog', 'contact'];

    private function admin(): User
    {
        return $this->owner();
    }

    /**
     * The hidden companion inputs the media uploader posts for filled image
     * fields, shaped exactly as the browser sends them: images[key]_current.
     *
     * @return array<string, string>
     */
    private function currentImageCompanions(string $page): array
    {
        $companions = [];

        $images = PageSection::query()
            ->where('page', $page)
            ->where('type', 'image')
            ->get(['key', 'value']);

        foreach ($images as $image) {
            if (filled($image->value)) {
                $companions[$image->key.'_current'] = $image->value;
            }
        }

        return $companions;
    }

    public function test_every_reported_page_saves_a_text_change_alongside_its_existing_images(): void
    {
        $admin = $this->admin();

        foreach (self::REPORTED_PAGES as $page) {
            $target = PageSection::query()
                ->where('page', $page)
                ->where('type', 'text')
                ->orderBy('id')
                ->firstOrFail();

            $newValue = 'Saved from the '.$page.' editor';

            $response = $this->actingAs($admin)->call('PUT', route('admin.pages.update', $page), [
                'sections' => [$target->key => $newValue],
                'images' => $this->currentImageCompanions($page),
            ]);

            $response->assertRedirect();
            $response->assertSessionHasNoErrors();
            $response->assertSessionHas('success');

            $this->assertSame(
                $newValue,
                PageSection::query()->where('page', $page)->where('key', $target->key)->value('value'),
                "The {$page} editor did not persist its text change."
            );
        }
    }

    public function test_a_new_image_upload_still_saves_on_a_page_that_already_has_images(): void
    {
        $admin = $this->admin();
        $image = PageSection::query()->where('page', 'team')->where('type', 'image')->firstOrFail();

        $response = $this->actingAs($admin)->call('PUT', route('admin.pages.update', 'team'), [
            'sections' => ['hero_title' => 'Team'],
            'images' => [
                $image->key.'_current' => $image->value,
                $image->key => UploadedFile::fake()->image('team-hero.png', 40, 30),
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $stored = PageSection::query()->where('page', 'team')->where('key', $image->key)->value('value');
        $this->assertNotSame($image->value, $stored);
        $this->assertStringStartsWith('uploads/pages/', (string) $stored);
    }

    public function test_a_page_saved_from_a_browser_with_the_old_markup_still_saves(): void
    {
        // PHP parses the retired hidden field `images[<key>]_current` as
        // `images[<key>]`, so an old cached page posts the asset path in the
        // images array. It must be ignored, not validated as an upload.
        $admin = $this->admin();
        $image = PageSection::query()->where('page', 'careers')->where('type', 'image')->firstOrFail();
        $target = PageSection::query()->where('page', 'careers')->where('type', 'text')->firstOrFail();

        $response = $this->actingAs($admin)->call('PUT', route('admin.pages.update', 'careers'), [
            'sections' => [$target->key => 'Saved with the legacy uploader markup'],
            'images' => [$image->key => $image->value],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertSame(
            'Saved with the legacy uploader markup',
            PageSection::query()->where('page', 'careers')->where('key', $target->key)->value('value')
        );
        $this->assertSame(
            $image->value,
            PageSection::query()->where('page', 'careers')->where('key', $image->key)->value('value'),
            'The existing image must not be cleared by a text-only save.'
        );
    }

    public function test_a_rejected_save_is_never_silent(): void
    {
        $admin = $this->admin();
        $image = PageSection::query()->where('page', 'home')->where('type', 'image')->firstOrFail();

        $response = $this->actingAs($admin)
            ->from(route('admin.pages.edit', 'home'))
            ->call('PUT', route('admin.pages.update', 'home'), [
                'sections' => ['hero_kicker' => 'Something'],
                // A real image field given a non-image upload must fail loudly.
                'images' => [$image->key => UploadedFile::fake()->create('not-an-image.txt', 4, 'text/plain')],
            ]);

        $response->assertRedirect(route('admin.pages.edit', 'home'));

        // The editor must say plainly that the save was rejected, and why.
        // (Asserted on the follow-up page: the flash is aged by the first read.)
        $this->actingAs($admin)
            ->get(route('admin.pages.edit', 'home'))
            ->assertOk()
            ->assertSee('Nothing was saved', false)
            ->assertSee('must be an image file', false);

        $this->assertNotSame(
            'Something',
            PageSection::query()->where('page', 'home')->where('key', 'hero_kicker')->value('value'),
            'A rejected save must not write anything.'
        );
    }
}
