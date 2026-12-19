<?php

namespace App\Http\Controllers;

use App\Models\Program;
use App\Models\WebsiteSetting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Throwable;

class SeoController extends Controller
{
    /**
     * Generate a dynamic XML sitemap for the active deployment.
     */
    public function sitemap(): Response
    {
        $settingsLastMod = $this->safeLastModified(WebsiteSetting::class);
        $programsLastMod = $this->safeLastModified(Program::class) ?? $settingsLastMod;

        $urls = [];

        if (config('app.enable_landing_page', false)) {
            $urls[] = [
                'loc' => url('/'),
                'lastmod' => $settingsLastMod,
                'changefreq' => 'weekly',
                'priority' => '1.0',
            ];
            $urls[] = [
                'loc' => url('/about'),
                'lastmod' => $settingsLastMod,
                'changefreq' => 'monthly',
                'priority' => '0.8',
            ];
            $urls[] = [
                'loc' => url('/programs'),
                'lastmod' => $programsLastMod,
                'changefreq' => 'weekly',
                'priority' => '0.9',
            ];
            $urls[] = [
                'loc' => url('/contact'),
                'lastmod' => $settingsLastMod,
                'changefreq' => 'monthly',
                'priority' => '0.7',
            ];
        }

        $urls[] = [
            'loc' => url('/apply'),
            'lastmod' => $settingsLastMod,
            'changefreq' => 'weekly',
            'priority' => '0.9',
        ];

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $entry) {
            $loc = htmlspecialchars($entry['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lines[] = '    <url>';
            $lines[] = "        <loc>{$loc}</loc>";
            if ($entry['lastmod'] !== null) {
                $lines[] = "        <lastmod>{$entry['lastmod']}</lastmod>";
            }
            $lines[] = "        <changefreq>{$entry['changefreq']}</changefreq>";
            $lines[] = "        <priority>{$entry['priority']}</priority>";
            $lines[] = '    </url>';
        }

        $lines[] = '</urlset>';

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Serve a dynamic robots.txt referencing this deployment's sitemap.xml.
     */
    public function robots(): Response
    {
        $sitemapUrl = url('/sitemap.xml');

        $content = implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /dashboard',
            'Disallow: /settings',
            'Disallow: /portal',
            'Disallow: /cbt',
            'Disallow: /ca-tests',
            'Disallow: /applicant',
            'Disallow: /paystack',
            'Disallow: /setup',
            'Disallow: /livewire',
            'Disallow: /api',
            '',
            "Sitemap: {$sitemapUrl}",
            '',
        ]);

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Safely resolve the latest updated_at ISO-8601 date for a model.
     *
     * @param  class-string<Model>  $modelClass
     */
    private function safeLastModified(string $modelClass): ?string
    {
        try {
            $maxUpdatedAt = $modelClass::query()->max('updated_at');

            return $maxUpdatedAt ? Carbon::parse($maxUpdatedAt)->toAtomString() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
