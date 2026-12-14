<?php

namespace Tests\Feature;

use App\Models\ContentListItem;
use App\Models\PageSection;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The copy changes in Empetix_Admin_Save_Bug_Report.pdf (sections 4 and 5)
 * have to reach installations that already hold their content, not only fresh
 * seeds. The migration must apply them, and must never overwrite an edit made
 * in the dashboard after the report.
 */
class ReportedCopyFixesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_12_14_120000_apply_reported_content_copy_fixes.php');
        $migration->up();
    }

    public function test_the_reported_copy_is_applied_to_existing_content(): void
    {
        // Put the installation back to the values the report quoted.
        PageSection::query()->where('page', 'home')->where('key', 'hero_kicker')->update(['value' => 'NEW CAIRO, EGYPT']);
        PageSection::query()->where('page', 'home')->where('key', 'copy_3e8e84b38e6d')
            ->update(['value' => 'Empetix — Software Engineering & Cloud Architecture Studio']);
        PageSection::query()->where('page', 'about')->where('key', 'established')
            ->update(['value' => 'Established 2025 · Cairo']);
        PageSection::query()->where('page', 'team')->where('key', 'copy_dca495ea9079')
            ->update(['value' => 'Meet the leadership, engineering, product design, and cloud engineering teams at Empetix Solution in New Cairo.']);
        PageSection::query()->where('page', 'blog')->where('key', 'hero_eyebrow')->update(['value' => 'Studio Publications']);
        PageSection::query()->where('page', 'contact')->where('key', 'visit_cta')
            ->update(['value' => 'Schedule an In-Person Studio Visit']);
        Cache::forget('page_sections.map');

        $this->runMigration();

        $this->assertSame('', PageSection::query()->where('page', 'home')->where('key', 'hero_kicker')->value('value'));
        $this->assertSame(
            'Empetix — Software Engineering & Cloud Architecture Company',
            PageSection::query()->where('page', 'home')->where('key', 'copy_3e8e84b38e6d')->value('value')
        );
        $this->assertSame('Established 2025', PageSection::query()->where('page', 'about')->where('key', 'established')->value('value'));
        $this->assertSame(
            'Meet the leadership, engineering, product design, and cloud engineering teams at Empetix Solution.',
            PageSection::query()->where('page', 'team')->where('key', 'copy_dca495ea9079')->value('value')
        );
        $this->assertSame('Publications', PageSection::query()->where('page', 'blog')->where('key', 'hero_eyebrow')->value('value'));
        $this->assertSame(
            'Schedule an In-Person Office Visit',
            PageSection::query()->where('page', 'contact')->where('key', 'visit_cta')->value('value')
        );
    }

    public function test_a_value_edited_since_the_report_is_left_alone(): void
    {
        PageSection::query()->where('page', 'about')->where('key', 'established')
            ->update(['value' => 'Established 2024 · Alexandria']);
        Cache::forget('page_sections.map');

        $this->runMigration();

        $this->assertSame(
            'Established 2024 · Alexandria',
            PageSection::query()->where('page', 'about')->where('key', 'established')->value('value')
        );
    }

    public function test_the_post_table_of_contents_and_the_talent_card_lose_their_studio_wording(): void
    {
        $post = Post::query()->where('slug', 'arabic-first-design-systems')->firstOrFail();
        $meta = $post->meta;
        $meta['toc'][3]['label'] = '04. Studio Photo Gallery (4 Photos)';
        $post->update(['meta' => $meta, 'category' => 'VIDEO EPISODE STUDIO DOCUMENTARY']);

        ContentListItem::query()->where('body', 'like', '%joining our teams.%')->update([
            'body' => 'For senior engineers, product designers, filmmakers, and performance marketers joining our studios.',
        ]);

        $this->runMigration();

        $post->refresh();
        $this->assertSame('VIDEO EPISODE', $post->category);
        $this->assertSame('04. Photo Gallery (4 Photos)', $post->meta['toc'][3]['label']);
        $this->assertDatabaseHas('content_list_items', [
            'body' => 'For senior engineers, product designers, filmmakers, and performance marketers joining our teams.',
        ]);
    }
}
