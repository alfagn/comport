<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Applies the copy changes reported in Empetix_Admin_Save_Bug_Report.pdf
 * (8 December 2026, sections 4 and 5) to an installation that already holds
 * its content.
 *
 * The reported copy dropped the "studio" and "New Cairo" positioning in favour
 * of a company with teams and an office. The same values are updated in
 * database/seeders/data so fresh installations start from the new copy.
 *
 * Safety: a section is only rewritten when it still holds exactly the value the
 * report quoted (or is NULL, i.e. never edited). Anything edited in the
 * dashboard since the report was written is left alone.
 */
return new class extends Migration
{
    /**
     * page => [key => [reported value, replacement value]]
     *
     * @var array<string, array<string, array{0: string, 1: string}>>
     */
    private const SECTION_COPY = [
        'home' => [
            'hero_kicker' => ['NEW CAIRO, EGYPT', ''],
            'copy_3e8e84b38e6d' => [
                'Empetix — Software Engineering & Cloud Architecture Studio',
                'Empetix — Software Engineering & Cloud Architecture Company',
            ],
            'copy_24622118df1b' => [
                'Empetix is a multinational software engineering, SaaS, and cloud architecture studio building web/mobile platforms and high-availability cloud engines.',
                'Empetix is a multinational software engineering, SaaS, and cloud architecture company building web/mobile platforms and high-availability cloud engines.',
            ],
        ],
        'about' => [
            'established' => ['Established 2025 · Cairo', 'Established 2025'],
            'hero_lead' => [
                'Empetix Solution was founded in New Cairo by three co-founders uniting executive strategy, operational excellence, and software engineering under one roof—helping ambitious businesses build technology, scale growth, and grow sustainably.',
                'Empetix Solution was founded by three co-founders uniting executive strategy, operational excellence, and software engineering under one roof—helping ambitious businesses build technology, scale growth, and grow sustainably.',
            ],
            'copy_d75b76a6e09c' => [
                "Meet the co-founders leading Empetix's software engineering and cloud architecture practices in Cairo.",
                "Meet the co-founders leading Empetix's software engineering and cloud architecture practices.",
            ],
        ],
        'team' => [
            'copy_dca495ea9079' => [
                'Meet the leadership, engineering, product design, and cloud engineering teams at Empetix Solution in New Cairo.',
                'Meet the leadership, engineering, product design, and cloud engineering teams at Empetix Solution.',
            ],
            'copy_be3f40c5f9fe' => [
                'Engineers, product designers, and cloud infrastructure architects working as one multidisciplinary team from New Cairo—without agency layers or external hand-offs.',
                'Engineers, product designers, and cloud infrastructure architects working as one multidisciplinary team—without agency layers or external hand-offs.',
            ],
        ],
        'careers' => [
            'copy_7f822db55925' => [
                'Welcome to our dedicated careers portal. Explore open engineering, product design, and cloud infrastructure roles across our New Cairo studios—or apply remotely across EMEA.',
                'Welcome to our dedicated careers portal. Explore open engineering, product design, and cloud infrastructure roles across our teams—or apply remotely across EMEA.',
            ],
        ],
        'blog' => [
            'hero_eyebrow' => ['Studio Publications', 'Publications'],
            'copy_1256e49dd66b' => [
                'Read full engineering articles, watch studio video episodes, and explore behind-the-scenes photo essays from Empetix.',
                'Read full engineering articles, watch video episodes, and explore behind-the-scenes photo essays from Empetix.',
            ],
        ],
        'contact' => [
            'hero_title' => [
                'Start a project, request a technical audit, or partner with our studios.',
                'Start a project, request a technical audit, or partner with our team.',
            ],
            'visit_cta' => ['Schedule an In-Person Studio Visit', 'Schedule an In-Person Office Visit'],
        ],
    ];

    /** Post category that fed the mega-menu column heading. */
    private const POST_CATEGORY = ['VIDEO EPISODE STUDIO DOCUMENTARY', 'VIDEO EPISODE'];

    /** Table-of-contents entry on the Arabic-first design systems post. */
    private const TOC_LABEL = ['04. Studio Photo Gallery (4 Photos)', '04. Photo Gallery (4 Photos)'];

    /** Contact page talent card. */
    private const TALENT_CARD_BODY = [
        'For senior engineers, product designers, filmmakers, and performance marketers joining our studios.',
        'For senior engineers, product designers, filmmakers, and performance marketers joining our teams.',
    ];

    public function up(): void
    {
        foreach (self::SECTION_COPY as $page => $sections) {
            foreach ($sections as $key => [$reported, $replacement]) {
                DB::table('page_sections')
                    ->where('page', $page)
                    ->where('key', $key)
                    ->where(fn ($query) => $query->where('value', $reported)->orWhereNull('value'))
                    ->update(['value' => $replacement, 'updated_at' => now()]);
            }
        }

        DB::table('posts')
            ->where('category', self::POST_CATEGORY[0])
            ->update(['category' => self::POST_CATEGORY[1], 'updated_at' => now()]);

        DB::table('posts')
            ->whereNotNull('meta')
            ->where('meta', 'like', '%'.self::TOC_LABEL[0].'%')
            ->orderBy('id')
            ->get()
            ->each(function (object $post): void {
                $meta = json_decode((string) $post->meta, true);

                if (! is_array($meta) || ! isset($meta['toc']) || ! is_array($meta['toc'])) {
                    return;
                }

                $changed = false;

                foreach ($meta['toc'] as $index => $entry) {
                    if (is_array($entry) && ($entry['label'] ?? null) === self::TOC_LABEL[0]) {
                        $meta['toc'][$index]['label'] = self::TOC_LABEL[1];
                        $changed = true;
                    }
                }

                if ($changed) {
                    DB::table('posts')->where('id', $post->id)->update([
                        'meta' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'updated_at' => now(),
                    ]);
                }
            });

        DB::table('content_list_items')
            ->where('body', self::TALENT_CARD_BODY[0])
            ->update(['body' => self::TALENT_CARD_BODY[1], 'updated_at' => now()]);

        Cache::forget('page_sections.map');

        foreach (['contact.channels', 'careers.talent', 'careers.benefits'] as $group) {
            Cache::forget('content-list.'.$group);
        }
    }

    public function down(): void
    {
        // Copy changes are content, not schema. They are not reverted: an
        // installation that has since edited these values would lose that work.
    }
};
